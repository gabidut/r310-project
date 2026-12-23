import {
    api, appeler, charger, contient, e, lienMail, montrerPage, nomComplet, optionsUniques, ouvrirPage, statut, surClic, toast,
} from "./commun.js";

const CLE_SAUVEGARDE = "apprentissage_offres_sauvegardees";
const NB_ENTREPRISES = 5;

let offres = [];
let entreprises = [];
let candidatures = [];
let ouverte = null; // offre dont la description est affichée
let teletravail = false;

export default async function recherche() {
    if (!await ouvrirPage("recherche")) return;

    const donnees = await charger(() => api.getOffres(), () => api.getEntreprises(), () => api.getCandidatures());
    if (!donnees) return;
    [offres, entreprises, candidatures] = donnees;
    ouverte = null;
    teletravail = false;

    document.getElementById("ville").innerHTML = `<option value="">Toutes</option>${optionsUniques(offres.map((offre) => offre.ville))}`;
    document.getElementById("domaine").innerHTML = `<option value="">Tous</option>${optionsUniques(offres.map((offre) => offre.domaine))}`;

    const filtres = document.getElementById("filtres");
    filtres.addEventListener("input", afficherOffres);
    filtres.addEventListener("submit", (evenement) => {
        evenement.preventDefault();
        afficherOffres();
    });

    surClic(document.getElementById("app-contenu"), {
        domaine: choisirDomaine,
        teletravail: choisirTeletravail,
        voir: voirOffre,
        postuler,
        sauvegarder,
        contact: afficherContact,
        toutes: () => afficherEntreprises(entreprises.length),
    });

    afficherOffres();
    afficherEntreprises(NB_ENTREPRISES);
    montrerPage();
}

// ---------------------------------------------------------------- offres

function afficherOffres() {
    const texte = document.getElementById("texte").value;
    const ville = document.getElementById("ville").value;
    const domaine = document.getElementById("domaine").value;

    const trouvees = offres.filter((offre) => contient(`${offre.titre} ${offre.entreprise} ${offre.technos} ${offre.ville}`, texte)
        && (!ville || offre.ville === ville)
        && (!domaine || offre.domaine === domaine)
        && (!teletravail || offre.teletravail));

    const domaines = [...new Set(offres.map((offre) => offre.domaine))].sort();
    document.getElementById("tags").innerHTML = domaines.map((nom) => tag("domaine", nom, nom === domaine)).join("")
        + tag("teletravail", "Télétravail possible", teletravail);

    document.getElementById("nombre").textContent = `${trouvees.length} offre${trouvees.length > 1 ? "s" : ""}`;
    document.getElementById("offres").innerHTML = trouvees.map(carteOffre).join("")
        || "<p class=\"app-discret\">Aucune offre ne correspond à ta recherche.</p>";
}

function tag(action, texte, actif) {
    return `<button type="button" class="btn ${actif ? "btn-primary" : "btn-tertiary"} btn-sm"
        aria-pressed="${actif}" data-action="${action}" data-id="${e(texte)}">${e(texte)}</button>`;
}

function carteOffre(offre) {
    const candidature = candidatures.find((ligne) => ligne.offreId === offre.id);
    const sauvegardee = lireSauvegardes().includes(offre.id);
    const bouton = (action, classe, texte, id = offre.id) =>
        `<button type="button" class="btn ${classe} btn-sm" data-action="${action}" data-id="${e(id)}">${texte}</button>`;

    return `
        <article class="app-carte">
            <h2>${e(offre.titre)}</h2>
            <p class="app-discret">${e(offre.entreprise)} · ${e(offre.ville)}</p>
            <p class="app-discret">${e(offre.technos)} · publiée ${ilYA(offre.date)}</p>
            ${ouverte === offre.id ? `<p>${e(offre.description)}</p>` : ""}
            <div class="app-ligne">
                ${bouton("voir", "btn-primary", ouverte === offre.id ? "Fermer l'offre" : "Voir l'offre")}
                ${bouton("contact", "btn-secondary", "Contact entreprise", offre.entrepriseId)}
                ${bouton("sauvegarder", "btn-ghost", sauvegardee ? "★ Sauvegardée" : "Sauvegarder")}
                ${candidature ? `<span>Ma candidature : ${statut(candidature.statut)}</span>` : ""}
                ${ouverte === offre.id && !candidature ? bouton("postuler", "btn-secondary", "Postuler avec mon profil") : ""}
            </div>
        </article>`;
}

function ilYA(date) {
    const jours = Math.max(0, Math.floor((Date.now() - new Date(date)) / 86400000));
    if (jours === 0) return "aujourd'hui";
    if (jours < 7) return `il y a ${jours} jour${jours > 1 ? "s" : ""}`;
    const semaines = Math.floor(jours / 7);
    return `il y a ${semaines} semaine${semaines > 1 ? "s" : ""}`;
}

function choisirDomaine(domaine) {
    const liste = document.getElementById("domaine");
    liste.value = liste.value === domaine ? "" : domaine;
    afficherOffres();
}

function choisirTeletravail() {
    teletravail = !teletravail;
    afficherOffres();
}

function voirOffre(id) {
    ouverte = ouverte === id ? null : id;
    afficherOffres();
}

async function postuler(id, bouton) {
    bouton.disabled = true;
    const { ok, data } = await appeler(() => api.postuler(id));
    if (ok) {
        candidatures.push(data);
        toast("succes", "Candidature envoyée", "L'entreprise voit ton nom, ta promo et ton CV.");
    }
    afficherOffres();
}

// les offres sauvegardées restent dans le navigateur
function lireSauvegardes() {
    return JSON.parse(localStorage.getItem(CLE_SAUVEGARDE) ?? "[]");
}

function sauvegarder(id) {
    const ids = lireSauvegardes();
    const nouveaux = ids.includes(id) ? ids.filter((autre) => autre !== id) : [...ids, id];
    localStorage.setItem(CLE_SAUVEGARDE, JSON.stringify(nouveaux));
    afficherOffres();
}

// ---------------------------------------------------------------- entreprises

function afficherEntreprises(nombre) {
    document.getElementById("entreprises").innerHTML = entreprises.slice(0, nombre).map((entreprise) => `
        <li>
            <div>
                <strong>${e(entreprise.nom)}</strong>
                <p class="app-discret">${e(entreprise.ville)} · ${entreprise.apprentis} apprenti${entreprise.apprentis > 1 ? "s" : ""}</p>
            </div>
            <button type="button" class="btn btn-ghost btn-sm" data-action="contact" data-id="${e(entreprise.id)}">Fiche</button>
        </li>`).join("");
    document.getElementById("toutes").hidden = nombre >= entreprises.length;
}

function afficherContact(id) {
    const { nom, adresse, telephone, contact } = entreprises.find((entreprise) => entreprise.id === id);
    const carte = document.getElementById("contact");

    carte.innerHTML = `
        <h2>Contact — ${e(nom)}</h2>
        ${contact ? `<strong>${e(nomComplet(contact))}</strong><p class="app-marque">${e(contact.mail)}</p>` : ""}
        <p class="app-discret">${e(adresse)}</p>
        <p class="app-discret">${e(telephone)}</p>
        ${contact ? lienMail(contact.mail, "Envoyer un mail", "btn-primary") : ""}`;
    carte.hidden = false;
    carte.scrollIntoView({ behavior: "smooth", block: "nearest" });
}
