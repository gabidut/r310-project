import {formaterDate, libelleStatut} from "/front/js/modules/scolarite/views/script/absences-commun.js";

const message = document.getElementById("message");
const liste = document.getElementById("liste");


function classeStatut(statut) {
    switch (statut) {
        case "Justifiee":
            return "abs-statut abs-statut-justifiee";
        case "Non justifiee":
            return "abs-statut abs-statut-non-justifiee";
        default:
            return "abs-statut";
    }
}


function ajouterBoutonJustificatif(carte, absence) {
    const bouton = document.createElement("button");
    bouton.type = "button";
    bouton.className = "btn btn-primary btn-sm";
    bouton.textContent = "Déposer un justificatif";

    const champ = document.createElement("input");
    champ.type = "file";
    champ.accept = ".pdf,.jpg,.jpeg,.png";
    champ.hidden = true;

    bouton.addEventListener("click", () => champ.click());

    champ.addEventListener("change", async () => {
        if (champ.files.length === 0) {
            return;
        }
        try {
            await window.apiHelper.put(
                "scolarite/absences/" + absence.id + "/justificatif",
                {ABS_JUSTIFICATIF: champ.files[0].name}
            );
            await charger();
            message.textContent = "Justificatif envoyé.";
        } catch (error) {
            message.textContent = "Envoi impossible : " + error.message;
        }
    });

    carte.appendChild(bouton);
    carte.appendChild(champ);
}

function affiche(absences) {
    liste.textContent = "";
    message.textContent = "";

    if (absences.length === 0) {
        message.textContent = "Aucune absence";
        return;
    }

    absences.forEach(absence => {
        const carte = document.createElement("div");
        carte.className = "abs-carte";

        const entete = document.createElement("div");
        entete.className = "abs-entete";

        const dates = document.createElement("div");
        dates.className = "abs-dates";
        dates.textContent = formaterDate(absence.dateDebut) + " → " + formaterDate(absence.dateFin);

        const statut = document.createElement("span");
        statut.className = classeStatut(absence.statut);
        statut.textContent = libelleStatut(absence.statut);

        entete.appendChild(dates);
        entete.appendChild(statut);
        carte.appendChild(entete);

        if (absence.justificatif) {
            const justificatif = document.createElement("div");
            justificatif.className = "abs-justificatif";
            justificatif.textContent = "Justificatif : " + absence.justificatif;
            carte.appendChild(justificatif);
        } else if (absence.statut === "En attente") {
            ajouterBoutonJustificatif(carte, absence);
        }

        liste.appendChild(carte);
    });
}

async function charger() {
    try {
        const moi = await window.apiHelper.auth.me();
        const absences = await window.apiHelper.get("scolarite/etudiant/" + moi.id + "/absences");
        affiche(absences);
    } catch (error) {
        message.textContent = "Erreur lors du chargement des absences : " + error.message;
    }
}

charger();