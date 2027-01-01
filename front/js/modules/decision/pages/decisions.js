import apiHelper from "../../../api/index.js";
import {
    renderCapabilityBanner,
    renderError,
    renderLoading,
    renderShell,
    updateContent,
} from "../components/layout.js";
import {
    brancherFormulaireDecision,
    renderDecisionForm,
} from "../components/decision-form.js";
import {
    capacitesDepuisMeta,
    escapeHtml,
    extraireCollection,
    formatDateHeure,
    naviguerVers,
} from "../utils/helpers.js";

export async function initDecisions(root) {
    const params = new URLSearchParams(window.location.search);
    const creation = params.get("action") === "nouvelle";
    const compteRenduId = params.get("compteRenduId") || "";

    renderShell(root, {
        active: "decisions",
        title: "Décisions",
        subtitle: "Consultez et gérez les décisions officielles du département.",
        icon: "bi-journal-check",
        content: renderLoading("Chargement des décisions..."),
    });

    try {
        const meta = await apiHelper.decision.meta();
        const capacites = capacitesDepuisMeta(meta);

        if (creation) {
            if (!capacites.gerer) {
                updateContent(root, `
                    ${renderCapabilityBanner(meta)}
                    <div class="decision-alert decision-alert-error" role="alert">
                        <i class="bi bi-lock"></i>
                        <div class="decision-alert-body">
                            <strong>Accès refusé</strong>
                            <p>La création d'une décision est réservée aux gestionnaires du département.</p>
                            <a href="/decision/decisions" data-link class="btn btn-secondary btn-sm">
                                <i class="bi bi-arrow-left"></i>
                                <span>Retour à la liste</span>
                            </a>
                        </div>
                    </div>
                `);
                return;
            }

            const comptesRendus = await chargerComptesRendus();
            updateContent(root, `
                ${renderCapabilityBanner(meta)}
                <div class="decision-page-heading">
                    <div>
                        <h2 class="decision-section-title">
                            <i class="bi bi-plus-circle"></i>
                            Nouvelle décision
                        </h2>
                        <p class="decision-hint">La décision sera rattachée à un compte rendu et à un type.</p>
                    </div>
                    <a href="/decision/decisions" data-link class="btn btn-secondary btn-sm">
                        <i class="bi bi-arrow-left"></i>
                        <span>Retour à la liste</span>
                    </a>
                </div>
                ${renderDecisionForm({mode: "creation", meta, comptesRendus, compteRenduId})}
            `);

            brancherFormulaireDecision(root, {
                onSuccess: (decision) => naviguerVers(`/decision/decisions/${encodeURIComponent(decision.id)}`),
            });
            return;
        }

        updateContent(root, renderListePage(meta));
        initialiserListe(root);
    } catch (erreur) {
        updateContent(root, renderError(erreur?.message || "Erreur lors du chargement des décisions."));
        const bouton = root.querySelector("[data-decision-retry]");
        if (bouton) {
            bouton.addEventListener("click", () => initDecisions(root));
        }
    }
}

function renderListePage(meta) {
    const capacites = capacitesDepuisMeta(meta);
    const typesDecision = Array.isArray(meta?.typesDecision) ? meta.typesDecision : [];
    const motsCles = Array.isArray(meta?.motsCles) ? meta.motsCles : [];

    return `
        ${renderCapabilityBanner(meta)}

        <div class="decision-page-heading">
            <div>
                <h2 class="decision-section-title">
                    <i class="bi bi-journal-check"></i>
                    Liste des décisions
                </h2>
                <p class="decision-hint">Filtrez les décisions par nom, type, mot-clé ou période.</p>
            </div>
            ${capacites.gerer ? `
                <a href="/decision/decisions?action=nouvelle" data-link class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i>
                    <span>Nouvelle décision</span>
                </a>
            ` : ""}
        </div>

        <form class="decision-card decision-search-form decision-list-filters" data-decision-list-filters novalidate>
            <div class="decision-search-grid">
                <div class="form-group decision-search-field-wide">
                    <label for="decision-list-recherche" class="form-label">Rechercher</label>
                    <div class="input-icon-group">
                        <i class="bi bi-search input-icon-left"></i>
                        <input type="search"
                               id="decision-list-recherche"
                               name="recherche"
                               class="form-control"
                               maxlength="255"
                               autocomplete="off"
                               placeholder="Nom de la décision...">
                    </div>
                </div>

                <div class="form-group">
                    <label for="decision-list-type" class="form-label">Type</label>
                    <select id="decision-list-type" name="typeId" class="form-control">
                        <option value="">Tous les types</option>
                        ${typesDecision.map((type) => `
                            <option value="${escapeHtml(type.id)}">${escapeHtml(type.libelle || type.id)}</option>
                        `).join("")}
                    </select>
                </div>

                <div class="form-group">
                    <label for="decision-list-mot-cle" class="form-label">Mot-clé</label>
                    <select id="decision-list-mot-cle" name="motCleId" class="form-control">
                        <option value="">Tous les mots-clés</option>
                        ${motsCles.map((mot) => `
                            <option value="${escapeHtml(mot.id)}">${escapeHtml(mot.motCle || mot.libelle || mot.id)}</option>
                        `).join("")}
                    </select>
                </div>

                <div class="form-group">
                    <label for="decision-list-date-debut" class="form-label">Date de début</label>
                    <input type="date"
                           id="decision-list-date-debut"
                           name="dateDebut"
                           class="form-control">
                </div>

                <div class="form-group">
                    <label for="decision-list-date-fin" class="form-label">Date de fin</label>
                    <input type="date"
                           id="decision-list-date-fin"
                           name="dateFin"
                           class="form-control">
                </div>

                ${capacites.lireArchives ? `
                    <div class="form-group decision-search-checkbox">
                        <label for="decision-list-archive" class="decision-search-checkbox-label">
                            <input type="checkbox" id="decision-list-archive" name="archive" value="1">
                            <span>Inclure les archives</span>
                        </label>
                    </div>
                ` : ""}
            </div>

            <div class="decision-search-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-funnel"></i>
                    <span>Filtrer</span>
                </button>
                <button type="reset" class="btn btn-secondary">
                    <i class="bi bi-arrow-counterclockwise"></i>
                    <span>Réinitialiser</span>
                </button>
            </div>
        </form>

        <div class="decision-search-summary" data-decision-list-summary aria-live="polite"></div>
        <div data-decision-list-results></div>
    `;
}

function initialiserListe(root) {
    const form = root.querySelector("[data-decision-list-filters]");
    const resultatsContainer = root.querySelector("[data-decision-list-results]");
    const resume = root.querySelector("[data-decision-list-summary]");

    if (!form || !resultatsContainer || !resume) return;

    remplirDepuisUrl(form);

    let sequence = 0;

    const lancerListe = async () => {
        const numero = ++sequence;
        const filtres = lireFiltres(form);
        mettreAJourUrl(filtres);

        resume.textContent = "";
        resultatsContainer.innerHTML = renderLoading("Chargement des décisions...");

        try {
            const reponse = await apiHelper.decision.listerDecisions(filtres);
            if (numero !== sequence) return;

            const decisions = extraireCollection(reponse);
            resume.textContent = decisions.length === 0
                ? "Aucune décision"
                : decisions.length === 1
                    ? "1 décision"
                    : `${decisions.length} décisions`;
            resultatsContainer.innerHTML = renderListe(decisions);
        } catch (erreur) {
            if (numero !== sequence) return;

            resume.textContent = "";
            resultatsContainer.innerHTML = renderError(erreur?.message || "Erreur lors du chargement des décisions.");
            const bouton = resultatsContainer.querySelector("[data-decision-retry]");
            if (bouton) {
                bouton.addEventListener("click", () => lancerListe());
            }
        }
    };

    form.addEventListener("submit", (event) => {
        event.preventDefault();
        lancerListe();
    });

    form.addEventListener("reset", () => {
        window.setTimeout(() => lancerListe(), 0);
    });

    lancerListe();
}

function remplirDepuisUrl(form) {
    const params = new URLSearchParams(window.location.search);

    for (const element of form.elements) {
        if (!element.name) continue;

        if (element.type === "checkbox") {
            element.checked = params.get(element.name) === element.value;
        } else if (params.has(element.name)) {
            element.value = params.get(element.name) || "";
        }
    }
}

function lireFiltres(form) {
    const filtres = {};
    const donnees = new FormData(form);

    for (const [cle, valeur] of donnees.entries()) {
        if (typeof valeur !== "string") continue;
        const texte = valeur.trim();
        if (texte !== "") {
            filtres[cle] = texte;
        }
    }

    return filtres;
}

function mettreAJourUrl(filtres) {
    if (typeof window === "undefined" || !window.history?.replaceState) return;

    const params = new URLSearchParams();
    for (const [cle, valeur] of Object.entries(filtres)) {
        params.set(cle, valeur);
    }

    const query = params.toString();
    const url = `${window.location.pathname}${query ? `?${query}` : ""}`;
    window.history.replaceState(null, "", url);
}

function renderListe(decisions) {
    if (!Array.isArray(decisions) || decisions.length === 0) {
        return `
            <div class="decision-empty-state">
                <span class="decision-empty-icon"><i class="bi bi-journal-x"></i></span>
                <h2 class="decision-empty-title">Aucune décision</h2>
                <p class="decision-empty-text">
                    Aucune décision ne correspond à vos critères ou n'est accessible avec vos droits actuels.
                </p>
            </div>
        `;
    }

    return `
        <div class="decision-results">
            ${decisions.map(renderCarteDecision).join("")}
        </div>
    `;
}

function renderCarteDecision(decision) {
    const href = `/decision/decisions/${encodeURIComponent(decision.id)}`;
    const type = decision.type?.libelle || decision.type?.id || "Sans type";
    const auteur = [decision.auteur?.prenom, decision.auteur?.nom].filter(Boolean).join(" ") || "Auteur inconnu";
    const motsCles = Array.isArray(decision.motsCles) ? decision.motsCles : [];

    return `
        <article class="decision-card decision-result-card">
            <div class="decision-result-header">
                <div class="decision-result-badges">
                    <span class="decision-result-badge is-decision">
                        <i class="bi bi-journal-check"></i>
                        Décision
                    </span>
                    <span class="decision-result-badge">
                        <i class="bi bi-bookmark"></i>
                        ${escapeHtml(type)}
                    </span>
                    <span class="decision-result-badge ${decision.public ? "is-public" : "is-interne"}">
                        <i class="bi ${decision.public ? "bi-globe2" : "bi-lock"}"></i>
                        ${decision.public ? "Public" : "Interne"}
                    </span>
                    ${decision.archive ? `
                        <span class="decision-result-badge is-archive">
                            <i class="bi bi-archive"></i>
                            Archivé
                        </span>
                    ` : ""}
                </div>
                <time class="decision-result-date" datetime="${escapeHtml(decision.date || "")}">
                    ${escapeHtml(formatDateHeure(decision.date))}
                </time>
            </div>

            <h2 class="decision-result-title">
                <a href="${href}" data-link>${escapeHtml(decision.nom || "Sans titre")}</a>
            </h2>

            ${motsCles.length > 0 ? `
                <div class="decision-chip-list">
                    ${motsCles.map((mot) => `
                        <span class="decision-chip">
                            <i class="bi bi-tag"></i>
                            ${escapeHtml(mot.motCle || mot.id)}
                        </span>
                    `).join("")}
                </div>
            ` : ""}

            <div class="decision-result-footer">
                <span class="decision-result-author">
                    <i class="bi bi-person"></i>
                    ${escapeHtml(auteur)}
                </span>
                <a href="${href}" data-link class="btn btn-secondary btn-sm">
                    <i class="bi bi-eye"></i>
                    <span>Voir le détail</span>
                </a>
            </div>
        </article>
    `;
}

async function chargerComptesRendus() {
    const reponse = await apiHelper.decision.listerComptesRendus({});
    return extraireCollection(reponse);
}
