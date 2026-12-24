import {
    apiHelper, loadStyles, chargerProfil, entete, esc, formatDate, formatTaille, messageErreur,
    afficherAccesRefuse, telecharger, champCsv, TYPES_DOCUMENT, GESTIONNAIRES,
    verifierFichier, lireBase64,
} from "../common.js";

loadStyles();
const racine = document.getElementById("stage-root");

let documents = [];
let etudiants = []; // issus du registre : [{id, nom}]
let choisis = []; // fichiers sélectionnés pour l'envoi
let peutEcrire = false;

const nomEtudiant = (e) => [e?.prenom, e?.nom].filter(Boolean).join(" ");

function afficher(message = "") {
    racine.innerHTML = `
        ${entete({ fil: ["Stages", "Administration · Secrétariat"], role: "Administration · Secrétariat",
            titre: "Documents de stage", sousTitre: "Centralisez et enregistrez les documents de chaque dossier." })}
        <div class="stage-actions">
            <button type="button" id="doc-export" class="btn btn-secondary btn-md" ${documents.length ? "" : "disabled"}>Exporter la liste</button>
        </div>
        ${peutEcrire ? formulaireDepot() : ""}
        <div id="doc-msg" role="status">${message}</div>
        <h2 class="stage-section-title">Documents enregistrés · ${documents.length}</h2>
        ${documents.map(ligne).join("") || "<p>Aucun document enregistré.</p>"}
        <p class="stage-footer">ST-185 · Gestion des stages</p>`;
    brancher();
}

function formulaireDepot() {
    return `
    <section class="stage-card stage-drop" id="doc-drop">
        <h2>Enregistrer un document</h2>
        <p>Glissez vos fichiers ici ou sélectionnez-les depuis votre ordinateur.</p>
        <p class="stage-hint">PDF, DOCX, DOC, ODT, PNG, JPG · 4 Mo maximum par fichier</p>
        <input type="file" id="doc-input" multiple accept=".pdf,.docx,.doc,.odt,.png,.jpg,.jpeg" hidden>
        <button type="button" id="doc-choisir" class="btn btn-primary btn-md">Choisir des fichiers</button>
        <ul class="stage-files" id="doc-liste">${choisis.map((f) => `<li>${esc(f.name)} · ${formatTaille(f.size)}</li>`).join("")}</ul>
        <div class="stage-grid">
            <div class="stage-field"><label for="doc-type">Type de document</label>
                <select id="doc-type">${Object.entries(TYPES_DOCUMENT).map(([k, v]) => `<option value="${k}">${esc(v)}</option>`).join("")}</select></div>
            <div class="stage-field"><label for="doc-etudiant">Dossier étudiant</label>
                <select id="doc-etudiant"><option value="">Document général (aucun étudiant)</option>
                    ${etudiants.map((e) => `<option value="${esc(e.id)}">${esc(e.nom)}</option>`).join("")}</select></div>
        </div>
        <div class="stage-actions"><button type="button" id="doc-envoyer" class="btn btn-primary btn-md">Enregistrer les fichiers</button></div>
    </section>`;
}

function ligne(d) {
    const meta = [TYPES_DOCUMENT[d.type] ?? d.type, d.etudiant ? nomEtudiant(d.etudiant) : "Général"].join(" · ");
    const detail = [formatDate(d.dateMaj), d.aFichier ? formatTaille(d.taille) : "aucun fichier"].filter(Boolean).join(" · ");
    return `
    <article class="stage-card stage-doc">
        <div><p class="stage-doc-nom">${esc(d.nomFichier || d.titre)}</p>
            <p class="stage-doc-meta">${esc(meta)}</p><p class="stage-doc-meta">${esc(detail)}</p></div>
        ${peutEcrire ? `<div class="stage-doc-actions">
            <a href="/stage-document-modifier?id=${encodeURIComponent(d.id)}" data-link class="btn btn-secondary btn-sm">Modifier</a></div>` : ""}
    </article>`;
}

function msg(texte, ok) {
    const zone = document.getElementById("doc-msg");
    if (zone) zone.innerHTML = texte ? `<p class="stage-msg ${ok ? "stage-msg-ok" : "stage-msg-err"}">${texte}</p>` : "";
}

function ajouterFichiers(liste) {
    const erreurs = [];
    for (const f of liste) {
        const e = verifierFichier(f);
        e ? erreurs.push(esc(e)) : choisis.push(f);
    }
    document.getElementById("doc-liste").innerHTML = choisis.map((f) => `<li>${esc(f.name)} · ${formatTaille(f.size)}</li>`).join("");
    msg(erreurs.join("<br>"), false);
}

async function envoyer() {
    if (!choisis.length) return msg("Choisissez au moins un fichier.", false);
    const type = document.getElementById("doc-type").value;
    const etudiantId = document.getElementById("doc-etudiant").value;
    if (type === "convention" && !etudiantId) return msg("Une convention doit être rattachée à un dossier étudiant.", false);

    const echecs = [];
    for (const f of choisis) {
        try {
            const corps = { type, titre: f.name.replace(/\.[^.]+$/, "").slice(0, 150), nomFichier: f.name, contenuBase64: await lireBase64(f) };
            if (etudiantId) corps.etudiantId = etudiantId;
            await apiHelper.post("stage/documents", corps);
        } catch (e) {
            echecs.push(`${esc(f.name)} : ${esc(messageErreur(e))}`);
        }
    }
    const envoyes = choisis.length - echecs.length;
    choisis = [];
    documents = await apiHelper.get("stage/documents");
    afficher(echecs.length
        ? `<p class="stage-msg stage-msg-err">${envoyes} fichier(s) enregistré(s). Échecs :<br>${echecs.join("<br>")}</p>`
        : `<p class="stage-msg stage-msg-ok">${envoyes} fichier(s) enregistré(s).</p>`);
}

function brancher() {
    const input = document.getElementById("doc-input");
    document.getElementById("doc-choisir")?.addEventListener("click", () => input.click());
    input?.addEventListener("change", () => { ajouterFichiers([...input.files]); input.value = ""; });
    document.getElementById("doc-envoyer")?.addEventListener("click", envoyer);
    const zone = document.getElementById("doc-drop");
    zone?.addEventListener("dragover", (e) => { e.preventDefault(); zone.classList.add("survol"); });
    zone?.addEventListener("dragleave", () => zone.classList.remove("survol"));
    zone?.addEventListener("drop", (e) => { e.preventDefault(); zone.classList.remove("survol"); ajouterFichiers([...e.dataTransfer.files]); });
    document.getElementById("doc-export")?.addEventListener("click", () => {
        const lignes = documents.map((d) => [d.titre, d.nomFichier, TYPES_DOCUMENT[d.type] ?? d.type,
            d.etudiant ? nomEtudiant(d.etudiant) : "", d.dateMaj?.slice(0, 10), d.taille ?? ""].map(champCsv).join(";"));
        telecharger("documents-de-stage.csv", [["Titre", "Fichier", "Type", "Étudiant", "Date", "Taille (octets)"].map(champCsv).join(";"), ...lignes].join("\r\n"));
    });
}

try {
    const profil = await chargerProfil();
    const roles = profil?.profils ?? [];
    if (!profil) afficherAccesRefuse(racine, "Connectez-vous pour accéder aux documents de stage.");
    else if (!GESTIONNAIRES.some((p) => roles.includes(p))) afficherAccesRefuse(racine);
    else {
        peutEcrire = ["administrateur", "secretaire", "responsable_stage"].some((p) => roles.includes(p));
        const [docs, stages] = await Promise.all([apiHelper.get("stage/documents"), apiHelper.get("stage/stages")]);
        documents = docs;
        etudiants = stages.map((s) => ({ id: s.etudiant.id, nom: nomEtudiant(s.etudiant) }));
        afficher();
    }
} catch (e) {
    afficherAccesRefuse(racine, messageErreur(e));
}
