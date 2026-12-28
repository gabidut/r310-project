// Fonctions utilisées par les quatre pages d'aménagement

export const libelles = {
    "En attente": "Reçu",
    "Transmise au chef": "Transmis au chef",
    "Valide": "Accordé",
    "Refuse": "Refusé"
};

// Les données d'exemple de la base peuvent avoir d'autres statuts
export function nomStatut(statut) {
    if (libelles[statut] === undefined) {
        return statut;
    }
    return libelles[statut];
}

export function creerElement(balise, texte, classe) {
    const element = document.createElement(balise);
    element.textContent = texte;
    element.className = classe;
    return element;
}

export function creerBouton(texte, classe, action) {
    const bouton = creerElement("button", texte, classe);
    bouton.addEventListener("click", action);
    return bouton;
}

export function creerCarte(demande) {
    const carte = creerElement("div", "", "ame-carte");
    const titre = demande.prenom + " " + demande.nom + " (" + demande.groupe + ") : " + demande.libelle;
    carte.append(creerElement("strong", titre, ""));
    carte.append(document.createElement("br"));
    carte.append(creerElement("span", nomStatut(demande.statut), "ame-badge ame-actif"));
    return carte;
}

export function creerLienJustificatif(id) {
    const lien = creerElement("a", "Voir le justificatif", "ame-bouton ame-secondaire");
    lien.href = "/back/scolarite/amenagements/" + id + "/justificatif";
    // Empêche le routeur du site d'intercepter le clic
    lien.setAttribute("download", "");
    lien.addEventListener("click", (evenement) => evenement.stopPropagation());
    return lien;
}

// Page de la secrétaire et du chef : la liste, avec les boutons sur les demandes à traiter
export async function afficherGestion(statutATraiter, actions) {
    const liste = document.getElementById("liste");
    const message = document.getElementById("message");

    async function changerStatut(id, statut) {
        try {
            await window.apiHelper.put("scolarite/amenagements/" + id + "/statut", {AME_STATUT: statut});
            await charger();
            message.textContent = "Dossier mis à jour.";
        } catch (erreur) {
            message.textContent = erreur.message;
        }
    }

    async function charger() {
        try {
            const demandes = await window.apiHelper.get("scolarite/amenagements/gestion");
            liste.innerHTML = "";
            for (const demande of demandes) {
                const carte = creerCarte(demande);
                carte.append(document.createElement("br"));
                if (demande.aUnJustificatif) {
                    carte.append(creerLienJustificatif(demande.id));
                }
                if (demande.statut === statutATraiter) {
                    for (const action of actions) {
                        carte.append(creerBouton(action.texte, "ame-bouton", () => changerStatut(demande.id, action.statut)));
                    }
                }
                liste.append(carte);
            }
            if (demandes.length === 0) {
                liste.textContent = "Aucun dossier.";
            }
        } catch (erreur) {
            message.textContent = erreur.message;
        }
    }

    await charger();
}
