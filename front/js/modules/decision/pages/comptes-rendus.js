import apiHelper from "../../../api/index.js";
import {
    renderCapabilityBanner,
    renderError,
    renderLoading,
    renderShell,
    updateContent,
} from "../components/layout.js";
import {
    brancherFormulaireCompteRendu,
    renderCompteRenduForm,
} from "../components/compte-rendu-form.js";
import {
    capacitesDepuisMeta,
    escapeHtml,
    extraireCollection,
    formatDateHeure,
    naviguerVers,
} from "../utils/helpers.js";

export async function initComptesRendus(root) {
    const creation = new URLSearchParams(window.location.search).get("action") === "nouveau";

    renderShell(root, {
        active: "comptes-rendus",
        title: "Comptes rendus",
        subtitle: "Consultez et gérez les comptes rendus des instances du département.",
        icon: "bi-journal-text",
        content: renderLoading("Chargement des comptes rendus..."),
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
                            <p>La création d'un compte rendu est réservée aux gestionnaires du département.</p>
                            <a href="/decision/comptes-rendus" data-link class="btn btn-secondary btn-sm">
                                <i class="bi bi-arrow-left"></i>
                                <span>Retour à la liste</span>
                            </a>
                        </div>
                    </div>
                `);
                return;
            }

            updateContent(root, `
                ${renderCapabilityBanner(meta)}
                <div class="decision-page-heading">
                    <div>
                        <h2 class="decision-section-title">
                            <i class="bi bi-plus-circle"></i>
                            Nouveau compte rendu
                        </h2>
                        <p class="decision-hint">Le compte rendu sera rattaché à un type de conseil.</p>
                    </div>
                    <a href="/decision/comptes-rendus" data-link class="btn btn-secondary btn-sm">
                        <i class="bi bi-arrow-left"></i>
                        <span>Retour à la liste</span>
                    </a>
                </div>
                ${renderCompteRenduForm({mode: "creation", meta})}
            `);

            brancherFormulaireCompteRendu(root, {
                onSuccess: (compteRendu) => naviguerVers(`/decision/comptes-rendus/${encodeURIComponent(compteRendu.id)}`),
            });
            return;
        }

        updateContent(root, renderListePage(meta));
        initialiserListe(root);
    } catch (erreur) {
        updateContent(root, renderError(erreur?.message || "Erreur lors du chargement des comptes rendus."));
        const bouton = root.querySelector("[data-decision-retry]");
        if (bouton) {
            bouton.addEventListener("click", () => initComptesRendus(root));
        }
    }
}

function renderListePage(meta) {
    const capacites = capacitesDepuisMeta(meta);
    const typesCompteRendu = Array.isArray(meta?.typesCompteRendu) ? meta.typesCompteRendu : [];

    return `
        ${renderCapabilityBanner(meta)}

        <div class="decision-page-heading">
            <div>
                <h2 class="decision-section-title">
                    <i class="bi bi-journal-text"></i>
                    Liste des comptes rendus
                </h2>
                <p class="decision-hint">Filtrez les comptes rendus par nom, type de conseil ou date.</p>
            </div>
            ${capacites.gerer ? `
                <a href="/decision/comptes-rendus?action=nouveau" data-link class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i>
                    <span>Nouveau compte rendu</span>
                </a>
            ` : ""}
        </div>

        <form class="decision-card decision-search-form decision-list-filters" data-compte-rendu-list-filters novalidate>
            <div class="decision-search-grid">
                <div class="form-group decision-search-field-wide">
                    <label for="compte-rendu-list-recherche" class="form-label">Rechercher</label>
                    <div class="input-icon-group">
                        <i class="bi bi-search input-icon-left"></i>
                        <input type="search"
                               id="compte-rendu-list-recherche"
                               name="recherche"
                               class="form-control"
                               maxlength="255"
                               autocomplete="off"
                               placeholder="Nom du compte rendu...">
                    </div>
                </div>

                <div class="form-group">
                    <label for="compte-rendu-list-type" class="form-label">Type de conseil</label>
                    <select id="compte-rendu-list-type" name="typeId" class="form-control">
                        <option value="">Tous les types</option>
                        ${typesCompteRendu.map((type) => `
                            <option value="${escapeHtml(type.id)}">${escapeHtml(type.libelle || type.id)}</option>
                        `).join("")}
                    </select>
                </div>

                <div class="form-group">
                    <label for="compte-rendu-list-date-debut" class="form-label">Date de début</label>
                    <input type="date" id="compte-rendu-list-date-debut" name="dateDebut" class="form-control">
                </div>

                <div class="form-group">
                    <label for="compte-rendu-list-date-fin" class="form-label">Date de fin</label>
                    <input type="date" id="compte-rendu-list-date-fin" name="dateFin" class="form-control">
                </div>

                ${capacites.lireArchives ? `
                    <div class="form-group decision-search-checkbox">
                        <label for="compte-rendu-list-archive" class="decision-search-checkbox-label">
                            <input type="checkbox" id="compte-rendu-list-archive" name="archive" value="1">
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

        <div class="decision-search-summary" data-compte-rendu-list-summary aria-live="polite"></div>
        <div data-compte-rendu-list-results></div>
    `;
}

function initialiserListe(root) {
    const form = root.querySelector("[data-compte-rendu-list-filters]");
    const resultatsContainer = root.querySelector("[data-compte-rendu-list-results]");
    const resume = root.querySelector("[data-compte-rendu-list-summary]");

    if (!form || !resultatsContainer || !resume) return;

    remplirDepuisUrl(form);

    let sequence = 0;

    const lancerListe = async () => {
        const numero = ++sequence;
        const filtres = lireFiltres(form);
        mettreAJourUrl(filtres);

        resume.textContent = "";
        resultatsContainer.innerHTML = renderLoading("Chargement des comptes rendus...");

        try {
            const reponse = await apiHelper.decision.listerComptesRendus(filtres);
            if (numero !== sequence) return;

            const comptesRendus = extraireCollection(reponse);
            resume.textContent = comptesRendus.length === 0
                ? "Aucun compte rendu"
                : comptesRendus.length === 1
                    ? "1 compte rendu"
                    : `${comptesRendus.length} comptes rendus`;
            resultatsContainer.innerHTML = renderListe(comptesRendus);
        } catch (erreur) {
            if (numero !== sequence) return;

            resume.textContent = "";
            resultatsContainer.innerHTML = renderError(erreur?.message || "Erreur lors du chargement des comptes rendus.");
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

function renderListe(comptesRendus) {
    if (!Array.isArray(comptesRendus) || comptesRendus.length === 0) {
        return `
            <div class="decision-empty-state">
                <span class="decision-empty-icon"><i class="bi bi-journal-x"></i></span>
                <h2 class="decision-empty-title">Aucun compte rendu</h2>
                <p class="decision-empty-text">
                    Aucun compte rendu ne correspond à vos critères ou n'est accessible avec vos droits actuels.
                </p>
            </div>
        `;
    }

    return `
        <div class="decision-results">
            ${comptesRendus.map(renderCarteCompteRendu).join("")}
        </div>
    `;
}

function renderCarteCompteRendu(compteRendu) {
    const href = `/decision/comptes-rendus/${encodeURIComponent(compteRendu.id)}`;
    const type = compteRendu.type?.libelle || compteRendu.type?.id || "Sans type";
    const auteur = [compteRendu.auteur?.prenom, compteRendu.auteur?.nom].filter(Boolean).join(" ") || "Auteur inconnu";

    return `
        <article class="decision-card decision-result-card">
            <div class="decision-result-header">
                <div class="decision-result-badges">
                    <span class="decision-result-badge is-compte-rendu">
                        <i class="bi bi-journal-text"></i>
                        Compte rendu
                    </span>
                    <span class="decision-result-badge">
                        <i class="bi bi-bookmark"></i>
                        ${escapeHtml(type)}
                    </span>
                    <span class="decision-result-badge ${compteRendu.public ? "is-public" : "is-interne"}">
                        <i class="bi ${compteRendu.public ? "bi-globe2" : "bi-lock"}"></i>
                        ${compteRendu.public ? "Public" : "Interne"}
                    </span>
                    ${compteRendu.archive ? `
                        <span class="decision-result-badge is-archive">
                            <i class="bi bi-archive"></i>
                            Archivé
                        </span>
                    ` : ""}
                </div>
                <time class="decision-result-date" datetime="${escapeHtml(compteRendu.date || "")}">
                    ${escapeHtml(formatDateHeure(compteRendu.date))}
                </time>
            </div>

            <h2 class="decision-result-title">
                <a href="${href}" data-link>${escapeHtml(compteRendu.nom || "Sans titre")}</a>
            </h2>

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
