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

export async function initPlaceholder(root, config) {
    renderShell(root, {
        active: config.active,
        title: config.title,
        subtitle: config.subtitle,
        icon: config.icon,
        content: renderLoading("Chargement des données du module..."),
    });

    try {
        const meta = await apiHelper.decision.meta();
        updateContent(root, renderPlaceholder(meta, config));
    } catch (erreur) {
        updateContent(root, renderError(erreur?.message || "Erreur lors du chargement des données."));
        const bouton = root.querySelector("[data-decision-retry]");
        if (bouton) {
            bouton.addEventListener("click", () => {
                updateContent(root, renderLoading("Nouvelle tentative de chargement..."));
                initPlaceholder(root, config);
            });
        }
    }
}

function renderPlaceholder(meta, config) {
    const capacites = capacitesDepuisMeta(meta);
    const actionHtml = config.action
        ? (capacites.gerer
            ? `<a href="${escapeHtml(config.action.href)}" data-link class="btn btn-primary">
                    <i class="bi ${escapeHtml(config.action.icon || "bi-plus-lg")}"></i>
                    <span>${escapeHtml(config.action.label)}</span>
                </a>`
            : `<p class="decision-hint">
                    <i class="bi bi-lock"></i>
                    ${escapeHtml(config.actionRestreinte || "Cette action est réservée aux gestionnaires du département.")}
                </p>`)
        : "";

    return `
        ${renderCapabilityBanner(meta)}
        <article class="decision-placeholder">
            <span class="decision-placeholder-icon">
                <i class="bi ${escapeHtml(config.icon || "bi-clock")}"></i>
            </span>
            <h2 class="decision-placeholder-title">${escapeHtml(config.title)}</h2>
            <p class="decision-placeholder-text">${escapeHtml(config.description)}</p>
            <p class="decision-next-step">
                <i class="bi bi-signpost-split"></i>
                ${escapeHtml(config.nextStep)}
            </p>
            ${actionHtml}
        </article>
    `;
}
