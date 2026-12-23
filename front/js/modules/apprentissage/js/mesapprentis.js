import {
    api, appeler, charger, contient, dateFr, e, lienMail, listeDocuments, montrerPage, nomComplet, optionsUniques,
    ouvrirDocument, ouvrirPage, progression, surClic,
} from "./commun.js";
import { afficherJalons } from "./jalons.js";

let apprentis = [];
let choisi = null; // identifiant de l'apprenti dont la fiche est ouverte

export default async function mesApprentis() {
    if (!await ouvrirPage("mes-apprentis")) return;

    const donnees = await charger(() => api.getApprentis(), () => api.getDocuments());
    if (!donnees) return;
    apprentis = donnees[0];
    choisi = null;

    document.getElementById("sous-titre").textContent = apprentis.length
        ? `${apprentis.length} apprenti(s) attribué(s) comme tuteur.`
        : "Aucun apprenti ne t'est attribué pour l'instant.";
    document.getElementById("promo").innerHTML = `<option value="">Toutes</option>${optionsUniques(apprentis.map((apprenti) => apprenti.promo))}`;
    document.getElementById("documents").innerHTML = listeDocuments(donnees[1]);

    document.getElementById("filtres").addEventListener("input", afficherListe);
    surClic(document.getElementById("app-contenu"), { fiche: ouvrirFiche, document: ouvrirDocument });

    afficherListe();
    montrerPage();
}

function afficherListe() {
    const texte = document.getElementById("texte").value;
    const promo = document.getElementById("promo").value;
    const [min, max] = document.getElementById("avancement").value.split("-").map(Number);

    const trouves = apprentis.filter((apprenti) => contient(`${nomComplet(apprenti)} ${apprenti.entreprise?.nom ?? ""}`, texte)
        && (!promo || apprenti.promo === promo)
        && apprenti.avancement >= min && apprenti.avancement <= max);

    document.getElementById("apprentis").innerHTML = trouves.map((apprenti) => `
        <tr class="${apprenti.id === choisi ? "app-choisi" : ""}">
            <td><strong>${e(nomComplet(apprenti))}</strong></td>
            <td>${e(apprenti.promo)}</td>
            <td>${e(apprenti.entreprise?.nom ?? "—")}</td>
            <td>${e(nomComplet(apprenti.maitre))}</td>
            <td>${progression(apprenti.avancement)}</td>
            <td>${dateFr(apprenti.soutenance?.date)}</td>
            <td><button type="button" class="btn btn-ghost btn-sm" data-action="fiche" data-id="${e(apprenti.id)}">Fiche</button></td>
        </tr>`).join("") || "<tr><td colspan=\"7\" class=\"app-vide\">Aucun apprenti</td></tr>";
}

async function ouvrirFiche(id) {
    const { ok, data: fiche } = await appeler(() => api.getApprenti(id));
    if (!ok) return;

    choisi = id;
    apprentis = apprentis.map((apprenti) => (apprenti.id === id ? fiche : apprenti));
    afficherListe();

    const zone = document.getElementById("fiche");
    zone.innerHTML = `
        <h2>Fiche — ${e(nomComplet(fiche))}</h2>
        <p class="app-discret">${[fiche.promo, fiche.mail, fiche.telephone].filter(Boolean).map(e).join(" · ")}</p>
        <div class="app-ligne">
            ${fiche.maitre ? lienMail(fiche.maitre.mail, "Contacter l'entreprise") : ""}
            <a class="btn btn-primary btn-sm" data-link href="/apprentissage/evaluation?apprenti=${encodeURIComponent(id)}">Évaluer</a>
        </div>
        <div class="app-champs">
            <dl class="app-infos">
                <dt>Entreprise</dt><dd>${e(fiche.entreprise?.nom ?? "—")}</dd>
                <dt>Adresse</dt><dd>${e(fiche.entreprise?.adresse ?? "—")}</dd>
                <dt>Téléphone</dt><dd>${e(fiche.entreprise?.telephone ?? "—")}</dd>
                <dt>Maître d'app.</dt><dd>${e(nomComplet(fiche.maitre))}</dd>
                <dt>Missions</dt><dd>${e(fiche.missions ?? "—")}</dd>
                <dt>Avancement</dt><dd>${progression(fiche.avancement)}</dd>
            </dl>
            <div class="app-colonne" id="jalons"></div>
        </div>`;
    zone.hidden = false;

    afficherJalons(document.getElementById("jalons"), fiche, () => ouvrirFiche(id));
}
