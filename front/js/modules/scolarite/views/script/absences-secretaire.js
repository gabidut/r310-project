import {formaterDate, libelleStatut} from "/front/js/modules/scolarite/views/script/absences-commun.js";

const message = document.getElementById("message");
const conteneur = document.getElementById("conteneur");

function majCompteurs(absences) {
    const nbATraiter = absences.filter(absence => absence.justificatif).length;
    const nbAttente = absences.filter(absence => !absence.justificatif).length;
    document.getElementById("traiter").textContent = "À traiter : " + nbATraiter;
    document.getElementById("attente").textContent = "En attente : " + nbAttente;
    document.getElementById("delai").textContent = "Délai dépassé : 0";
}

function creerBouton(texte, classe, statut, absence) {
    const bouton = document.createElement("button");
    bouton.type = "button";
    bouton.className = classe;
    bouton.textContent = texte;
    bouton.addEventListener("click", () => {
        changerStatut(absence.id, statut);
    });
    return bouton;
}

function affiche(absences) {
    if (!Array.isArray(absences)) {
        message.textContent = "Réponse inattendue du serveur.";
        return;
    }

    conteneur.textContent = "";
    message.textContent = "";
    majCompteurs(absences);

    if (absences.length === 0) {
        message.textContent = "Aucune absence à traiter.";
        return;
    }

    absences.forEach(absence => {
        const carte = document.createElement("div");
        carte.className = "sec-carte";

        const etudiant = document.createElement("div");
        etudiant.className = "sec-etudiant";
        etudiant.textContent = absence.etudiantNom + " " + absence.etudiantPrenom;
        carte.appendChild(etudiant);

        const dates = document.createElement("div");
        dates.className = "sec-dates";
        dates.textContent = formaterDate(absence.dateDebut) + " → " + formaterDate(absence.dateFin);
        carte.appendChild(dates);

        const statuts = document.createElement("div");
        statuts.className = "sec-statut";
        statuts.textContent = libelleStatut(absence.statut);
        carte.appendChild(statuts);

        const action = document.createElement("div");
        action.className = "sec-actions";

        const justificatif = document.createElement("span");
        if (absence.justificatif) {
            justificatif.textContent = absence.justificatif;
        } else {
            justificatif.textContent = "Aucun justificatif";
        }
        action.appendChild(justificatif);

        if (absence.justificatif) {
            action.appendChild(creerBouton("Valider", "btn btn-primary btn-sm", "Justifiee", absence));
        }
        action.appendChild(creerBouton("Refuser", "btn btn-danger btn-sm", "Non justifiee", absence));

        carte.appendChild(action);
        conteneur.appendChild(carte);
    });
}

async function changerStatut(id, statut) {
    try {
        await window.apiHelper.put("scolarite/absences/" + id + "/statut", {ABS_STATUT: statut});
        await charger();
        if (statut === "Justifiee") {
            message.textContent = "Absence validée.";
        } else {
            message.textContent = "Absence refusée.";
        }
    } catch (error) {
        message.textContent = "Erreur : " + error.message;
    }
}

async function charger() {
    try {
        const absences = await window.apiHelper.get("scolarite/absences/a-traiter");
        affiche(absences);
    } catch (error) {
        message.textContent = "Erreur lors du chargement des absences : " + error.message;
    }
}

charger();