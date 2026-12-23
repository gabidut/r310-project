import {
    api, charger, dateFr, e, etatDate, heureFr, manquesProfil, montrerPage, nomComplet, ouvrirPage, statut,
} from "./commun.js";

const ACCES = {
    etudiant: [
        ["infos", "Infos & procédure", "Étapes, dates et règles du contrat."],
        ["recherche", "Trouver un apprentissage", "Offres et contacts des entreprises."],
        ["profil", "Mon profil", "Complète tes infos et dépose ton CV."],
        ["planning", "Planning des soutenances", "Dates, heures et salles."],
    ],
    apprenti: [
        ["infos", "Infos & dates", "Étapes, dates et règles du contrat."],
        ["mon-apprentissage", "Mon apprentissage", "Entreprise, maître d'apprentissage, calendrier."],
        ["profil", "Mon profil", "Complète tes infos et dépose ton CV."],
        ["planning", "Planning des soutenances", "Dates, heures et salles."],
    ],
};

export default async function accueil() {
    const vue = await ouvrirPage("accueil");
    if (!vue) return;

    const donnees = await charger(
        () => api.getProfil(), () => api.getDates(), () => api.getCandidatures(), () => api.getDocuments(),
    );
    if (!donnees) return;
    const [fiche, dates, candidatures, documents] = donnees;
    const apprenti = vue.profil === "apprenti";

    document.getElementById("titre").textContent = `Bonjour ${vue.prenom}`;
    document.getElementById("situation").innerHTML = apprenti
        ? situation(fiche.entreprise ? `En apprentissage · ${fiche.entreprise.nom}` : "En apprentissage",
            statut(fiche.statut ?? "En apprentissage"), "mon-apprentissage", "Mon apprentissage")
        : situation("En recherche d'apprentissage",
            statut(`${candidatures.length} candidature(s) envoyée(s)`, "orange"), "profil", "Mettre à jour");

    const etapes = apprenti ? etapesApprenti(fiche) : etapesEtudiant(dates, manquesProfil(fiche, documents));
    document.getElementById("etapes").innerHTML = etapes.map(([titre, etat, texte]) => `
        <section class="app-carte">
            <h3>${e(titre)}</h3>
            ${statut(etat, etat === "En cours" ? "orange" : undefined)}
            <p class="app-discret">${e(texte)}</p>
        </section>`).join("");

    document.getElementById("acces").innerHTML = ACCES[vue.profil].map(([ecran, titre, texte]) => `
        <section class="app-carte">
            <h3>${titre}</h3>
            <p class="app-discret">${texte}</p>
            <a class="btn btn-primary btn-sm" data-link href="/apprentissage/${ecran}">Ouvrir</a>
        </section>`).join("");

    montrerPage();
}

function situation(titre, etat, ecran, bouton) {
    return `
        <strong>${e(titre)}</strong> ${etat}
        <a class="btn btn-secondary btn-sm" data-link href="/apprentissage/${ecran}">${bouton}</a>`;
}

function etapesApprenti(fiche) {
    const etapes = fiche.jalons.map((jalon) => [jalon.libelle, etatDate(jalon.debut, jalon.fait), dateFr(jalon.debut)]);
    const { soutenance, tuteur } = fiche;

    if (soutenance) {
        etapes.push(["Soutenance", etatDate(soutenance.date.slice(0, 10)),
            `${dateFr(soutenance.date)} · ${heureFr(soutenance.date)} · ${soutenance.salle}`]);
    }
    if (etapes.length === 0) {
        etapes.push(["Suivi avec ton tuteur", "À venir", tuteur ? nomComplet(tuteur) : "Pas encore de tuteur"]);
    }

    return etapes;
}

function etapesEtudiant(dates, manques) {
    const avant = (mot) => {
        const date = dates.find((ligne) => ligne.libelle.includes(mot));
        return [date ? etatDate(date.debut) : "À venir", date ? `avant le ${dateFr(date.fin ?? date.debut)}` : ""];
    };

    return [
        ["Profil complété", manques.length ? "En cours" : "Fait", manques.length ? `Il manque : ${manques.join(", ")}` : "Tout est rempli"],
        ["Trouver une entreprise", "En cours", avant("accord")[1]],
        ["Dossier NetYParéo", ...avant("NetYParéo")],
        ["Signature du contrat", ...avant("Signature")],
    ];
}
