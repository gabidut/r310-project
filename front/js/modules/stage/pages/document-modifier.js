import {
    apiHelper, loadStyles, chargerProfil, entete, esc, formatDate, formatTaille, messageErreur,
    afficherAccesRefuse, TYPES_DOCUMENT, GESTIONNAIRES, verifierFichier, lireBase64, telechargerDocument,
} from "../common.js";

loadStyles();
const racine = document.getElementById("stage-root");
const id = new URLSearchParams(location.search).get("id");
let doc = null;
let etudiants = [];
let nouveau = null;

const nomEtudiant = (e) => [e?.prenom, e?.nom].filter(Boolean).join(" ");

function msg(texte, ok) {
    const zone = document.getElementById("doc-msg");
    if (zone) zone.innerHTML = texte ? `<p class="stage-msg ${ok ? "stage-msg-ok" : "stage-msg-err"}">${esc(texte)}</p>` : "";
}

function afficher() {
    racine.innerHTML = `
        ${entete({ fil: ["Stages", "Administration · Secrétariat"], role: "Administration · Secrétariat",
            titre: "Modifier un document", sousTitre: "Mettez à jour les informations du document sélectionné." })}
        <section class="stage-card stage-doc">
            <div><p class="stage-doc-nom">${esc(doc.nomFichier || doc.titre)}</p>
                <p class="stage-doc-meta">${esc(TYPES_DOCUMENT[doc.type] ?? doc.type)} · ${esc(doc.etudiant ? nomEtudiant(doc.etudiant) : "Général")}</p>
                <p class="stage-doc-meta">${esc(formatDate(doc.dateMaj))}${doc.aFichier ? " · " + formatTaille(doc.taille) : ""}</p></div>
            ${doc.aFichier ? `<button type="button" id="doc-dl" class="btn btn-secondary btn-sm">Télécharger</button>` : ""}
        </section>
        <form id="doc-form" novalidate>
            <section class="stage-card"><h2>Informations du document</h2><div class="stage-grid">
                <div class="stage-field"><label for="m-titre">Titre du document</label>
                    <input id="m-titre" name="titre" maxlength="150" value="${esc(doc.titre)}"></div>
                <div class="stage-field"><label for="m-type">Type de document</label>
                    <select id="m-type" name="type">${Object.entries(TYPES_DOCUMENT).map(([k, v]) =>
                        `<option value="${k}" ${k === doc.type ? "selected" : ""}>${esc(v)}</option>`).join("")}</select></div>
                <div class="stage-field"><label for="m-etudiant">Dossier étudiant</label>
                    <select id="m-etudiant" name="etudiantId"><option value="">Document général</option>
                        ${etudiants.map((e) => `<option value="${esc(e.id)}" ${e.id === doc.etudiant?.id ? "selected" : ""}>${esc(e.nom)}</option>`).join("")}</select></div>
            </div></section>
            <section class="stage-card"><h2>Fichier</h2>
                <p class="stage-hint">Optionnel : remplace le fichier actuel · PDF, DOCX, DOC, ODT, PNG, JPG · 4 Mo maximum</p>
                <input type="file" id="m-fichier" accept=".pdf,.docx,.doc,.odt,.png,.jpg,.jpeg" hidden>
                <button type="button" id="m-choisir" class="btn btn-secondary btn-md">Remplacer le fichier</button>
                <span id="m-nom"></span>
            </section>
            <div id="doc-msg" role="status"></div>
            <div class="stage-actions">
                <button type="submit" class="btn btn-primary btn-md">Enregistrer</button>
                <a href="/stage-documents" data-link class="btn btn-secondary btn-md">Annuler</a>
                <button type="button" id="doc-suppr" class="btn btn-danger btn-md">Supprimer</button>
            </div>
        </form>`;
    brancher();
}

function brancher() {
    document.getElementById("doc-dl")?.addEventListener("click", () => telechargerDocument(doc.id).catch((e) => msg(messageErreur(e), false)));
    const input = document.getElementById("m-fichier");
    document.getElementById("m-choisir").addEventListener("click", () => input.click());
    input.addEventListener("change", () => {
        const f = input.files[0];
        const e = f && verifierFichier(f);
        if (e) { nouveau = null; input.value = ""; document.getElementById("m-nom").textContent = ""; return msg(e, false); }
        nouveau = f ?? null;
        document.getElementById("m-nom").textContent = f ? ` ${f.name}` : "";
        msg("", true);
    });
    document.getElementById("doc-form").addEventListener("submit", enregistrer);
    document.getElementById("doc-suppr").addEventListener("click", supprimer);
}

async function enregistrer(ev) {
    ev.preventDefault();
    const f = new FormData(ev.target);
    const corps = { titre: f.get("titre"), type: f.get("type"), etudiantId: f.get("etudiantId") || null };
    try {
        if (nouveau) {
            corps.nomFichier = nouveau.name;
            corps.contenuBase64 = await lireBase64(nouveau);
        }
        doc = await apiHelper.put(`stage/documents/${encodeURIComponent(doc.id)}`, corps);
        nouveau = null;
        afficher();
        msg("Le document a bien été enregistré.", true);
    } catch (e) {
        msg(messageErreur(e), false);
    }
}

async function supprimer() {
    if (!confirm("Supprimer définitivement ce document ?")) return;
    try {
        await apiHelper.delete(`stage/documents/${encodeURIComponent(doc.id)}`);
        window.router.navigateTo("/stage-documents");
    } catch (e) {
        msg(messageErreur(e), false);
    }
}

try {
    const profil = await chargerProfil();
    const roles = profil?.profils ?? [];
    if (!profil) afficherAccesRefuse(racine, "Connectez-vous pour accéder aux documents de stage.");
    else if (!GESTIONNAIRES.some((p) => roles.includes(p)) || !id) afficherAccesRefuse(racine);
    else {
        const [d, stages] = await Promise.all([apiHelper.get(`stage/documents/${encodeURIComponent(id)}`), apiHelper.get("stage/stages")]);
        doc = d;
        etudiants = stages.map((s) => ({ id: s.etudiant.id, nom: nomEtudiant(s.etudiant) }));
        afficher();
    }
} catch (e) {
    afficherAccesRefuse(racine, e?.status === 404 ? "Document introuvable." : messageErreur(e));
}
