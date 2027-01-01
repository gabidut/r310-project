import {
    apiHelper, loadStyles, chargerProfil, entete, esc, formatDate, nomComplet, libelleRole,
    messageErreur, afficherAccesRefuse,
} from "../common.js";

loadStyles();
const racine = document.getElementById("stage-root");
const AUTORISES = ["administrateur", "secretaire", "responsable_stage", "enseignant", "representant_entreprise"];

function liste(nom, echelle, valeur, modifiable) {
    const options = echelle.map((e) =>
        `<option value="${esc(e.valeur)}" ${e.valeur === valeur ? "selected" : ""}>${esc(e.libelle)}</option>`).join("");
    return `<select name="${esc(nom)}" ${modifiable ? "" : "disabled"}><option value="">À évaluer</option>${options}</select>`;
}

function carte(fiche, grille, modifiable) {
    const criteres = grille.criteres.map((c) => `
        <div class="stage-field">
            <label>${esc(c.libelle)}</label>
            <p>${esc(c.description)}</p>
            ${liste(c.id, grille.echelle, fiche.notes[c.id], modifiable)}
        </div>`).join("");

    return `
        <form class="stage-card" data-id="${esc(fiche.etudiant.id)}">
            <h2>${esc(nomComplet(fiche.etudiant))} · ${esc(fiche.entreprise)}</h2>
            <p>Du ${esc(formatDate(fiche.dateDebut))} au ${esc(formatDate(fiche.dateFin))}<br>
               Tuteur universitaire : ${esc(nomComplet(fiche.tuteurUniversitaire))}</p>
            ${criteres}
            <div class="stage-field"><label>Appréciation générale</label>
                ${liste("appreciation", grille.echelle, fiche.appreciation, modifiable)}</div>
            <div class="stage-field"><label>Commentaire</label>
                <textarea name="commentaire" maxlength="2000" rows="4" ${modifiable ? "" : "disabled"}>${esc(fiche.commentaire)}</textarea></div>
            ${modifiable ? `<button type="submit" class="btn btn-primary btn-md">Enregistrer</button>` : ""}
            <p class="fiche-message" aria-live="polite"></p>
        </form>`;
}

async function enregistrer(ev, grille) {
    ev.preventDefault();
    const formulaire = ev.target;
    const donnees = new FormData(formulaire);
    const note = (nom) => (donnees.get(nom) ? Number(donnees.get(nom)) : null);
    const message = formulaire.querySelector(".fiche-message");
    try {
        await apiHelper.put(`stage/evaluations/${encodeURIComponent(formulaire.dataset.id)}`, {
            notes: Object.fromEntries(grille.criteres.map((c) => [c.id, note(c.id)])),
            appreciation: note("appreciation"),
            commentaire: donnees.get("commentaire"),
        });
        message.textContent = "Fiche enregistrée.";
    } catch (e) {
        message.textContent = messageErreur(e);
    }
}

try {
    const profil = await chargerProfil();
    if (!profil) {
        afficherAccesRefuse(racine, "Connectez-vous pour consulter les fiches d'évaluation.");
    } else if (!AUTORISES.some((p) => profil.profils.includes(p))) {
        afficherAccesRefuse(racine);
    } else {
        const [grille, fiches] = await Promise.all([
            apiHelper.get("stage/evaluations/criteres"),
            apiHelper.get("stage/evaluations"),
        ]);
        const modifiable = ["administrateur", "representant_entreprise"].some((p) => profil.profils.includes(p));
        const role = libelleRole(profil.profils);
        racine.innerHTML = `
            ${entete({ fil: ["Stages", role], role, titre: "Fiche d'évaluation",
                sousTitre: modifiable ? "Évaluez vos stagiaires." : "Consultez les évaluations des stagiaires." })}
            ${fiches.length ? fiches.map((f) => carte(f, grille, modifiable)).join("") : "<p>Aucun stagiaire à afficher.</p>"}
            <a href="/stage" data-link class="btn btn-primary btn-md">Retour</a>`;
        racine.querySelectorAll("form").forEach((f) => f.addEventListener("submit", (ev) => enregistrer(ev, grille)));
    }
} catch (e) {
    afficherAccesRefuse(racine, messageErreur(e));
}