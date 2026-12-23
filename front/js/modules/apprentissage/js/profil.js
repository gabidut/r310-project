import {
    api, appeler, charger, dateFr, e, lirePdf, manquesProfil, montrerPage, ouvrirDocument, ouvrirPage,
    preparerDialogue, progression, statut, surClic, toast,
} from "./commun.js";

const MOBILITES = ["Calvados (14)", "Manche (50)", "Orne (61)", "Télétravail partiel"];
const FICHIERS = ["CV", "Lettre de motivation"];

let fiche = null;
let documents = [];
let vue = null;

export default async function profil() {
    vue = await ouvrirPage("profil");
    if (!vue || !await chargerProfil()) return;

    const formulaire = document.getElementById("formulaire");
    formulaire.addEventListener("submit", enregistrer);
    formulaire.addEventListener("change", deposer);
    surClic(formulaire, {
        mobilite: (nom) => basculer("mobilite", nom),
        competence: (nom) => basculer("competences", nom),
        document: ouvrirDocument,
        supprimer,
    });
    document.getElementById("competence").addEventListener("keydown", ajouterCompetence);
    document.getElementById("annuler").addEventListener("click", chargerProfil);

    const dialogue = preparerDialogue("dialogue", signalerEntreprise);
    document.getElementById("trouve").addEventListener("click", () => dialogue.showModal());

    montrerPage();
}

async function chargerProfil() {
    const donnees = await charger(() => api.getProfil(), () => api.getDocuments());
    if (!donnees) return false;
    [fiche, documents] = donnees;

    for (const champ of ["nom", "prenom", "id", "mail", "telephone", "mailPerso", "promo"]) {
        document.getElementById(champ).value = fiche[champ] ?? "";
    }
    document.getElementById("statut").innerHTML = statut(fiche.statut ?? "En recherche");
    document.getElementById("trouve").hidden = vue.profil === "apprenti";
    afficher();

    return true;
}

// affiche ce qui change sans recharger : complétion, mobilité, compétences et fichiers
function afficher() {
    const manques = manquesProfil(fiche, documents);
    const pourcentage = 100 - manques.length * 20;
    document.getElementById("completion").innerHTML = `
        <h2>Profil complété à ${pourcentage} %</h2>
        ${progression(pourcentage)}
        ${manques.length ? `<p class="app-orange">Il manque : ${manques.join(", ")}</p>` : ""}`;

    document.getElementById("mobilite").innerHTML = MOBILITES.map((nom) => {
        const choisie = fiche.mobilite.includes(nom);
        return `<button type="button" class="btn ${choisie ? "btn-primary" : "btn-tertiary"} btn-sm"
            aria-pressed="${choisie}" data-action="mobilite" data-id="${nom}">${nom}</button>`;
    }).join("");

    document.getElementById("competences").innerHTML = fiche.competences.map((nom) => `
        <button type="button" class="btn btn-tertiary btn-sm" data-action="competence" data-id="${e(nom)}"
            aria-label="Retirer ${e(nom)}">${e(nom)} <i class="bi bi-x"></i></button>`).join("")
        || "<p class=\"app-discret\">Aucune compétence pour l'instant</p>";

    document.getElementById("fichiers").innerHTML = FICHIERS.map(ligneFichier).join("");
}

function ligneFichier(titre, numero) {
    const fichier = documents.find((document) => document.categorie === "candidature" && document.titre === titre);
    const bouton = (action, classe, texte) =>
        `<button type="button" class="btn ${classe} btn-sm" data-action="${action}" data-id="${e(fichier.id)}">${texte}</button>`;

    return `
        <li>
            <label for="fichier-${numero}"><strong>${titre}</strong></label>
            ${fichier ? `
                <span class="app-discret">${e(fichier.nomFichier)} · ajouté le ${dateFr(fichier.date)}</span>
                <span class="app-ligne">
                    ${bouton("document", "btn-ghost", "Télécharger")} ${bouton("supprimer", "btn-danger", "Supprimer")}
                </span>` : ""}
            <input class="form-control form-control-sm" type="file" accept="application/pdf" id="fichier-${numero}" data-fichier="${titre}">
        </li>`;
}

// ajoute ou retire un élément de la mobilité ou des compétences
function basculer(liste, nom) {
    fiche[liste] = fiche[liste].includes(nom)
        ? fiche[liste].filter((autre) => autre !== nom)
        : [...fiche[liste], nom];
    afficher();
}

function ajouterCompetence(evenement) {
    if (evenement.key !== "Enter") return;
    evenement.preventDefault(); // sinon Entrée envoie le formulaire

    const nom = evenement.target.value.replaceAll(",", " ").trim();
    if (nom && !fiche.competences.includes(nom)) {
        basculer("competences", nom);
    }
    evenement.target.value = "";
}

async function enregistrer(evenement) {
    evenement.preventDefault();

    const { ok, data } = await appeler(() => api.modifierProfil({
        telephone: document.getElementById("telephone").value,
        mailPerso: document.getElementById("mailPerso").value,
        mobilite: fiche.mobilite,
        competences: fiche.competences,
    }));
    if (ok) {
        fiche = data;
        afficher();
        toast("succes", "Profil enregistré");
    }
}

async function signalerEntreprise({ entreprise }) {
    const { ok } = await appeler(() => api.signalerEntreprise(entreprise));
    if (ok) {
        toast("succes", "C'est noté", "Le secrétariat est prévenu par mail.");
    }
    return ok;
}

// ---------------------------------------------------------------- CV et lettre

async function deposer({ target }) {
    const titre = target.dataset.fichier;
    if (!titre || !target.files.length) return;

    const fichier = await lirePdf(target.files[0]);
    if (fichier && (await appeler(() => api.deposerDocument({ titre, ...fichier }))).ok) {
        await actualiserDocuments();
        toast("succes", `${titre} : fichier ajouté`);
    }
    target.value = "";
}

async function supprimer(id) {
    if (!window.confirm("Supprimer ce fichier ?")) return;

    if ((await appeler(() => api.supprimerDocument(id))).ok) {
        await actualiserDocuments();
    }
}

async function actualiserDocuments() {
    const { ok, data } = await appeler(() => api.getDocuments());
    if (ok) {
        documents = data;
        afficher();
    }
}
