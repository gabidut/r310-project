import {
    api, appeler, charger, contient, e, listeDocuments, montrerPage, nomComplet, options, ouvrirDocument, ouvrirPage,
    preparerDialogue, statut, surClic, telecharger, toast,
} from "./commun.js";
import { afficherJalons } from "./jalons.js";

const SANS_TUTEUR = "aucun";

let etudiants = [];
let choix = null; // listes des formulaires : etudiants, enseignants, representants, statuts
let selection = new Set();
let ouvert = null; // identifiant de la fiche ouverte

export default async function gestion() {
    if (!await ouvrirPage("gestion")) return;

    const donnees = await charger(() => api.getApprentis(), () => api.getChoix());
    if (!donnees) return;
    [etudiants, choix] = donnees;
    selection = new Set();
    ouvert = null;

    const statuts = choix.statuts.map((nom) => [nom, nom]);
    const tuteurs = personnes(choix.enseignants);
    document.getElementById("statut").innerHTML = options([["", "Tous"], ...statuts]);
    document.getElementById("tuteur").innerHTML = options([["", "Tous"], [SANS_TUTEUR, "Sans tuteur"], ...tuteurs]);
    document.getElementById("nouveau-statut").innerHTML = options([["", "Ne pas changer"], ...statuts]);
    document.getElementById("nouveau-tuteur").innerHTML = options([["", "Ne pas changer"], ...tuteurs]);

    document.getElementById("filtres").addEventListener("input", afficherListe);
    document.getElementById("exporter").addEventListener("click", exporter);
    document.getElementById("selection").addEventListener("submit", appliquer);
    document.getElementById("etudiants").addEventListener("change", ({ target }) => {
        selection[target.checked ? "add" : "delete"](target.value);
        afficherListe();
    });
    surClic(document.getElementById("app-contenu"), { fiche: ouvrirFiche, document: ouvrirDocument });

    const dialogue = preparerDialogue("dialogue", ajouter);
    document.getElementById("ajouter").addEventListener("click", () => {
        document.getElementById("etudiant").innerHTML = options(personnes(choix.etudiants));
        dialogue.showModal();
    });

    afficherListe();
    montrerPage();
}

function personnes(liste) {
    return liste.map((personne) => [personne.id, nomComplet(personne)]);
}

// ---------------------------------------------------------------- liste

function filtrer() {
    const texte = document.getElementById("texte").value;
    const statutChoisi = document.getElementById("statut").value;
    const tuteur = document.getElementById("tuteur").value;

    return etudiants.filter((etudiant) => contient(`${nomComplet(etudiant)} ${etudiant.entreprise?.nom ?? ""}`, texte)
        && (!statutChoisi || etudiant.statut === statutChoisi)
        && (!tuteur || (etudiant.tuteur?.id ?? SANS_TUTEUR) === tuteur));
}

// un étudiant en recherche n'a pas besoin de tuteur
function sansTuteur(etudiant) {
    return !etudiant.tuteur && ["Contrat en cours", "En apprentissage"].includes(etudiant.statut);
}

function afficherListe() {
    const compter = (nom) => etudiants.filter((etudiant) => etudiant.statut === nom).length;
    document.getElementById("compteurs").innerHTML = [
        ["Étudiants suivis", etudiants.length, "app-marque"],
        ["En apprentissage", compter("En apprentissage"), "app-vert"],
        ["En recherche", compter("En recherche"), "app-orange"],
        ["Sans tuteur", etudiants.filter(sansTuteur).length, "app-rouge"],
    ].map(([titre, nombre, couleur]) => `
        <section class="app-carte">
            <h3>${titre}</h3>
            <p class="app-nombre ${couleur}">${nombre}</p>
        </section>`).join("");

    document.getElementById("etudiants").innerHTML = filtrer().map((etudiant) => `
        <tr class="${selection.has(etudiant.id) ? "app-choisi" : ""}">
            <td><label class="app-case"><input type="checkbox" value="${e(etudiant.id)}" ${selection.has(etudiant.id) ? "checked" : ""}
                aria-label="Sélectionner ${e(nomComplet(etudiant))}"></label></td>
            <td><strong>${e(nomComplet(etudiant))}</strong></td>
            <td>${e(etudiant.promo)}</td>
            <td>${statut(etudiant.statut)}</td>
            <td>${e(etudiant.entreprise?.nom ?? "—")}</td>
            <td>${sansTuteur(etudiant) ? "<span class=\"app-rouge\">— Aucun —</span>" : e(nomComplet(etudiant.tuteur))}</td>
            <td><button type="button" class="btn btn-ghost btn-sm" data-action="fiche" data-id="${e(etudiant.id)}">Fiche</button></td>
        </tr>`).join("") || "<tr><td colspan=\"7\" class=\"app-vide\">Aucun étudiant</td></tr>";

    document.getElementById("selection").hidden = selection.size === 0;
    document.getElementById("nombre").textContent = `${selection.size} sélectionné${selection.size > 1 ? "s" : ""}`;
}

function remplacer(fiche) {
    etudiants = etudiants.map((etudiant) => (etudiant.id === fiche.id ? fiche : etudiant));
}

async function appliquer(evenement) {
    evenement.preventDefault();
    const nouveauStatut = document.getElementById("nouveau-statut").value;
    const nouveauTuteur = document.getElementById("nouveau-tuteur").value;

    const donnees = {};
    if (nouveauStatut) donnees.statut = nouveauStatut;
    if (nouveauTuteur) donnees.tuteurId = nouveauTuteur;
    if (Object.keys(donnees).length === 0) {
        toast("alerte", "Rien à appliquer", "Choisis un statut ou un tuteur.");
        return;
    }

    const reponses = await Promise.all([...selection].map((id) => appeler(() => api.modifierApprenti(id, donnees))));
    reponses.filter((reponse) => reponse.ok).forEach((reponse) => remplacer(reponse.data));

    if (reponses.every((reponse) => reponse.ok)) {
        toast("succes", nouveauStatut ? "Statut mis à jour" : "Tuteur attribué",
            nouveauStatut ? "L'étudiant est prévenu par mail." : "");
        selection.clear();
        evenement.target.reset();
        if (ouvert) ouvrirFiche(ouvert);
    }
    afficherListe();
}

function exporter() {
    // les guillemets protègent les « ; », l'apostrophe évite qu'Excel lise un texte comme une formule
    const cellule = (texte) => `"${String(texte ?? "").replace(/^[=+@-]/, "'$&").replaceAll("\"", "\"\"")}"`;

    const lignes = [
        ["Nom", "Prénom", "Promo", "Statut", "Entreprise", "Tuteur IUT", "Mail"],
        ...filtrer().map((etudiant) => [
            etudiant.nom, etudiant.prenom, etudiant.promo, etudiant.statut, etudiant.entreprise?.nom,
            etudiant.tuteur ? nomComplet(etudiant.tuteur) : "", etudiant.mail,
        ]),
    ];

    // \uFEFF : pour qu'Excel affiche bien les accents
    telecharger("apprentis.csv", `\uFEFF${lignes.map((ligne) => ligne.map(cellule).join(";")).join("\r\n")}`, "text/csv");
}

async function ajouter({ etudiant }) {
    const { ok, data } = await appeler(() => api.ajouterApprenti(etudiant));
    if (ok) {
        etudiants.push(data);
        choix.etudiants = choix.etudiants.filter((autre) => autre.id !== etudiant);
        afficherListe();
        ouvrirFiche(etudiant);
    }
    return ok;
}

// ---------------------------------------------------------------- fiche

async function ouvrirFiche(id) {
    const donnees = await charger(() => api.getApprenti(id), () => api.getDocuments());
    if (!donnees) return;
    const [fiche, documents] = donnees;

    ouvert = id;
    remplacer(fiche);
    afficherListe();

    const representants = choix.representants.map((personne) => [personne.id, `${personne.fonction} · ${nomComplet(personne)}`]);
    const champ = (nom, texte, html) => `
        <div class="form-group">
            <label class="form-label" for="${nom}">${texte}</label>
            ${html}
        </div>`;
    const saisie = (nom, texte, valeur, attributs = "") => champ(nom, texte,
        `<input class="form-control" id="${nom}" name="${nom}" value="${e(valeur)}" ${attributs}>`);
    const liste = (nom, texte, valeurs, valeur) => champ(nom, texte,
        `<select class="form-control" id="${nom}" name="${nom}">${options(valeurs, valeur)}</select>`);

    const zone = document.getElementById("fiche");
    zone.innerHTML = `
        <h2>Fiche — ${e(nomComplet(fiche))}</h2>
        <p class="app-discret">${[fiche.promo, fiche.mail, fiche.telephone].filter(Boolean).map(e).join(" · ")}</p>

        <form class="app-colonne" id="contrat">
            <div class="app-champs">
                ${liste("statut-fiche", "Statut", choix.statuts.map((nom) => [nom, nom]), fiche.statut)}
                ${liste("tuteurId", "Tuteur IUT", [["", "— Aucun —"], ...personnes(choix.enseignants)], fiche.tuteur?.id)}
                ${liste("representantId", "Entreprise et maître d'apprentissage", [["", "— Aucune —"], ...representants], fiche.maitre?.id)}
                ${saisie("service", "Service", fiche.service, "maxlength=\"100\"")}
                ${saisie("dateDebut", "Début du contrat", fiche.dateDebut, "type=\"date\"")}
                ${saisie("dateFin", "Fin du contrat", fiche.dateFin, "type=\"date\"")}
                ${liste("rythme", "Rythme", [["2", "2 semaines / 2 semaines"], ["4", "4 semaines / 4 semaines"]], String(fiche.rythme))}
                ${saisie("missions", "Missions", fiche.missions, "maxlength=\"255\"")}
            </div>
            <div><button type="submit" class="btn btn-primary btn-sm">Enregistrer le contrat</button></div>
        </form>

        <div class="app-champs">
            <div class="app-colonne" id="jalons"></div>
            <form class="app-colonne" id="soutenance">
                <h3>Soutenance</h3>
                <div class="app-filtres">
                    ${saisie("date", "Date", fiche.soutenance?.date.slice(0, 10), "type=\"date\" required")}
                    ${saisie("heure", "Heure", fiche.soutenance?.date.slice(11, 16), "type=\"time\" required")}
                    ${saisie("salle", "Salle", fiche.soutenance?.salle, "maxlength=\"64\" required")}
                </div>
                <div><button type="submit" class="btn btn-tertiary btn-sm">Enregistrer la soutenance</button></div>
            </form>
        </div>

        <h3>Documents de l'apprenti</h3>
        <ul class="app-liste">${listeDocuments(documents.filter((document) => document.apprentiId === id))}</ul>
        <div><a class="btn btn-secondary btn-sm" data-link href="/apprentissage/documents">Déposer un document</a></div>`;
    zone.hidden = false;

    afficherJalons(document.getElementById("jalons"), fiche, () => ouvrirFiche(id));
    envoyerFormulaire("contrat", id, ({ "statut-fiche": nouveauStatut, ...donnees }) =>
        api.modifierApprenti(id, { ...donnees, statut: nouveauStatut }), "Contrat enregistré");
    envoyerFormulaire("soutenance", id, (donnees) => api.planifierSoutenance(id, donnees), "Soutenance enregistrée");
}

function envoyerFormulaire(nom, id, requete, message) {
    const formulaire = document.getElementById(nom);
    formulaire.addEventListener("submit", async (evenement) => {
        evenement.preventDefault();
        const donnees = Object.fromEntries(new FormData(formulaire));
        if ((await appeler(() => requete(donnees))).ok) {
            toast("succes", message);
            ouvrirFiche(id);
        }
    });
}
