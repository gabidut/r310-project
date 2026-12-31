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

export async function initRecherche(root) {
    renderShell(root, {
        active: "recherche",
        title: "Recherche",
        subtitle: "Recherchez dans les décisions et les comptes rendus du département.",
        icon: "bi-search",
        content: renderLoading("Chargement de la recherche..."),
    });

    try {
        const meta = await apiHelper.decision.meta();
        updateContent(root, renderPage(meta));
        initialiserFormulaire(root);
    } catch (erreur) {
        updateContent(root, renderError(erreur?.message || "Erreur lors du chargement des données."));
        const bouton = root.querySelector("[data-decision-retry]");
        if (bouton) {
            bouton.addEventListener("click", () => initRecherche(root));
        }
    }
}

function renderPage(meta) {
    const capacites = capacitesDepuisMeta(meta);
    const typesDecision = Array.isArray(meta?.typesDecision) ? meta.typesDecision : [];
    const typesCompteRendu = Array.isArray(meta?.typesCompteRendu) ? meta.typesCompteRendu : [];
    const motsCles = Array.isArray(meta?.motsCles) ? meta.motsCles : [];

    return `
        ${renderCapabilityBanner(meta)}

        <form class="decision-card decision-search-form" data-decision-search-form novalidate>
            <div class="decision-search-grid">
                <div class="form-group decision-search-field-wide">
                    <label for="decision-search-recherche" class="form-label">Rechercher</label>
                    <div class="input-icon-group">
                        <i class="bi bi-search input-icon-left"></i>
                        <input type="search"
                               id="decision-search-recherche"
                               name="recherche"
                               class="form-control"
                               maxlength="255"
                               autocomplete="off"
                               placeholder="Nom, description, mot-clé...">
                    </div>
                </div>

                <div class="form-group">
                    <label for="decision-search-nature" class="form-label">Nature</label>
                    <select id="decision-search-nature" name="nature" class="form-control">
                        <option value="tous">Tous</option>
                        <option value="decision">Décisions</option>
                        <option value="compte-rendu">Comptes rendus</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="decision-search-type" class="form-label">Type</label>
                    <select id="decision-search-type" name="typeId" class="form-control">
                        <option value="">Tous les types</option>
                        ${renderTypeOptions(typesDecision, typesCompteRendu)}
                    </select>
                </div>

                <div class="form-group">
                    <label for="decision-search-mot-cle" class="form-label">Mot-clé</label>
                    <select id="decision-search-mot-cle" name="motCleId" class="form-control">
                        <option value="">Tous les mots-clés</option>
                        ${motsCles.map((mot) => `
                            <option value="${escapeHtml(mot.id)}">${escapeHtml(mot.motCle || mot.libelle || mot.id)}</option>
                        `).join("")}
                    </select>
                </div>

                <div class="form-group">
                    <label for="decision-search-date-debut" class="form-label">Date de début</label>
                    <input type="date" id="decision-search-date-debut" name="dateDebut" class="form-control">
                </div>

                <div class="form-group">
                    <label for="decision-search-date-fin" class="form-label">Date de fin</label>
                    <input type="date" id="decision-search-date-fin" name="dateFin" class="form-control">
                </div>

                ${capacites.lireArchives ? `
                    <div class="form-group decision-search-checkbox">
                        <label for="decision-search-archive" class="decision-search-checkbox-label">
                            <input type="checkbox" id="decision-search-archive" name="archive" value="1">
                            <span>Inclure les archives</span>
                        </label>
                    </div>
                ` : ""}
            </div>

            <div class="decision-search-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-search"></i>
                    <span>Rechercher</span>
                </button>
                <button type="reset" class="btn btn-secondary">
                    <i class="bi bi-arrow-counterclockwise"></i>
                    <span>Réinitialiser</span>
                </button>
            </div>
        </form>

        <div class="decision-search-summary" data-decision-search-summary aria-live="polite"></div>
        <div data-decision-search-results></div>
    `;
}

function renderTypeOptions(typesDecision, typesCompteRendu) {
    const groupes = [];

    if (typesDecision.length > 0) {
        groupes.push(`
            <optgroup label="Décisions">
                ${typesDecision.map((type) => `
                    <option value="${escapeHtml(type.id)}">${escapeHtml(type.libelle || type.id)}</option>
                `).join("")}
            </optgroup>
        `);
    }

    if (typesCompteRendu.length > 0) {
        groupes.push(`
            <optgroup label="Comptes rendus">
                ${typesCompteRendu.map((type) => `
                    <option value="${escapeHtml(type.id)}">${escapeHtml(type.libelle || type.id)}</option>
                `).join("")}
            </optgroup>
        `);
    }

    return groupes.join("");
}

function initialiserFormulaire(root) {
    const form = root.querySelector("[data-decision-search-form]");
    const resultatsContainer = root.querySelector("[data-decision-search-results]");
    const resume = root.querySelector("[data-decision-search-summary]");

    if (!form || !resultatsContainer || !resume) return;

    remplirDepuisUrl(form);

    let sequence = 0;

    const lancerRecherche = async () => {
        const numero = ++sequence;
        const filtres = lireFiltres(form);
        mettreAJourUrl(filtres);

        resume.textContent = "";
        resultatsContainer.innerHTML = renderLoading("Recherche en cours...");

        try {
            const reponse = await apiHelper.decision.rechercher(filtres);
            if (numero !== sequence) return;

            const resultats = extraireCollection(reponse);
            resume.textContent = resultats.length === 0
                ? "Aucun résultat"
                : resultats.length === 1
                    ? "1 résultat"
                    : `${resultats.length} résultats`;
            resultatsContainer.innerHTML = renderResultats(resultats);
        } catch (erreur) {
            if (numero !== sequence) return;

            resume.textContent = "";
            resultatsContainer.innerHTML = renderError(erreur?.message || "Erreur lors de la recherche.");
            const bouton = resultatsContainer.querySelector("[data-decision-retry]");
            if (bouton) {
                bouton.addEventListener("click", () => lancerRecherche());
            }
        }
    };

    form.addEventListener("submit", (event) => {
        event.preventDefault();
        lancerRecherche();
    });

    form.addEventListener("reset", () => {
        window.setTimeout(() => lancerRecherche(), 0);
    });

    lancerRecherche();
}

function remplirDepuisUrl(form) {
    const params = new URLSearchParams(window.location.search);
    if ([...params.keys()].length === 0) return;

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

function renderResultats(resultats) {
    if (!Array.isArray(resultats) || resultats.length === 0) {
        return `
            <div class="decision-empty-state">
                <span class="decision-empty-icon"><i class="bi bi-search"></i></span>
                <h2 class="decision-empty-title">Aucun résultat</h2>
                <p class="decision-empty-text">
                    Aucun élément ne correspond à votre recherche ou n'est accessible avec vos droits actuels.
                </p>
            </div>
        `;
    }

    return `
        <div class="decision-results">
            ${resultats.map(renderResultat).join("")}
        </div>
    `;
}

function renderResultat(resultat) {
    const estDecision = resultat.nature === "decision";
    const href = estDecision
        ? `/decision/decisions/${encodeURIComponent(resultat.id)}`
        : `/decision/comptes-rendus/${encodeURIComponent(resultat.id)}`;
    const nature = estDecision ? "Décision" : "Compte rendu";
    const iconeNature = estDecision ? "bi-journal-check" : "bi-journal-text";
    const type = resultat.type?.libelle || resultat.type?.id || "Sans type";
    const auteur = [resultat.auteur?.prenom, resultat.auteur?.nom].filter(Boolean).join(" ");
    const visibilite = resultat.public ? "Public" : "Interne";
    const iconeVisibilite = resultat.public ? "bi-globe2" : "bi-lock";
    const badgeArchive = resultat.archive
        ? `<span class="decision-result-badge is-archive"><i class="bi bi-archive"></i> Archivé</span>`
        : "";

    return `
        <article class="decision-card decision-result-card">
            <div class="decision-result-header">
                <div class="decision-result-badges">
                    <span class="decision-result-badge ${estDecision ? "is-decision" : "is-compte-rendu"}">
                        <i class="bi ${iconeNature}"></i>
                        ${nature}
                    </span>
                    <span class="decision-result-badge">
                        <i class="bi bi-bookmark"></i>
                        ${escapeHtml(type)}
                    </span>
                    <span class="decision-result-badge ${resultat.public ? "is-public" : "is-interne"}">
                        <i class="bi ${iconeVisibilite}"></i>
                        ${visibilite}
                    </span>
                    ${badgeArchive}
                </div>
                <time class="decision-result-date" datetime="${escapeHtml(resultat.date || "")}">
                    ${escapeHtml(formatDateHeure(resultat.date))}
                </time>
            </div>

            <h2 class="decision-result-title">
                <a href="${href}" data-link>${escapeHtml(resultat.nom || "Sans titre")}</a>
            </h2>

            ${resultat.description ? `
                <p class="decision-result-description">${escapeHtml(resultat.description)}</p>
            ` : ""}

            <div class="decision-result-footer">
                <span class="decision-result-author">
                    <i class="bi bi-person"></i>
                    ${escapeHtml(auteur || "Auteur inconnu")}
                </span>
                <a href="${href}" data-link class="btn btn-secondary btn-sm">
                    <i class="bi bi-eye"></i>
                    <span>Voir le détail</span>
                </a>
            </div>
        </article>
    `;
}
