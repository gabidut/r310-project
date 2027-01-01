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
    brancherDiffusionPanel,
    renderDiffusionPanel,
} from "../components/diffusion-panel.js";
import {
    capacitesDepuisMeta,
    escapeHtml,
    extraireCollection,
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

export async function initDecision(root) {
    const id = extraireIdDecision();
    const edition = new URLSearchParams(window.location.search).get("edition") === "1";

    renderShell(root, {
        active: "decisions",
        title: "Décision",
        subtitle: "Consultez les informations détaillées d'une décision.",
        icon: "bi-file-earmark-text",
        content: renderLoading("Chargement de la décision..."),
    });

    try {
        const [meta, decision] = await Promise.all([
            apiHelper.decision.meta(),
            apiHelper.decision.obtenirDecision(id),
        ]);
        const capacites = capacitesDepuisMeta(meta);

        if (edition && capacites.gerer) {
            const comptesRendus = await chargerComptesRendus();
            updateContent(root, `
                ${renderCapabilityBanner(meta)}
                <div class="decision-page-heading">
                    <div>
                        <h2 class="decision-section-title">
                            <i class="bi bi-pencil"></i>
                            Modifier la décision
                        </h2>
                        <p class="decision-hint">Mettez à jour les informations de la décision.</p>
                    </div>
                    <a href="/decision/decisions/${encodeURIComponent(id)}" data-link class="btn btn-secondary btn-sm">
                        <i class="bi bi-arrow-left"></i>
                        <span>Retour au détail</span>
                    </a>
                </div>
                ${renderDecisionForm({mode: "edition", meta, comptesRendus, decision})}
            `);

            brancherFormulaireDecision(root, {
                onSuccess: () => naviguerVers(`/decision/decisions/${encodeURIComponent(id)}`),
            });
            return;
        }

        updateContent(root, renderDetail(meta, decision, edition && !capacites.gerer));
        brancherActionsDetail(root, decision);
        brancherDiffusionPanel(root, { entite: "decision", id: decision.id, nom: decision.nom });
    } catch (erreur) {
        updateContent(root, renderError(erreur?.message || "Erreur lors du chargement de la décision."));
        const bouton = root.querySelector("[data-decision-retry]");
        if (bouton) {
            bouton.addEventListener("click", () => initDecision(root));
        }
    }
}

function renderDetail(meta, decision, editionRefusee) {
    const capacites = capacitesDepuisMeta(meta);
    const auteur = [decision.auteur?.prenom, decision.auteur?.nom].filter(Boolean).join(" ") || "Auteur inconnu";
    const type = decision.type?.libelle || decision.type?.id || "Sans type";
    const motsCles = Array.isArray(decision.motsCles) ? decision.motsCles : [];

    const actions = capacites.gerer ? `
        <div class="decision-detail-actions">
            <a href="/decision/decisions/${encodeURIComponent(decision.id)}?edition=1"
               data-link
               class="btn btn-primary btn-sm">
                <i class="bi bi-pencil"></i>
                <span>Modifier</span>
            </a>
            <button type="button" class="btn btn-secondary btn-sm" data-decision-action="public">
                <i class="bi ${decision.public ? "bi-eye-slash" : "bi-globe2"}"></i>
                <span>${decision.public ? "Dépublier" : "Publier"}</span>
            </button>
            <button type="button" class="btn btn-secondary btn-sm" data-decision-action="archive">
                <i class="bi ${decision.archive ? "bi-arrow-up-square" : "bi-archive"}"></i>
                <span>${decision.archive ? "Désarchiver" : "Archiver"}</span>
            </button>
            <button type="button" class="btn btn-secondary btn-sm" data-diffusion-toggle>
                <i class="bi bi-envelope-paper"></i>
                <span>Diffuser</span>
            </button>
            <button type="button" class="btn btn-danger btn-sm" data-decision-action="delete">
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
                    <h2 class="decision-detail-title">${escapeHtml(decision.nom || "Sans titre")}</h2>
                </div>
                ${actions}
            </header>

            <div class="decision-detail-meta">
                <span><i class="bi bi-calendar3"></i> ${escapeHtml(formatDateHeure(decision.date))}</span>
                <span><i class="bi bi-person"></i> ${escapeHtml(auteur)}</span>
                ${decision.compteRendu ? `
                    <span>
                        <i class="bi bi-journal-text"></i>
                        <a href="/decision/comptes-rendus/${encodeURIComponent(decision.compteRendu.id)}" data-link>
                            ${escapeHtml(decision.compteRendu.nom || decision.compteRendu.id)}
                        </a>
                    </span>
                ` : ""}
            </div>

            <section class="decision-detail-section">
                <h3>Description</h3>
                <p>${decision.description ? escapeHtml(decision.description) : "Aucune description renseignée."}</p>
            </section>

            <section class="decision-detail-section">
                <h3>Document</h3>
                <p>${renderDocument(decision.document)}</p>
            </section>

            <section class="decision-detail-section">
                <h3>Mots-clés</h3>
                ${motsCles.length > 0 ? `
                    <div class="decision-chip-list">
                        ${motsCles.map((mot) => `
                            <span class="decision-chip">
                                <i class="bi bi-tag"></i>
                                ${escapeHtml(mot.motCle || mot.id)}
                            </span>
                        `).join("")}
                    </div>
                ` : `<p class="decision-hint">Aucun mot-clé.</p>`}
            </section>

            <div class="decision-form-message" data-decision-detail-message role="alert"></div>
        </article>

        ${capacites.gerer ? renderDiffusionPanel() : ""}

        ${renderHistorique(decision.historique)}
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

function brancherActionsDetail(root, decision) {
    const boutons = [...root.querySelectorAll("[data-decision-action]")];
    const message = root.querySelector("[data-decision-detail-message]");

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
            const action = bouton.dataset.decisionAction;

            if (action === "delete" && !window.confirm("Supprimer définitivement cette décision ?")) {
                return;
            }

            if (action === "archive" && !decision.archive && !window.confirm("Archiver cette décision ?")) {
                return;
            }

            definirActifs(false);
            afficherMessage("");

            try {
                if (action === "public") {
                    await apiHelper.decision.modifierDecision(decision.id, {public: !decision.public});
                } else if (action === "archive") {
                    await apiHelper.decision.modifierDecision(decision.id, {archive: !decision.archive});
                } else if (action === "delete") {
                    await apiHelper.decision.supprimerDecision(decision.id);
                    await naviguerVers("/decision/decisions");
                    return;
                }

                await initDecision(root);
            } catch (erreur) {
                afficherMessage(erreur?.message || "Erreur lors de l'action.");
                definirActifs(true);
            }
        });
    }
}

function extraireIdDecision() {
    const segments = window.location.pathname.split("/").filter(Boolean);
    return decodeURIComponent(segments[segments.length - 1] || "");
}

async function chargerComptesRendus() {
    const reponse = await apiHelper.decision.listerComptesRendus({});
    return extraireCollection(reponse);
}
