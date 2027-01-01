const message = document.getElementById("message");
const groupe = document.getElementById("groupe");
const debut = document.getElementById("debut");
const fin = document.getElementById("fin");
const etudiants = document.getElementById("etudiants");
const envoyer = document.getElementById("envoyer");

function versDateSql(valeur) {
    return valeur.replace("T", " ") + ":00";
}

async function chargerGroupes() {
    try {
        const groupes = await window.apiHelper.get("scolarite/groupes");
        groupes.forEach(element => {
            const option = document.createElement("option");
            option.value = element.id;
            option.textContent = element.libelle;
            groupe.appendChild(option);
        });
    } catch (error) {
        message.textContent = "Erreur lors du chargement des groupes : " + error.message;
    }
}

async function chargerEtudiants() {
    etudiants.textContent = "";
    if (groupe.value === "") {
        return;
    }
    try {
        const liste = await window.apiHelper.get("scolarite/groupes/" + groupe.value + "/etudiants");
        liste.forEach(etudiant => {
            const ligne = document.createElement("label");
            ligne.className = "app-ligne";

            const caseAbsent = document.createElement("input");
            caseAbsent.type = "checkbox";
            caseAbsent.dataset.id = etudiant.id;

            const nom = document.createElement("span");
            nom.textContent = etudiant.nom + " " + etudiant.prenom + " : absent";

            ligne.appendChild(caseAbsent);
            ligne.appendChild(nom);
            etudiants.appendChild(ligne);
        });
    } catch (error) {
        message.textContent = "Erreur lors du chargement des étudiants : " + error.message;
    }
}

async function envoyerAppel() {
    message.textContent = "";

    if (groupe.value === "" || debut.value === "" || fin.value === "") {
        message.textContent = "Choisis un groupe et renseigne le début et la fin de la séance.";
        return;
    }
    if (debut.value > fin.value) {
        message.textContent = "Le début de la séance doit être avant sa fin.";
        return;
    }

    const cochees = etudiants.querySelectorAll("input:checked");
    if (cochees.length === 0) {
        message.textContent = "Aucun étudiant absent n'est coché.";
        return;
    }

    let nombre = 0;
    try {
        for (const caseAbsent of cochees) {
            await window.apiHelper.post("scolarite/absences", {
                PER_ID: caseAbsent.dataset.id,
                ABS_DATE_DEBUT: versDateSql(debut.value),
                ABS_DATE_FIN: versDateSql(fin.value)
            });
            nombre++;
        }
        message.textContent = nombre + " absence(s) enregistrée(s).";
        cochees.forEach(element => {
            element.checked = false;
        });
    } catch (error) {
        message.textContent = nombre + " absence(s) enregistrée(s), puis erreur : " + error.message;
    }
}

groupe.addEventListener("change", chargerEtudiants);
envoyer.addEventListener("click", envoyerAppel);
chargerGroupes();