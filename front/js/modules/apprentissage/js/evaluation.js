import {
    api, appeler, charger, e, montrerPage, nomComplet, options, ouvrirPage, soutenanceFr, statut, surClic, toast,
} from "./commun.js";

const TYPES = { iut: "Évaluation tuteur IUT", entreprise: "Évaluation entreprise" };

let apprentis = [];
let choisi = null; // apprenti évalué
let resultat = null; // réponse de l'API : criteres, monType, evaluations
let onglet = null; // "iut" ou "entreprise"

export default async function evaluation() {
    if (!await ouvrirPage("evaluation")) return;

    const donnees = await charger(() => api.getApprentis());
    if (!donnees) return;
    [apprentis] = donnees;

    const formulaire = document.getElementById("formulaire");
    if (apprentis.length === 0) {
        document.getElementById("sous-titre").textContent = "Aucun apprenti à évaluer pour l'instant.";
        formulaire.hidden = true;
        document.querySelector(".app-filtres").hidden = true;
        montrerPage();
        return;
    }

    const demande = new URLSearchParams(window.location.search).get("apprenti");
    const premier = apprentis.find((apprenti) => apprenti.id === demande) ?? apprentis[0];
    const liste = document.getElementById("apprenti");
    liste.innerHTML = options(apprentis.map((apprenti) => [apprenti.id, nomComplet(apprenti)]), premier.id);
    liste.addEventListener("change", () => chargerEvaluation(liste.value));

    surClic(document.getElementById("onglets"), { onglet: afficherOnglet });
    formulaire.addEventListener("input", afficherTotal);
    formulaire.addEventListener("submit", (evenement) => {
        evenement.preventDefault();
        if (window.confirm("Valider l'évaluation ? Elle ne sera plus modifiable.")) {
            enregistrer(true);
        }
    });
    document.getElementById("brouillon").addEventListener("click", () => enregistrer(false));

    if (await chargerEvaluation(premier.id)) {
        montrerPage();
    }
}

async function chargerEvaluation(id) {
    const donnees = await charger(() => api.getEvaluations(id));
    if (!donnees) return false;

    [resultat] = donnees;
    choisi = apprentis.find((apprenti) => apprenti.id === id);

    const jury = [
        choisi.tuteur && `${nomComplet(choisi.tuteur)} (IUT)`,
        choisi.maitre && `${nomComplet(choisi.maitre)} (entreprise)`,
    ].filter(Boolean).join(", ");
    document.getElementById("sous-titre").textContent =
        `${nomComplet(choisi)} · ${choisi.promo} · ${soutenanceFr(choisi.soutenance)} · Jury : ${jury}`;

    afficherOnglet(resultat.monType);
    return true;
}

function afficherOnglet(type) {
    onglet = type;
    const autre = resultat.monType === "iut" ? "entreprise" : "iut";
    const autreRemplie = Boolean(resultat.evaluations[autre]);

    document.getElementById("onglets").innerHTML = Object.entries(TYPES).map(([cle, texte]) => `
        <button type="button" class="btn ${cle === type ? "btn-secondary" : "btn-ghost"} btn-sm"
            data-action="onglet" data-id="${cle}">${texte}</button>`).join("")
        + statut(`${autre === "iut" ? "Tuteur IUT" : "Entreprise"} : ${autreRemplie ? "remplie" : "pas encore remplie"}`,
            autreRemplie ? "vert" : "gris");

    const donnees = resultat.evaluations[type];
    const mienne = type === resultat.monType;
    const modifiable = mienne && !donnees?.validee;

    document.getElementById("vide").hidden = mienne || Boolean(donnees);
    document.getElementById("formulaire").hidden = !mienne && !donnees;
    document.getElementById("boutons").hidden = !modifiable;

    document.getElementById("criteres").innerHTML = Object.entries(resultat.criteres).map(([numero, libelle]) => {
        const ligne = donnees?.notes[numero];
        return `
            <tr>
                <td><strong>${e(libelle)}</strong></td>
                <td>/ 5</td>
                <td><input class="form-control form-control-sm" type="number" min="0" max="5" step="0.5" required
                    aria-label="Note : ${e(libelle)}" data-note="${numero}" value="${ligne?.note ?? ""}"></td>
                <td><input class="form-control form-control-sm" maxlength="255"
                    aria-label="Commentaire : ${e(libelle)}" data-commentaire="${numero}" value="${e(ligne?.commentaire)}"></td>
            </tr>`;
    }).join("");
    document.getElementById("commentaire").value = donnees?.commentaire ?? "";

    document.querySelectorAll("#formulaire input, #formulaire textarea").forEach((champ) => {
        champ.disabled = !modifiable;
    });
    afficherTotal();
}

function afficherTotal() {
    const notes = [...document.querySelectorAll("[data-note]")].map((champ) => Number(champ.value));
    const total = notes.reduce((somme, note) => somme + note, 0);
    const maximum = notes.length * 5;
    const format = (nombre) => nombre.toLocaleString("fr-FR", { maximumFractionDigits: 1 });

    document.getElementById("total").textContent = `${format(total)} / ${maximum} · ${format(total * 20 / maximum)} / 20`;
}

async function enregistrer(valider) {
    const notes = {};
    document.querySelectorAll("[data-note]").forEach((champ) => {
        const numero = champ.dataset.note;
        notes[numero] = {
            note: champ.value === "" ? null : Number(champ.value),
            commentaire: document.querySelector(`[data-commentaire="${numero}"]`).value,
        };
    });

    const { ok, data } = await appeler(() => api.enregistrerEvaluation(choisi.id, {
        notes,
        commentaire: document.getElementById("commentaire").value,
        valider,
    }));
    if (ok) {
        resultat = data;
        afficherOnglet(onglet);
        toast("succes", valider ? "Évaluation validée" : "Brouillon enregistré");
    }
}
