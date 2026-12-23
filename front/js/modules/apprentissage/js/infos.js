import {
    api, charger, dateFr, e, listeDocuments, montrerPage, ouvrirDocument, ouvrirPage, surClic, telechargerIcs,
} from "./commun.js";

export default async function infos() {
    if (!await ouvrirPage("infos")) return;

    const donnees = await charger(() => api.getDates(), () => api.getDocuments());
    if (!donnees) return;
    const [dates, documents] = donnees;

    document.getElementById("liste-dates").innerHTML = dates.map(({ libelle, debut, fin }) => `
        <dt>${e(libelle)}</dt>
        <dd class="app-marque">${dateFr(debut)}${fin ? ` → ${dateFr(fin)}` : ""}</dd>`).join("");

    const guide = documents.find((document) => document.titre.includes("NetYParéo"));
    const boutonGuide = document.getElementById("guide");
    boutonGuide.hidden = !guide;
    boutonGuide.dataset.id = guide?.id;

    // les documents de la promo (ceux à ton nom sont dans « Mon apprentissage » et « Mon profil »)
    document.getElementById("documents").innerHTML = listeDocuments(
        documents.filter((document) => document.concerne === null && document !== guide),
    );

    surClic(document.getElementById("app-contenu"), {
        aller: allerA,
        document: ouvrirDocument,
        agenda: () => telechargerIcs("dates-apprentissage.ics", dates.map((date) => ({ ...date, titre: date.libelle }))),
    });

    montrerPage();
}

function allerA(section, bouton) {
    document.querySelectorAll("#onglets button").forEach((onglet) => {
        onglet.classList.toggle("btn-secondary", onglet === bouton);
        onglet.classList.toggle("btn-ghost", onglet !== bouton);
    });
    document.getElementById(section).scrollIntoView({ behavior: "smooth", block: "center" });
}
