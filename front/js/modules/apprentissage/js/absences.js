import {
    api, appeler, aujourdhui, charger, dateFr, e, montrerPage, nomComplet, options, optionsUniques, ouvrirPage,
    preparerDialogue, statut, surClic, toast,
} from "./commun.js";

// absences non justifiées à partir desquelles on affiche une alerte
const SEUIL_ALERTE = 3;

const JUSTIFIEE = {
    "Justifiee": ["Oui", "vert"],
    "Non justifiee": ["Non", "rouge"],
    "En attente": ["En attente", "orange"],
};

let absences = [];

export default async function suiviAbsences() {
    if (!await ouvrirPage("absences")) return;

    const donnees = await charger(() => api.getAbsences(), () => api.getApprentis());
    if (!donnees) return;
    absences = donnees[0];

    document.getElementById("promo").innerHTML = `<option value="">Toutes</option>${optionsUniques(donnees[1].map((apprenti) => apprenti.promo))}`;
    document.getElementById("apprenti").innerHTML = options(donnees[1].map((apprenti) => [apprenti.id, nomComplet(apprenti)]));

    document.getElementById("filtres").addEventListener("input", afficher);
    surClic(document.getElementById("app-contenu"), { relancer, justifier, prevenir });

    const dialogue = preparerDialogue("dialogue", ajouter);
    document.getElementById("saisir").addEventListener("click", () => {
        document.getElementById("date").value = aujourdhui();
        dialogue.showModal();
    });

    afficher();
    montrerPage();
}

function afficher() {
    const promo = document.getElementById("promo").value;
    const du = document.getElementById("du").value;
    const au = document.getElementById("au").value;

    const trouvees = absences.filter((absence) => (!promo || absence.apprenti.promo === promo)
        && (!du || absence.fin >= du)
        && (!au || absence.debut <= au));

    document.getElementById("absences").innerHTML = trouvees.map((absence) => {
        const dates = absence.debut === absence.fin ? dateFr(absence.debut) : `${dateFr(absence.debut)} → ${dateFr(absence.fin)}`;
        return `
            <tr>
                <td><strong>${e(nomComplet(absence.apprenti))}</strong></td>
                <td>${dates}</td>
                <td>${absence.creneau}</td>
                <td>${e(absence.lieu)}</td>
                <td>${statut(...JUSTIFIEE[absence.statut] ?? [absence.statut, "gris"])}</td>
                <td>${actions(absence)}</td>
            </tr>`;
    }).join("") || "<tr><td colspan=\"6\" class=\"app-vide\">Aucune absence</td></tr>";

    afficherAlertes();
    afficherMois();
}

function actions(absence) {
    if (absence.statut === "Justifiee") {
        return absence.justificatif ? `<span class="app-discret">${e(absence.justificatif)}</span>` : "";
    }
    return `
        <div class="app-ligne">
            <button type="button" class="btn btn-ghost btn-sm" data-action="relancer" data-id="${e(absence.id)}">Relancer</button>
            <button type="button" class="btn btn-ghost btn-sm" data-action="justifier" data-id="${e(absence.id)}">Justifier</button>
        </div>`;
}

function afficherAlertes() {
    const parApprenti = Map.groupBy(
        absences.filter((absence) => absence.statut === "Non justifiee"),
        (absence) => absence.apprenti.id,
    );

    document.getElementById("alertes").innerHTML = [...parApprenti.values()]
        .filter((liste) => liste.length >= SEUIL_ALERTE)
        .map((liste) => `
            <div class="app-carte">
                <div class="app-ligne">
                    <i class="bi bi-exclamation-triangle app-orange"></i>
                    <strong>${e(nomComplet(liste[0].apprenti))} : ${liste.length} absences</strong>
                    <span class="app-discret">Non justifiées depuis le ${dateFr(liste.at(-1).debut)}</span>
                    <button type="button" class="btn btn-danger btn-sm" data-action="prevenir"
                        data-id="${e(liste[0].apprenti.id)}">Prévenir l'entreprise et le tuteur</button>
                </div>
            </div>`).join("");
}

function afficherMois() {
    const duMois = absences.filter((absence) => absence.debut.startsWith(aujourdhui().slice(0, 7)));
    const compter = (nom) => duMois.filter((absence) => absence.statut === nom).length;

    document.getElementById("mois").innerHTML = `
        <dt>Absences</dt><dd>${duMois.length}</dd>
        <dt>Justifiées</dt><dd class="app-vert">${compter("Justifiee")}</dd>
        <dt>Non justifiées</dt><dd class="app-rouge">${compter("Non justifiee")}</dd>
        <dt>En attente</dt><dd class="app-orange">${compter("En attente")}</dd>`;
}

async function ajouter(donnees) {
    const { ok, data } = await appeler(() => api.ajouterAbsence(donnees));
    if (ok) {
        absences = [data, ...absences].sort((a, b) => b.debut.localeCompare(a.debut));
        afficher();
        toast("succes", "Absence enregistrée");
    }
    return ok;
}

async function relancer(id) {
    if ((await appeler(() => api.relancerAbsence(id))).ok) {
        toast("succes", "Relance envoyée", "L'apprenti est prévenu par mail.");
    }
}

async function justifier(id) {
    const { ok, data } = await appeler(() => api.modifierAbsence(id, "Justifiee"));
    if (ok) {
        absences = absences.map((absence) => (absence.id === id ? data : absence));
        afficher();
    }
}

async function prevenir(apprentiId) {
    if ((await appeler(() => api.alerterAbsences(apprentiId))).ok) {
        toast("succes", "Mail envoyé", "L'entreprise et le tuteur sont prévenus.");
    }
}
