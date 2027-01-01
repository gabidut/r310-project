export function escapeHtml(value) {
    return String(value ?? "").replace(/[&<>"']/g, (caractere) => {
        const correspondances = {
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#39;",
        };
        return correspondances[caractere];
    });
}

export function extraireCollection(reponse) {
    if (Array.isArray(reponse)) return reponse;
    if (!reponse || typeof reponse !== "object") return [];

    return Object.keys(reponse)
        .filter((cle) => /^\d+$/.test(cle))
        .sort((a, b) => Number(a) - Number(b))
        .map((cle) => reponse[cle]);
}

export function naviguerVers(url) {
    if (typeof window !== "undefined" && window.router?.navigateTo) {
        return window.router.navigateTo(url);
    }

    if (typeof window !== "undefined") {
        window.location.href = url;
    }

    return Promise.resolve();
}

export function formatDate(value) {
    if (!value) return "—";
    const texte = String(value);
    const correspondance = texte.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!correspondance) return texte;
    return `${correspondance[3]}/${correspondance[2]}/${correspondance[1]}`;
}

export function formatDateHeure(value) {
    if (!value) return "—";
    const texte = String(value).replace(" ", "T");
    const correspondance = texte.match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/);
    if (!correspondance) return formatDate(value);
    return `${correspondance[3]}/${correspondance[2]}/${correspondance[1]} à ${correspondance[4]}h${correspondance[5]}`;
}

export function capacitesDepuisMeta(meta) {
    const capacites = meta?.utilisateur?.capacites || {};
    return {
        gerer: Boolean(capacites.gerer),
        lireInterne: Boolean(capacites.lireInterne),
        lirePublic: capacites.lirePublic !== false,
        lireArchives: Boolean(capacites.lireArchives),
    };
}

export function estGestionnaire(meta) {
    return capacitesDepuisMeta(meta).gerer;
}

export function nomUtilisateur(meta) {
    const utilisateur = meta?.utilisateur || {};
    const nom = [utilisateur.prenom, utilisateur.nom].filter(Boolean).join(" ").trim();
    return nom || "Visiteur";
}

export function libelleRole(meta) {
    const capacites = capacitesDepuisMeta(meta);
    if (capacites.gerer) return "Gestionnaire";
    if (capacites.lireInterne) return "Lecture interne";
    return "Lecture publique";
}
