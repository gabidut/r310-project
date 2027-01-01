import {
    capacitesDepuisMeta,
    escapeHtml,
    libelleRole,
    nomUtilisateur,
} from "../utils/helpers.js";

export const NAVIGATION_ITEMS = [
    {key: "home", label: "Accueil", href: "/decision", icon: "bi-house-door"},
    {key: "recherche", label: "Recherche", href: "/decision/recherche", icon: "bi-search"},
    {key: "decisions", label: "Décisions", href: "/decision/decisions", icon: "bi-journal-check"},
    {key: "comptes-rendus", label: "Comptes rendus", href: "/decision/comptes-rendus", icon: "bi-journal-text"},
    {key: "agenda", label: "Agenda", href: "/decision/agenda", icon: "bi-calendar-event"},
];

export function renderShell(root, options) {
    const {
        active = "home",
        title,
        subtitle = "",
        icon = "bi-journal-bookmark",
        content = "",
    } = options;

    const navigation = NAVIGATION_ITEMS.map((item) => {
        const actif = item.key === active;
        return `
            <a href="${item.href}" data-link
               class="decision-nav-link${actif ? " is-active" : ""}"
               ${actif ? 'aria-current="page"' : ""}>
                <i class="bi ${item.icon}"></i>
                <span>${escapeHtml(item.label)}</span>
            </a>
        `;
    }).join("");

    root.innerHTML = `
        <section class="decision-module">
            <header class="decision-hero">
                <div class="decision-hero-main">
                    <span class="decision-hero-icon"><i class="bi ${escapeHtml(icon)}"></i></span>
                    <div>
                        <p class="decision-hero-eyebrow">Vie du département</p>
                        <h1 class="decision-hero-title">${escapeHtml(title)}</h1>
                        ${subtitle ? `<p class="decision-hero-subtitle">${escapeHtml(subtitle)}</p>` : ""}
                    </div>
                </div>
                <div class="decision-hero-actions">
                    <a href="/" data-link class="btn btn-ghost btn-sm">
                        <i class="bi bi-arrow-left"></i>
                        <span>Portail</span>
                    </a>
                </div>
            </header>

            <nav class="decision-nav" aria-label="Navigation du module Décisions">
                ${navigation}
            </nav>

            <div class="decision-content" data-decision-content>
                ${content}
            </div>
        </section>
    `;
}

export function updateContent(root, html) {
    const container = root.querySelector("[data-decision-content]");
    if (container) {
        container.innerHTML = html;
    }
}

export function renderLoading(message = "Chargement des données du module...") {
    return `
        <div class="decision-loading" role="status" aria-live="polite">
            <span class="decision-spinner" aria-hidden="true"></span>
            <span>${escapeHtml(message)}</span>
        </div>
    `;
}

export function renderError(message, withRetry = true) {
    return `
        <div class="decision-alert decision-alert-error" role="alert">
            <i class="bi bi-exclamation-triangle"></i>
            <div class="decision-alert-body">
                <strong>Impossible de charger le module</strong>
                <p>${escapeHtml(message || "Une erreur est survenue.")}</p>
                ${withRetry ? `
                    <button type="button" class="btn btn-secondary btn-sm" data-decision-retry>
                        <i class="bi bi-arrow-clockwise"></i>
                        <span>Réessayer</span>
                    </button>
                ` : ""}
            </div>
        </div>
    `;
}

export function renderCapabilityBanner(meta) {
    const capacites = capacitesDepuisMeta(meta);
    let classe = "is-public";
    let icone = "bi-globe2";
    let message = "Vous consultez uniquement les éléments publics du module.";

    if (capacites.gerer) {
        classe = "is-gestion";
        icone = "bi-shield-check";
        message = "Vous pouvez créer, modifier, archiver et supprimer les décisions et comptes rendus.";
    } else if (capacites.lireInterne) {
        classe = "is-interne";
        icone = "bi-eye";
        message = "Vous pouvez consulter les éléments internes non archivés du département.";
    }

    return `
        <div class="decision-capability-banner ${classe}">
            <span class="decision-capability-badge">
                <i class="bi ${icone}"></i>
                ${escapeHtml(libelleRole(meta))}
            </span>
            <div class="decision-capability-text">
                <strong>${escapeHtml(nomUtilisateur(meta))}</strong>
                <span>${escapeHtml(message)}</span>
            </div>
        </div>
    `;
}
