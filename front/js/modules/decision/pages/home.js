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
} from "../utils/helpers.js";

const HOME_TITLE = "Décisions & vie du département";
const HOME_SUBTITLE = "Consultez les décisions, comptes rendus et informations officielles du département.";

export async function initHome(root) {
    renderShell(root, {
        active: "home",
        title: HOME_TITLE,
        subtitle: HOME_SUBTITLE,
        content: renderLoading("Chargement de la vie du département..."),
    });

    await chargerAccueil(root);
}

async function chargerAccueil(root) {
    try {
        const meta = await apiHelper.decision.meta();
        updateContent(root, renderAccueil(meta));
    } catch (erreur) {
        updateContent(root, renderError(erreur?.message || "Erreur lors du chargement des données."));
        const bouton = root.querySelector("[data-decision-retry]");
        if (bouton) {
            bouton.addEventListener("click", () => {
                updateContent(root, renderLoading("Nouvelle tentative de chargement..."));
                chargerAccueil(root);
            });
        }
    }
}

function renderAccueil(meta) {
    const capacites = capacitesDepuisMeta(meta);
    const typesDecision = Array.isArray(meta?.typesDecision) ? meta.typesDecision : [];
    const typesCompteRendu = Array.isArray(meta?.typesCompteRendu) ? meta.typesCompteRendu : [];
    const motsCles = Array.isArray(meta?.motsCles) ? meta.motsCles : [];

    const typesDecisionHtml = renderListeTypes(typesDecision, "Aucun type de décision disponible.");
    const typesCompteRenduHtml = renderListeTypes(typesCompteRendu, "Aucun type de compte rendu disponible.");
    const motsClesHtml = motsCles.length > 0
        ? `<div class="decision-chip-list">${motsCles.map((mot) => `
                <span class="decision-chip">
                    <i class="bi bi-tag"></i>
                    ${escapeHtml(mot.motCle || mot.libelle || mot.id)}
                </span>
            `).join("")}</div>`
        : `<p class="decision-hint">Aucun mot-clé disponible.</p>`;

    return `
        ${renderCapabilityBanner(meta)}

        <div class="decision-grid">
            <section class="decision-card">
                <h2 class="decision-card-title">
                    <i class="bi bi-diagram-3"></i>
                    Types de décisions
                </h2>
                ${typesDecisionHtml}
            </section>
            <section class="decision-card">
                <h2 class="decision-card-title">
                    <i class="bi bi-diagram-3"></i>
                    Types de comptes rendus
                </h2>
                ${typesCompteRenduHtml}
            </section>
            <section class="decision-card">
                <h2 class="decision-card-title">
                    <i class="bi bi-tags"></i>
                    Mots-clés
                </h2>
                ${motsClesHtml}
            </section>
        </div>

        ${capacites.gerer ? `
            <section class="decision-card decision-audit-cta">
                <div>
                    <h2 class="decision-card-title">
                        <i class="bi bi-shield-check"></i>
                        Journal d'audit
                    </h2>
                    <p class="decision-hint">Consultez l'historique global des décisions et des comptes rendus.</p>
                </div>
                <a href="/decision/audit" data-link class="btn btn-secondary">
                    <i class="bi bi-clock-history"></i>
                    <span>Ouvrir le journal</span>
                </a>
            </section>
        ` : ""}
    `;
}

function renderListeTypes(types, messageVide) {
    if (!Array.isArray(types) || types.length === 0) {
        return `<p class="decision-hint">${escapeHtml(messageVide)}</p>`;
    }

    return `
        <div class="decision-chip-list">
            ${types.map((type) => `
                <span class="decision-chip">
                    <i class="bi bi-bookmark"></i>
                    ${escapeHtml(type.libelle || type.id)}
                </span>
            `).join("")}
        </div>
    `;
}
