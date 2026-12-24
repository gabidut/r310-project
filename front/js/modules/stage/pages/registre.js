import {
    apiHelper, loadStyles, chargerProfil, entete, esc, formatDate, messageErreur,
    afficherAccesRefuse, telecharger, champCsv,
} from "../common.js";

loadStyles();
const racine = document.getElementById("stage-root");

let stages = [];
let courant = null;
let peutModifier = false;

const nomComplet = (p) => [p?.prenom, p?.nom].filter(Boolean).join(" ");

/** Champ en lecture seule (données qui appartiennent à l'étudiant, à l'entreprise ou au tuteur). */
const lecture = (label, valeur) => `
    <div class="stage-field"><label>${esc(label)}</label><input type="text" readonly value="${esc(valeur)}"></div>`;

/** Champ modifiable (propres au stage). */
const champ = (label, nom, valeur, type = "text") => `
    <div class="stage-field"><label for="f-${nom}">${esc(label)}</label>
    <input id="f-${nom}" name="${nom}" type="${type}" value="${esc(valeur)}" ${peutModifier ? "" : "readonly"}></div>`;

function formulaire(s) {
    const e = s.etudiant, en = s.entreprise, te = s.tuteurEntreprise, tu = s.tuteurUniversitaire;
    const adresseEnt = [en.adresse, [en.codePostal, en.ville].filter(Boolean).join(" ")].filter(Boolean).join(", ");

    return `
    <h2 class="stage-section-title">Fiche de stage · ${esc(nomComplet(e))}</h2>
    <form id="stage-form" novalidate>
        <section class="stage-card"><h2>1. Étudiant</h2><div class="stage-grid">
            ${lecture("Nom", e.nom)}${lecture("Prénom", e.prenom)}
            ${champ("Adresse", "adresseEtudiant", e.adresse)}
            ${lecture("Adresse e-mail", e.email)}${lecture("Téléphone", e.telephone)}
        </div></section>

        <section class="stage-card"><h2>2. Entreprise</h2><div class="stage-grid">
            ${lecture("Nom de l'entreprise", en.nom)}${lecture("Adresse", adresseEnt)}${lecture("Téléphone", en.telephone)}
        </div></section>

        <section class="stage-card"><h2>3. Tuteur en entreprise</h2><div class="stage-grid">
            ${lecture("Nom", te.nom)}${lecture("Prénom", te.prenom)}${lecture("Téléphone", te.telephone)}
            ${lecture("Adresse e-mail", te.email)}
        </div></section>

        <section class="stage-card"><h2>4. Informations du stage</h2><div class="stage-grid">
            ${champ("Sujet de stage", "sujet", s.sujet)}
            ${champ("Date de début", "dateDebut", s.dateDebut, "date")}
            ${champ("Date de fin", "dateFin", s.dateFin, "date")}
            <div class="stage-field"><label for="f-teletravail">Télétravail</label>
                <select id="f-teletravail" name="teletravail" ${peutModifier ? "" : "disabled"}>
                    <option value="true" ${s.teletravail ? "selected" : ""}>Oui</option>
                    <option value="false" ${s.teletravail ? "" : "selected"}>Non</option>
                </select></div>
            ${lecture("Tuteur universitaire", nomComplet(tu))}
            ${champ("Lieu du stage", "lieu", s.lieu)}
            ${champ("Statut", "statut", s.statut)}
            ${champ("Convention", "convention", s.convention)}
        </div></section>

        <p class="stage-footer">L'export rassemble les coordonnées et les informations de tous les stages dans un seul fichier.</p>
        <div id="stage-msg" role="status"></div>
        ${peutModifier ? `<div class="stage-actions">
            <button type="submit" class="btn btn-primary btn-md">Enregistrer le stage</button>
            <button type="button" id="stage-annuler" class="btn btn-secondary btn-md">Annuler</button>
        </div>` : ""}
    </form>`;
}

function afficher() {
    const annee = stages.length ? `Année ${anneeUniversitaire(stages[0].dateDebut)}` : "";
    racine.innerHTML = `
        ${entete({ fil: ["Stages", "Administration · Secrétariat"], role: "Administration · Secrétariat",
            titre: "Registre des stages", sousTitre: "Complétez les informations du stage et exportez le registre unique." })}
        <div class="stage-actions">
            <button type="button" id="stage-export" class="btn btn-primary btn-md" ${stages.length ? "" : "disabled"}>Exporter le registre</button>
        </div>
        <section class="stage-card">
            <h2>Registre unique des stages</h2>
            <p>${stages.length} dossier${stages.length > 1 ? "s" : ""} enregistré${stages.length > 1 ? "s" : ""} ${annee ? "· " + esc(annee) : ""}</p>
        </section>
        ${stages.length ? `
        <div class="stage-field stage-select"><label for="stage-choix">Dossier</label>
            <select id="stage-choix">${stages.map((s) => `
                <option value="${esc(s.id)}" ${s.id === courant?.id ? "selected" : ""}>
                    ${esc(nomComplet(s.etudiant))} · ${esc(s.entreprise.nom)}</option>`).join("")}
            </select></div>
        <div id="stage-fiche">${formulaire(courant)}</div>` : `<p>Aucun stage n'est encore enregistré.</p>`}
        <p class="stage-footer">ST-187 · Gestion des stages</p>`;

    brancher();
}

/** "2027-04-12" -> "2026-2027" (l'année universitaire commence en septembre). */
function anneeUniversitaire(iso) {
    const m = /^(\d{4})-(\d{2})/.exec(iso ?? "");
    if (!m) return "";
    const a = Number(m[1]);
    return Number(m[2]) >= 9 ? `${a}-${a + 1}` : `${a - 1}-${a}`;
}

function message(texte, ok) {
    const zone = document.getElementById("stage-msg");
    if (zone) zone.innerHTML = texte ? `<p class="stage-msg ${ok ? "stage-msg-ok" : "stage-msg-err"}">${esc(texte)}</p>` : "";
}

function brancher() {
    document.getElementById("stage-choix")?.addEventListener("change", (ev) => {
        courant = stages.find((s) => s.id === ev.target.value) ?? courant;
        document.getElementById("stage-fiche").innerHTML = formulaire(courant);
        brancher();
    });
    document.getElementById("stage-export")?.addEventListener("click", exporter);
    document.getElementById("stage-annuler")?.addEventListener("click", () => {
        document.getElementById("stage-fiche").innerHTML = formulaire(courant);
        brancher();
    });
    document.getElementById("stage-form")?.addEventListener("submit", enregistrer);
}

async function enregistrer(ev) {
    ev.preventDefault();
    if (!peutModifier) return;
    const f = new FormData(ev.target);
    const corps = {
        adresseEtudiant: f.get("adresseEtudiant"),
        sujet: f.get("sujet"),
        dateDebut: f.get("dateDebut"),
        dateFin: f.get("dateFin"),
        teletravail: f.get("teletravail") === "true",
        lieu: f.get("lieu"),
        statut: f.get("statut"),
        convention: f.get("convention"),
    };
    try {
        const maj = await apiHelper.put(`stage/stages/${encodeURIComponent(courant.id)}`, corps);
        stages = stages.map((s) => (s.id === maj.id ? maj : s));
        courant = maj;
        document.getElementById("stage-fiche").innerHTML = formulaire(courant);
        brancher();
        message("Le stage a bien été enregistré.", true);
    } catch (e) {
        message(messageErreur(e), false);
    }
}

function exporter() {
    const colonnes = ["Nom", "Prénom", "Adresse étudiant", "E-mail étudiant", "Téléphone étudiant", "Entreprise",
        "Adresse entreprise", "Téléphone entreprise", "Tuteur entreprise", "E-mail tuteur", "Téléphone tuteur",
        "Sujet", "Début", "Fin", "Télétravail", "Tuteur universitaire", "Lieu", "Statut"];
    const lignes = stages.map((s) => [
        s.etudiant.nom, s.etudiant.prenom, s.etudiant.adresse, s.etudiant.email, s.etudiant.telephone,
        s.entreprise.nom, [s.entreprise.adresse, s.entreprise.codePostal, s.entreprise.ville].filter(Boolean).join(" "),
        s.entreprise.telephone, nomComplet(s.tuteurEntreprise), s.tuteurEntreprise.email, s.tuteurEntreprise.telephone,
        s.sujet, s.dateDebut, s.dateFin, s.teletravail ? "Oui" : "Non", nomComplet(s.tuteurUniversitaire), s.lieu, s.statut,
    ].map(champCsv).join(";"));
    telecharger("registre-des-stages.csv", [colonnes.map(champCsv).join(";"), ...lignes].join("\r\n"));
}

try {
    const profil = await chargerProfil();
    const roles = profil?.profils ?? [];
    if (!profil) {
        afficherAccesRefuse(racine, "Connectez-vous pour accéder au registre des stages.");
    } else if (!["administrateur", "secretaire", "responsable_stage"].some((p) => roles.includes(p))) {
        afficherAccesRefuse(racine);
    } else {
        peutModifier = ["administrateur", "secretaire"].some((p) => roles.includes(p));
        stages = await apiHelper.get("stage/stages");
        courant = stages[0] ?? null;
        afficher();
    }
} catch (e) {
    afficherAccesRefuse(racine, messageErreur(e));
}
