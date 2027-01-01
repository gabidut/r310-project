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
    brancherDiffusionPanel,
    renderDiffusionPanel,
} from "../components/diffusion-panel.js";
import {
    capacitesDepuisMeta,
    escapeHtml,
    formatDate,
    formatDateHeure,
    naviguerVers,
} from "../utils/helpers.js";

const LIBELLES_EVENEMENTS = {
    Creation: "Création",
    Publication: "Publication",
    Depublication: "Dépublication",
    Archivage: "Archivage",
    Desarchivage: "Désarchivage",
    Modification: "Modification",
};

export async function initCompteRendu(root) {
    const id = extraireIdCompteRendu();
    const edition = new URLSearchParams(window.location.search).get("edition") === "1";

    renderShell(root, {
        active: "comptes-rendus",
        title: "Compte rendu",
        subtitle: "Consultez les informations détaillées d'un compte rendu.",
        icon: "bi-file-earmark-text",
        content: renderLoading("Chargement du compte rendu..."),
    });

    try {
        const [meta, compteRendu] = await Promise.all([
            apiHelper.decision.meta(),
            apiHelper.decision.obtenirCompteRendu(id),
        ]);
        const capacites = capacitesDepuisMeta(meta);

        if (edition && capacites.gerer) {
            updateContent(root, `
                ${renderCapabilityBanner(meta)}
                <div class="decision-page-heading">
                    <div>
                        <h2 class="decision-section-title">
                            <i class="bi bi-pencil"></i>
                            Modifier le compte rendu
                        </h2>
                        <p class="decision-hint">Mettez à jour les informations du compte rendu.</p>
                    </div>
                    <a href="/decision/comptes-rendus/${encodeURIComponent(id)}" data-link class="btn btn-secondary btn-sm">
                        <i class="bi bi-arrow-left"></i>
                        <span>Retour au détail</span>
                    </a>
                </div>
                ${renderCompteRenduForm({mode: "edition", meta, compteRendu})}
            `);

            brancherFormulaireCompteRendu(root, {
                onSuccess: () => naviguerVers(`/decision/comptes-rendus/${encodeURIComponent(id)}`),
            });
            return;
        }

        updateContent(root, renderDetail(meta, compteRendu, edition && !capacites.gerer));
        brancherActionsDetail(root, compteRendu);
        brancherDiffusionPanel(root, { entite: "compte-rendu", id: compteRendu.id, nom: compteRendu.nom });
    } catch (erreur) {
        updateContent(root, renderError(erreur?.message || "Erreur lors du chargement du compte rendu."));
        const bouton = root.querySelector("[data-decision-retry]");
        if (bouton) {
            bouton.addEventListener("click", () => initCompteRendu(root));
        }
    }
}

function renderDetail(meta, compteRendu, editionRefusee) {
    const capacites = capacitesDepuisMeta(meta);
    const auteur = [compteRendu.auteur?.prenom, compteRendu.auteur?.nom].filter(Boolean).join(" ") || "Auteur inconnu";
    const type = compteRendu.type?.libelle || compteRendu.type?.id || "Sans type";

    const actions = capacites.gerer ? `
        <div class="decision-detail-actions">
            <a href="/decision/comptes-rendus/${encodeURIComponent(compteRendu.id)}?edition=1"
               data-link
               class="btn btn-primary btn-sm">
                <i class="bi bi-pencil"></i>
                <span>Modifier</span>
            </a>
            <a href="/decision/decisions?action=nouvelle&compteRenduId=${encodeURIComponent(compteRendu.id)}"
               data-link
               class="btn btn-secondary btn-sm">
                <i class="bi bi-plus-lg"></i>
                <span>Ajouter une décision</span>
            </a>
            <button type="button" class="btn btn-secondary btn-sm" data-compte-rendu-action="public">
                <i class="bi ${compteRendu.public ? "bi-eye-slash" : "bi-globe2"}"></i>
                <span>${compteRendu.public ? "Dépublier" : "Publier"}</span>
            </button>
            <button type="button" class="btn btn-secondary btn-sm" data-compte-rendu-action="archive">
                <i class="bi ${compteRendu.archive ? "bi-arrow-up-square" : "bi-archive"}"></i>
                <span>${compteRendu.archive ? "Désarchiver" : "Archiver"}</span>
            </button>
            <button type="button" class="btn btn-secondary btn-sm" data-diffusion-toggle>
                <i class="bi bi-envelope-paper"></i>
                <span>Diffuser</span>
            </button>
            <button type="button" class="btn btn-danger btn-sm" data-compte-rendu-action="delete">
                <i class="bi bi-trash"></i>
                <span>Supprimer</span>
            </button>
        </div>
    ` : `
        <p class="decision-hint">
            <i class="bi bi-lock"></i>
            Consultation uniquement : les actions sont réservées aux gestionnaires du département.
        </p>
    `;

    return `
        ${renderCapabilityBanner(meta)}
        ${editionRefusee ? `
            <div class="decision-alert decision-alert-error" role="alert">
                <i class="bi bi-lock"></i>
                <div class="decision-alert-body">
                    <strong>Modification refusée</strong>
                    <p>La modification est réservée aux gestionnaires du département.</p>
                </div>
            </div>
        ` : ""}

        <article class="decision-card decision-detail">
            <header class="decision-detail-header">
                <div>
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
                    <h2 class="decision-detail-title">${escapeHtml(compteRendu.nom || "Sans titre")}</h2>
                </div>
                ${actions}
            </header>

            <div class="decision-detail-meta">
                <span><i class="bi bi-calendar3"></i> ${escapeHtml(formatDateHeure(compteRendu.date))}</span>
                <span><i class="bi bi-person"></i> ${escapeHtml(auteur)}</span>
            </div>

            <section class="decision-detail-section">
                <h3>Description / ordre du jour</h3>
                <p>${compteRendu.description ? escapeHtml(compteRendu.description) : "Aucune description renseignée."}</p>
            </section>

            <section class="decision-detail-section">
                <h3>Compte rendu officiel</h3>
                <p>${renderDocument(compteRendu.document)}</p>
            </section>

            <section class="decision-detail-section">
                <h3>Décisions liées</h3>
                ${renderDecisionsLiees(compteRendu.decisions)}
            </section>

            <div class="decision-form-message" data-compte-rendu-detail-message role="alert"></div>
        </article>

        ${capacites.gerer ? renderDiffusionPanel() : ""}

        ${renderHistorique(compteRendu.historique)}
    `;
}

function renderDecisionsLiees(decisions) {
    const liste = Array.isArray(decisions) ? decisions : [];

    if (liste.length === 0) {
        return `<p class="decision-hint">Aucune décision liée à ce compte rendu.</p>`;
    }

    return `
        <ul class="decision-linked-list">
            ${liste.map((decision) => `
                <li class="decision-linked-item">
                    <a href="/decision/decisions/${encodeURIComponent(decision.id)}" data-link>
                        <i class="bi bi-journal-check"></i>
                        <span>${escapeHtml(decision.nom || "Sans titre")}</span>
                    </a>
                    <span class="decision-linked-meta">
                        ${escapeHtml(formatDate(decision.date))}
                        ${decision.type?.libelle ? ` — ${escapeHtml(decision.type.libelle)}` : ""}
                    </span>
                </li>
            `).join("")}
        </ul>
    `;
}

function renderDocument(document) {
    if (!document) {
        return `<span class="decision-hint">Aucun document renseigné.</span>`;
    }

    if (/^https?:\/\//i.test(document)) {
        return `
            <a href="${escapeHtml(document)}" target="_blank" rel="noopener noreferrer">
                ${escapeHtml(document)}
            </a>
        `;
    }

    return `<span>${escapeHtml(document)}</span>`;
}

function renderHistorique(historique) {
    const entrees = Array.isArray(historique) ? historique : [];

    if (entrees.length === 0) {
        return `
            <section class="decision-card decision-history">
                <h3 class="decision-card-title">
                    <i class="bi bi-clock-history"></i>
                    Historique des modifications
                </h3>
                <p class="decision-hint">Aucune modification enregistrée.</p>
            </section>
        `;
    }

    return `
        <section class="decision-card decision-history">
            <h3 class="decision-card-title">
                <i class="bi bi-clock-history"></i>
                Historique des modifications
            </h3>
            <ol class="decision-history-list">
                ${entrees.map((entree) => {
                    const auteur = [entree.auteur?.prenom, entree.auteur?.nom].filter(Boolean).join(" ") || "Auteur inconnu";
                    const libelle = LIBELLES_EVENEMENTS[entree.type] || entree.type || "Modification";

                    return `
                        <li class="decision-history-item">
                            <div class="decision-history-header">
                                <span class="decision-result-badge">${escapeHtml(libelle)}</span>
                                <time datetime="${escapeHtml(entree.date || "")}">
                                    ${escapeHtml(formatDateHeure(entree.date))}
                                </time>
                            </div>
                            <p class="decision-history-text">
                                ${escapeHtml(entree.description || libelle)}
                            </p>
                            <p class="decision-history-author">
                                <i class="bi bi-person"></i>
                                ${escapeHtml(auteur)}
                            </p>
                        </li>
                    `;
                }).join("")}
            </ol>
        </section>
    `;
}

function brancherActionsDetail(root, compteRendu) {
    const boutons = [...root.querySelectorAll("[data-compte-rendu-action]")];
    const message = root.querySelector("[data-compte-rendu-detail-message]");

    const definirActifs = (actif) => {
        for (const bouton of boutons) {
            bouton.disabled = !actif;
        }
    };

    const afficherMessage = (texte) => {
        if (!message) return;
        message.textContent = texte || "";
        message.dataset.type = texte ? "error" : "";
    };

    for (const bouton of boutons) {
        bouton.addEventListener("click", async () => {
            const action = bouton.dataset.compteRenduAction;

            if (action === "delete" && !window.confirm("Supprimer définitivement ce compte rendu ?")) {
                return;
            }

            if (action === "archive" && !compteRendu.archive && !window.confirm("Archiver ce compte rendu ?")) {
                return;
            }

            definirActifs(false);
            afficherMessage("");

            try {
                if (action === "public") {
                    await apiHelper.decision.modifierCompteRendu(compteRendu.id, {public: !compteRendu.public});
                } else if (action === "archive") {
                    await apiHelper.decision.modifierCompteRendu(compteRendu.id, {archive: !compteRendu.archive});
                } else if (action === "delete") {
                    await apiHelper.decision.supprimerCompteRendu(compteRendu.id);
                    await naviguerVers("/decision/comptes-rendus");
                    return;
                }

                await initCompteRendu(root);
            } catch (erreur) {
                afficherMessage(erreur?.message || "Erreur lors de l'action.");
                definirActifs(true);
            }
        });
    }
}

function extraireIdCompteRendu() {
    const segments = window.location.pathname.split("/").filter(Boolean);
    return decodeURIComponent(segments[segments.length - 1] || "");
}
