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
    formatDateHeure,
} from "../utils/helpers.js";

export async function initAgenda(root) {
    renderShell(root, {
        active: "agenda",
        title: "Agenda",
        subtitle: "Consultez les réunions à venir et les événements publics du département.",
        icon: "bi-calendar-event",
        content: renderLoading("Chargement de l'agenda..."),
    });

    try {
        const [meta, agenda] = await Promise.all([
            apiHelper.decision.meta(),
            apiHelper.decision.agenda(),
        ]);

        updateContent(root, renderPage(meta, agenda));
        brancherActions(root);
    } catch (erreur) {
        updateContent(root, renderError(erreur?.message || "Erreur lors du chargement de l'agenda."));
        const bouton = root.querySelector("[data-decision-retry]");
        if (bouton) {
            bouton.addEventListener("click", () => initAgenda(root));
        }
    }
}

function renderPage(meta, agenda) {
    const capacites = capacitesDepuisMeta(meta);
    const reunions = Array.isArray(agenda?.reunions) ? agenda.reunions : [];
    const evenements = Array.isArray(agenda?.evenements) ? agenda.evenements : [];

    return `
        ${renderCapabilityBanner(meta)}

        <div class="decision-page-heading">
            <div>
                <h2 class="decision-section-title">
                    <i class="bi bi-calendar-event"></i>
                    Réunions à venir
                </h2>
                <p class="decision-hint">Consultez les prochaines réunions du département.</p>
            </div>
            ${capacites.gerer ? `
                <button type="button" class="btn btn-primary" data-agenda-toggle-form aria-expanded="false">
                    <i class="bi bi-plus-lg"></i>
                    <span>Ajouter une réunion</span>
                </button>
            ` : ""}
        </div>

        ${capacites.gerer ? renderFormulaireReunion() : ""}

        ${renderReunions(reunions)}

        <div class="decision-page-heading decision-agenda-section">
            <div>
                <h2 class="decision-section-title">
                    <i class="bi bi-calendar-star"></i>
                    Événements publics
                </h2>
                <p class="decision-hint">Retrouvez les dates des prochains événements du département.</p>
            </div>
        </div>

        ${renderEvenements(evenements)}
    `;
}

function renderFormulaireReunion() {
    return `
        <form class="decision-card decision-form decision-agenda-form" data-agenda-reunion-form novalidate hidden>
            <div class="decision-form-grid">
                <div class="form-group decision-form-field-wide">
                    <label for="agenda-reunion-nom" class="form-label">Nom de la réunion</label>
                    <input type="text"
                           id="agenda-reunion-nom"
                           name="nom"
                           class="form-control"
                           maxlength="32"
                           required>
                </div>

                <div class="form-group">
                    <label for="agenda-reunion-date" class="form-label">Date et heure</label>
                    <input type="datetime-local"
                           id="agenda-reunion-date"
                           name="date"
                           class="form-control"
                           required>
                </div>

                <div class="form-group">
                    <label for="agenda-reunion-lieu" class="form-label">Lieu</label>
                    <input type="text"
                           id="agenda-reunion-lieu"
                           name="lieu"
                           class="form-control"
                           maxlength="32"
                           required>
                </div>
            </div>

            <div class="decision-form-message" data-agenda-form-message role="alert"></div>

            <div class="decision-form-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check2"></i>
                    <span>Ajouter la réunion</span>
                </button>
                <button type="button" class="btn btn-secondary" data-agenda-cancel-form>
                    <i class="bi bi-x-lg"></i>
                    <span>Annuler</span>
                </button>
            </div>
        </form>
    `;
}

function renderReunions(reunions) {
    if (reunions.length === 0) {
        return `
            <div class="decision-empty-state">
                <span class="decision-empty-icon"><i class="bi bi-calendar-x"></i></span>
                <h2 class="decision-empty-title">Aucune réunion à venir</h2>
                <p class="decision-empty-text">Aucune réunion n'est programmée pour le moment.</p>
            </div>
        `;
    }

    return `
        <div class="decision-results">
            ${reunions.map((reunion) => `
                <article class="decision-card decision-result-card">
                    <div class="decision-result-header">
                        <div class="decision-result-badges">
                            <span class="decision-result-badge is-decision">
                                <i class="bi bi-calendar-event"></i>
                                Réunion
                            </span>
                            <span class="decision-result-badge">
                                <i class="bi bi-flag"></i>
                                ${escapeHtml(reunion.statut || "Planifiée")}
                            </span>
                        </div>
                        <time class="decision-result-date" datetime="${escapeHtml(reunion.date || "")}">
                            ${escapeHtml(formatDateHeure(reunion.date))}
                        </time>
                    </div>
                    <h2 class="decision-result-title">${escapeHtml(reunion.nom || "Sans titre")}</h2>
                    <p class="decision-result-description">
                        <i class="bi bi-geo-alt"></i>
                        ${escapeHtml(reunion.lieu || "Lieu non renseigné")}
                    </p>
                </article>
            `).join("")}
        </div>
    `;
}

function renderEvenements(evenements) {
    if (evenements.length === 0) {
        return `
            <div class="decision-empty-state">
                <span class="decision-empty-icon"><i class="bi bi-calendar-x"></i></span>
                <h2 class="decision-empty-title">Aucun événement à venir</h2>
                <p class="decision-empty-text">Aucun événement public n'est programmé pour le moment.</p>
            </div>
        `;
    }

    return `
        <div class="decision-results">
            ${evenements.map((evenement) => {
                const organisateur = [evenement.organisateur?.prenom, evenement.organisateur?.nom]
                    .filter(Boolean)
                    .join(" ") || "Organisateur inconnu";
                const lieu = [evenement.adresse, evenement.codePostal, evenement.ville]
                    .filter(Boolean)
                    .join(", ");

                return `
                    <article class="decision-card decision-result-card">
                        <div class="decision-result-header">
                            <div class="decision-result-badges">
                                <span class="decision-result-badge is-public">
                                    <i class="bi bi-calendar-star"></i>
                                    Événement public
                                </span>
                                ${evenement.ville ? `
                                    <span class="decision-result-badge">
                                        <i class="bi bi-geo-alt"></i>
                                        ${escapeHtml(evenement.ville)}
                                    </span>
                                ` : ""}
                            </div>
                            <time class="decision-result-date" datetime="${escapeHtml(evenement.date || "")}">
                                ${escapeHtml(formatDateHeure(evenement.date))}
                            </time>
                        </div>
                        <h2 class="decision-result-title">${escapeHtml(evenement.nom || "Sans titre")}</h2>
                        ${evenement.description ? `
                            <p class="decision-result-description">${escapeHtml(evenement.description)}</p>
                        ` : ""}
                        <div class="decision-result-footer">
                            <span class="decision-result-author">
                                <i class="bi bi-person"></i>
                                ${escapeHtml(organisateur)}
                            </span>
                            <span class="decision-result-author">
                                <i class="bi bi-geo-alt"></i>
                                ${escapeHtml(lieu || "Lieu non renseigné")}
                            </span>
                        </div>
                    </article>
                `;
            }).join("")}
        </div>
    `;
}

function brancherActions(root) {
    const toggle = root.querySelector("[data-agenda-toggle-form]");
    const form = root.querySelector("[data-agenda-reunion-form]");
    const cancel = root.querySelector("[data-agenda-cancel-form]");

    if (toggle && form) {
        const basculer = (ouvrir) => {
            form.hidden = !ouvrir;
            toggle.setAttribute("aria-expanded", ouvrir ? "true" : "false");
            if (ouvrir) {
                const premierChamp = form.querySelector("input");
                if (premierChamp) premierChamp.focus();
            }
        };

        toggle.addEventListener("click", () => basculer(form.hidden));
        if (cancel) {
            cancel.addEventListener("click", () => basculer(false));
        }
    }

    if (!form) return;

    const message = form.querySelector("[data-agenda-form-message]");

    form.addEventListener("submit", async (event) => {
        event.preventDefault();

        const donnees = new FormData(form);
        const nom = String(donnees.get("nom") || "").trim();
        const date = String(donnees.get("date") || "");
        const lieu = String(donnees.get("lieu") || "").trim();

        if (!nom || !date || !lieu) {
            afficherMessage(message, "Veuillez renseigner le nom, la date et le lieu de la réunion.");
            return;
        }

        const bouton = form.querySelector('button[type="submit"]');
        if (bouton) bouton.disabled = true;
        afficherMessage(message, "Enregistrement en cours...", "info");

        try {
            await apiHelper.decision.creerReunion({nom, date, lieu});
            await initAgenda(root);
        } catch (erreur) {
            afficherMessage(message, erreur?.message || "Erreur lors de l'ajout de la réunion.");
            if (bouton) bouton.disabled = false;
        }
    });
}

function afficherMessage(element, texte, type = "error") {
    if (!element) return;

    element.textContent = texte || "";
    element.dataset.type = texte ? type : "";
}
