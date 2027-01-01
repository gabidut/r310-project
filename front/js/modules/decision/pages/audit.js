import apiHelper from "../../../api/index.js";
import {
    renderCapabilityBanner,
    renderError,
    renderLoading,
    renderShell,
    updateContent,
} from "../components/layout.js";
import {
    capacitesDepuisMeta,
    escapeHtml,
    extraireCollection,
    formatDateHeure,
} from "../utils/helpers.js";

const LIBELLES_EVENEMENTS = {
    Creation: "Création",
    Publication: "Publication",
    Depublication: "Dépublication",
    Archivage: "Archivage",
    Desarchivage: "Désarchivage",
    Modification: "Modification",
};

export async function initAudit(root) {
    renderShell(root, {
        active: "home",
        title: "Journal d'audit",
        subtitle: "Consultez l'historique global des décisions et des comptes rendus.",
        icon: "bi-shield-check",
        content: renderLoading("Chargement du journal d'audit..."),
    });

    try {
        const meta = await apiHelper.decision.meta();
        const capacites = capacitesDepuisMeta(meta);

        if (!capacites.gerer) {
            updateContent(root, `
                ${renderCapabilityBanner(meta)}
                <div class="decision-alert decision-alert-error" role="alert">
                    <i class="bi bi-lock"></i>
                    <div class="decision-alert-body">
                        <strong>Accès refusé</strong>
                        <p>Le journal d'audit est réservé aux gestionnaires du département.</p>
                        <a href="/decision" data-link class="btn btn-secondary btn-sm">
                            <i class="bi bi-arrow-left"></i>
                            <span>Retour à l'accueil</span>
                        </a>
                    </div>
                </div>
            `);
            return;
        }

        updateContent(root, renderPage(meta));
        initialiserListe(root);
    } catch (erreur) {
        updateContent(root, renderError(erreur?.message || "Erreur lors du chargement du journal d'audit."));
        const bouton = root.querySelector("[data-decision-retry]");
        if (bouton) {
            bouton.addEventListener("click", () => initAudit(root));
        }
    }
}

function renderPage(meta) {
    return `
        ${renderCapabilityBanner(meta)}

        <div class="decision-page-heading">
            <div>
                <h2 class="decision-section-title">
                    <i class="bi bi-shield-check"></i>
                    Journal d'audit
                </h2>
                <p class="decision-hint">Toutes les modifications enregistrées sur les décisions et les comptes rendus.</p>
            </div>
        </div>

        <form class="decision-card decision-search-form decision-list-filters" data-audit-filters novalidate>
            <div class="decision-search-grid">
                <div class="form-group decision-search-field-wide">
                    <label for="audit-recherche" class="form-label">Rechercher</label>
                    <div class="input-icon-group">
                        <i class="bi bi-search input-icon-left"></i>
                        <input type="search"
                               id="audit-recherche"
                               name="recherche"
                               class="form-control"
                               maxlength="255"
                               autocomplete="off"
                               placeholder="Nom, description, auteur...">
                    </div>
                </div>

                <div class="form-group">
                    <label for="audit-entite" class="form-label">Élément</label>
                    <select id="audit-entite" name="entite" class="form-control">
                        <option value="">Tous les éléments</option>
                        <option value="decision">Décisions</option>
                        <option value="compte-rendu">Comptes rendus</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="audit-type" class="form-label">Action</label>
                    <select id="audit-type" name="type" class="form-control">
                        <option value="">Toutes les actions</option>
                        <option value="Creation">Création</option>
                        <option value="Modification">Modification</option>
                        <option value="Publication">Publication</option>
                        <option value="Depublication">Dépublication</option>
                        <option value="Archivage">Archivage</option>
                        <option value="Desarchivage">Désarchivage</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="audit-date-debut" class="form-label">Date de début</label>
                    <input type="date" id="audit-date-debut" name="dateDebut" class="form-control">
                </div>

                <div class="form-group">
                    <label for="audit-date-fin" class="form-label">Date de fin</label>
                    <input type="date" id="audit-date-fin" name="dateFin" class="form-control">
                </div>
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

        <div class="decision-search-summary" data-audit-summary aria-live="polite"></div>
        <div data-audit-results></div>
    `;
}

function initialiserListe(root) {
    const form = root.querySelector("[data-audit-filters]");
    const resultatsContainer = root.querySelector("[data-audit-results]");
    const resume = root.querySelector("[data-audit-summary]");

    if (!form || !resultatsContainer || !resume) return;

    remplirDepuisUrl(form);

    let sequence = 0;

    const lancerListe = async () => {
        const numero = ++sequence;
        const filtres = lireFiltres(form);
        mettreAJourUrl(filtres);

        resume.textContent = "";
        resultatsContainer.innerHTML = renderLoading("Chargement du journal d'audit...");

        try {
            const reponse = await apiHelper.decision.audit(filtres);
            if (numero !== sequence) return;

            const entrees = extraireCollection(reponse);
            resume.textContent = entrees.length === 0
                ? "Aucune entrée"
                : entrees.length === 1
                    ? "1 entrée"
                    : `${entrees.length} entrées`;
            resultatsContainer.innerHTML = renderEntrees(entrees);
        } catch (erreur) {
            if (numero !== sequence) return;

            resume.textContent = "";
            resultatsContainer.innerHTML = renderError(erreur?.message || "Erreur lors du chargement du journal d'audit.");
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

function renderEntrees(entrees) {
    if (!Array.isArray(entrees) || entrees.length === 0) {
        return `
            <div class="decision-empty-state">
                <span class="decision-empty-icon"><i class="bi bi-shield-x"></i></span>
                <h2 class="decision-empty-title">Aucune entrée</h2>
                <p class="decision-empty-text">
                    Aucune modification ne correspond à vos critères.
                </p>
            </div>
        `;
    }

    return `
        <section class="decision-card decision-history">
            <ol class="decision-history-list">
                ${entrees.map(renderEntree).join("")}
            </ol>
        </section>
    `;
}

function renderEntree(entree) {
    const estDecision = entree.entite === "decision";
    const libelleEntite = estDecision ? "Décision" : "Compte rendu";
    const chemin = estDecision ? "decisions" : "comptes-rendus";
    const href = `/decision/${chemin}/${encodeURIComponent(entree.entiteId || "")}`;
    const libelleType = LIBELLES_EVENEMENTS[entree.type] || entree.type || "Modification";
    const auteur = [entree.auteur?.prenom, entree.auteur?.nom].filter(Boolean).join(" ") || "Auteur inconnu";

    return `
        <li class="decision-history-item">
            <div class="decision-history-header">
                <div class="decision-result-badges">
                    <span class="decision-result-badge ${estDecision ? "is-decision" : "is-compte-rendu"}">
                        <i class="bi ${estDecision ? "bi-journal-check" : "bi-journal-text"}"></i>
                        ${escapeHtml(libelleEntite)}
                    </span>
                    <span class="decision-result-badge">${escapeHtml(libelleType)}</span>
                </div>
                <time datetime="${escapeHtml(entree.date || "")}">
                    ${escapeHtml(formatDateHeure(entree.date))}
                </time>
            </div>
            <p class="decision-history-text">
                ${escapeHtml(entree.description || libelleType)}
            </p>
            <p class="decision-history-author">
                <i class="bi bi-person"></i>
                ${escapeHtml(auteur)}
                <span aria-hidden="true">·</span>
                <a class="decision-history-link" href="${href}" data-link>
                    ${escapeHtml(entree.entiteNom || entree.entiteId || "Voir l'élément")}
                </a>
            </p>
        </li>
    `;
}
