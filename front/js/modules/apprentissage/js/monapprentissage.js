import {
    api, aujourdhui, charger, dateFr, e, etatDate, lienMail, listeDocuments, montrerPage, nomComplet,
    ouvrirDocument, ouvrirPage, soutenanceFr, statut, surClic, toast,
} from "./commun.js";

export default async function monApprentissage() {
    if (!await ouvrirPage("mon-apprentissage")) return;

    const donnees = await charger(() => api.getProfil(), () => api.getDocuments());
    if (!donnees) return;
    const [fiche, documents] = donnees;

    document.getElementById("sous-titre").textContent = [
        fiche.statut,
        fiche.dateDebut && `${dateFr(fiche.dateDebut)} → ${dateFr(fiche.dateFin)}`,
    ].filter(Boolean).join(" · ");

    afficherContacts(fiche);
    afficherCalendrier(fiche.semaines);
    afficherDates(fiche);
    document.getElementById("documents").innerHTML = listeDocuments(
        documents.filter((document) => document.concerne && document.categorie !== "candidature"),
    );

    surClic(document.getElementById("app-contenu"), { document: ouvrirDocument, copier });
    montrerPage();
}

function afficherContacts({ entreprise, maitre, tuteur, service, missions }) {
    document.getElementById("entreprise").innerHTML = `<h2>Mon entreprise</h2>${entreprise ? `
        <strong>${e(entreprise.nom)}</strong>
        <p class="app-discret">${e(entreprise.adresse)}</p>
        ${service ? `<p class="app-discret">Service : ${e(service)}</p>` : ""}
        <details>
            <summary>Voir la fiche entreprise</summary>
            <p>Téléphone : ${e(entreprise.telephone)}</p>
            <p>Mes missions : ${e(missions ?? "pas encore renseignées")}</p>
        </details>` : vide("Pas encore renseignée")}`;

    document.getElementById("maitre").innerHTML = `<h2>Mon maître d'apprentissage</h2>${maitre ? `
        <strong>${e(nomComplet(maitre))}</strong>
        <p class="app-marque">${e(maitre.mail)}</p>
        <p class="app-discret">${e(maitre.telephone)}</p>
        <div class="app-ligne">
            ${lienMail(maitre.mail, "Envoyer un mail", "btn-primary")}
            ${maitre.telephone ? `<button type="button" class="btn btn-secondary btn-sm" data-action="copier"
                data-id="${e(maitre.telephone)}">Copier le n°</button>` : ""}
        </div>` : vide("Pas encore renseigné")}`;

    document.getElementById("tuteur").innerHTML = `<h2>Mon tuteur à l'IUT</h2>${tuteur ? `
        <strong>${e(nomComplet(tuteur))}</strong>
        <p class="app-marque">${e(tuteur.mail)}</p>
        ${lienMail(tuteur.mail, "Envoyer un mail")}` : vide("Pas encore attribué")}`;
}

function vide(texte) {
    return `<p class="app-discret">${texte}</p>`;
}

async function copier(numero) {
    await navigator.clipboard.writeText(numero);
    toast("succes", "Numéro copié", numero);
}

function afficherCalendrier(semaines) {
    // la semaine en cours est la dernière qui a déjà commencé
    const actuelle = semaines.findLast((semaine) => semaine.date <= aujourdhui());

    document.getElementById("semaines").innerHTML = semaines.map((semaine) => {
        const titre = `Semaine du ${dateFr(semaine.date)} : ${semaine.lieu}`;
        return `<span class="app-semaine ${semaine.lieu === "Entreprise" ? "app-semaine-entreprise" : ""}
            ${semaine === actuelle ? "app-semaine-actuelle" : ""}" role="img" title="${titre}" aria-label="${titre}"></span>`;
    }).join("") || vide("Le calendrier s'affiche quand les dates du contrat sont remplies.");

    document.getElementById("legende").innerHTML = semaines.length ? `
        ${statut("IUT", "bleu")} ${statut("Entreprise", "vert")}
        ${actuelle ? `<strong>Cette semaine : ${actuelle.lieu === "IUT" ? "à l'IUT" : "en entreprise"}</strong>` : ""}` : "";
}

function afficherDates({ jalons, soutenance }) {
    document.getElementById("dates").innerHTML = jalons.map((jalon) => `
        <tr>
            <td><strong>${e(jalon.libelle)}</strong></td>
            <td>${dateFr(jalon.debut)}</td>
            <td>${statut(etatDate(jalon.debut, jalon.fait))}</td>
        </tr>`).join("") + `
        <tr>
            <td><strong>Soutenance</strong></td>
            <td>${e(soutenanceFr(soutenance))}</td>
            <td><a class="btn btn-ghost btn-sm" data-link href="/apprentissage/planning">Planning</a></td>
        </tr>`;
}
