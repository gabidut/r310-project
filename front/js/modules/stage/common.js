// Outils partagés par les pages du module Stage.
import apiHelper from "../../api/index.js";

export const BASE = new URL("./", import.meta.url).href;
export { apiHelper };

/** Charge la feuille de style du module (une seule fois). */
export function loadStyles() {
    if (document.getElementById("stage-css")) return;
    const link = document.createElement("link");
    link.id = "stage-css";
    link.rel = "stylesheet";
    link.href = new URL("stage.css", BASE).href;
    document.head.appendChild(link);
}

/** Échappe une valeur avant de l'insérer dans du HTML. */
export function esc(valeur) {
    return String(valeur ?? "").replace(/[&<>"']/g, (c) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
    }[c]));
}

const MOIS = ["janvier", "février", "mars", "avril", "mai", "juin", "juillet",
    "août", "septembre", "octobre", "novembre", "décembre"];

/** "2027-04-12" -> "12 avril 2027" */
export function formatDate(iso) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso ?? "");
    return m ? `${Number(m[3])} ${MOIS[Number(m[2]) - 1]} ${m[1]}` : "";
}

/** Profil du module (rôles) de l'utilisateur connecté, ou null s'il n'est pas connecté. */
export async function chargerProfil() {
    try {
        return await apiHelper.get("stage");
    } catch (e) {
        if (e?.status === 401) return null;
        throw e;
    }
}

/** Message d'erreur lisible pour l'utilisateur. */
export function messageErreur(e) {
    if (e?.status === 401) return "Vous devez être connecté pour accéder à cette page.";
    if (e?.status === 403) return "Vous n'avez pas accès à cette catégorie.";
    return e?.message || "Une erreur est survenue.";
}

/** Écran « Vous n'avez pas accès à cette catégorie » (maquette). */
export function afficherAccesRefuse(conteneur, message = "Vous n'avez pas accès à cette catégorie.") {
    conteneur.innerHTML = `
        <div class="stage-denied">
            <p class="stage-denied-text">${esc(message)}</p>
            <a href="/stage" data-link class="btn btn-primary btn-md">Retour</a>
        </div>`;
}

/** Fil d'Ariane + titre + sous-titre. */
export function entete({ fil, role, titre, sousTitre }) {
    return `
        <nav class="stage-crumbs">${fil.map(esc).join(" / ")}</nav>
        ${role ? `<p class="stage-role">${esc(role)}</p>` : ""}
        <h1 class="stage-title">${esc(titre)}</h1>
        ${sousTitre ? `<p class="stage-subtitle">${esc(sousTitre)}</p>` : ""}`;
}

/** Télécharge un texte (export CSV, par exemple) côté navigateur. */
export function telecharger(nom, contenu, type = "text/csv;charset=utf-8") {
    // Le BOM aide Excel à lire les accents d'un CSV ; il gênerait un fichier .ics.
    const blob = new Blob(type.startsWith("text/csv") ? ["\ufeff", contenu] : [contenu], { type });
    const url = URL.createObjectURL(blob);
    const a = Object.assign(document.createElement("a"), { href: url, download: nom });
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
}

/** Protège un champ CSV (guillemets, séparateur, formules de tableur). */
export function champCsv(valeur) {
    let s = String(valeur ?? "");
    if (/^[=+\-@\t\r]/.test(s)) s = "'" + s;
    return `"${s.replace(/"/g, '""')}"`;
}

// ---- Documents ----
export const TYPES_DOCUMENT = {
    convention: "Convention",
    protocole: "Protocole",
    fiche_evaluation: "Évaluation",
    info: "Information",
    autre: "Autre",
};
export const EXTENSIONS_DOCUMENT = ["pdf", "png", "jpg", "jpeg", "docx", "odt", "doc"];
export const TAILLE_MAX_DOCUMENT = 4 * 1024 * 1024;
export const GESTIONNAIRES = ["administrateur", "secretaire", "responsable_stage"];

export const extension = (nom) => (String(nom).split(".").pop() || "").toLowerCase();

/** "820 Ko", "1,2 Mo" */
export function formatTaille(octets) {
    if (octets == null) return "";
    if (octets < 1024 * 1024) return `${Math.max(1, Math.round(octets / 1024))} Ko`;
    return `${(octets / 1024 / 1024).toFixed(1).replace(".", ",")} Mo`;
}

/** Vérifie un fichier choisi ; renvoie un message d'erreur ou null. */
export function verifierFichier(fichier) {
    if (!EXTENSIONS_DOCUMENT.includes(extension(fichier.name)))
        return `${fichier.name} : format non autorisé (${EXTENSIONS_DOCUMENT.join(", ")}).`;
    if (fichier.size > TAILLE_MAX_DOCUMENT)
        return `${fichier.name} : le fichier dépasse 4 Mo.`;
    return null;
}

/** Lit un fichier et renvoie son contenu en base64. */
export function lireBase64(fichier) {
    return new Promise((resolve, reject) => {
        const lecteur = new FileReader();
        lecteur.onload = () => resolve(String(lecteur.result).split(",")[1] ?? "");
        lecteur.onerror = () => reject(new Error(`Lecture impossible : ${fichier.name}`));
        lecteur.readAsDataURL(fichier);
    });
}

/** Télécharge un document déjà enregistré. */
export async function telechargerDocument(id) {
    const f = await apiHelper.get(`stage/documents/${encodeURIComponent(id)}/fichier`);
    const octets = Uint8Array.from(atob(f.contenuBase64), (c) => c.charCodeAt(0));
    const url = URL.createObjectURL(new Blob([octets], { type: f.mime }));
    const a = Object.assign(document.createElement("a"), { href: url, download: f.nomFichier });
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
}

// ---- Dates, noms et contexte utilisateur (calendrier, soutenances, infos…) ----
export const nomComplet = (p) => [p?.prenom, p?.nom].filter(Boolean).join(" ");

const JOURS = ["dimanche", "lundi", "mardi", "mercredi", "jeudi", "vendredi", "samedi"];

/** "2027-07-08" -> Date locale (sans décalage de fuseau). */
export function dateLocale(iso) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso ?? "");
    return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null;
}

/** "2027-07-08" -> "jeudi 8 juillet 2027" */
export function formatDateLongue(iso) {
    const d = dateLocale(iso);
    return d ? `${JOURS[d.getDay()]} ${formatDate(iso)}` : "";
}

/** "2027-07-08T09:05:00" -> "9 h 05" */
export function formatHeure(isoHeure) {
    const m = /T(\d{2}):(\d{2})/.exec(isoHeure ?? "");
    return m ? `${Number(m[1])} h ${m[2]}` : "";
}

/** Convertit une Date locale en "AAAA-MM-JJ". */
export function versIso(date) {
    const p = (n) => String(n).padStart(2, "0");
    return `${date.getFullYear()}-${p(date.getMonth() + 1)}-${p(date.getDate())}`;
}

/** Stages de l'utilisateur et contact du secrétariat (GET /stage/mon-stage). */
export function chargerMonStage() {
    return apiHelper.get("stage/mon-stage");
}

/** Rôle affiché dans l'en-tête des pages. */
export function libelleRole(profils) {
    const noms = { administrateur: "Administrateur", secretaire: "Secrétaire", responsable_stage: "Responsable de stage",
        enseignant: "Enseignant", etudiant: "Étudiant", representant_entreprise: "Entreprise · Responsable de stage" };
    const ordre = ["administrateur", "secretaire", "responsable_stage", "enseignant", "etudiant", "representant_entreprise"];
    return noms[ordre.find((p) => profils.includes(p))] ?? "";
}

/** Bloc vert « stage en cours » (maquette : calendrier, infos). */
export function carteStage(s) {
    return `
        <section class="stage-card stage-card-primary">
            <h2>${esc(nomComplet(s.etudiant))} · ${esc(s.entreprise.nom)}</h2>
            <p>Du ${esc(formatDate(s.dateDebut))} au ${esc(formatDate(s.dateFin))}</p>
            <p>Tuteur entreprise : ${esc(nomComplet(s.tuteurEntreprise))}<br>Tuteur universitaire : ${esc(nomComplet(s.tuteurUniversitaire))}</p>
        </section>`;
}
