import {
    api, appeler, charger, contient, e, lirePdf, montrerPage, nomComplet, options, ouvrirDocument, ouvrirPage,
    statut, surClic, toast,
} from "./commun.js";

// catégorie : [nom, onglet, couleur]
const CATEGORIES = {
    administratif: ["Administratif", "Administratifs", "orange"],
    pedagogique: ["Pédagogique", "Pédagogiques", "bleu"],
    legal: ["Légal", "Légaux", "rouge"],
    modele: ["Modèle à remplir", "Modèles à remplir", "gris"],
};
const PUBLICS = { etudiant: "Étud.", entreprise: "Entr.", enseignant: "Ens." };

let liste = [];
let categorie = ""; // onglet choisi, vide = tous
let secretariat = false;
let aRemplacer = null; // identifiant du document à remplacer

export default async function documents() {
    const vue = await ouvrirPage("documents");
    if (!vue) return;
    secretariat = vue.profil === "secretariat";
    categorie = "";

    const donnees = await charger(() => api.getDocuments(), () => api.getApprentis());
    if (!donnees) return;
    [liste] = donnees;

    document.getElementById("texte").addEventListener("input", afficher);
    document.getElementById("remplacement").addEventListener("change", remplacer);
    surClic(document.getElementById("app-contenu"), {
        onglet: (nom) => {
            categorie = nom;
            afficher();
        },
        document: ouvrirDocument,
        remplacer: (id) => {
            aRemplacer = id;
            document.getElementById("remplacement").click();
        },
        supprimer,
    });

    const apprentis = donnees[1].map((apprenti) => [apprenti.id, nomComplet(apprenti)]);
    if (secretariat || apprentis.length) {
        document.getElementById("categorie").innerHTML = options(Object.entries(CATEGORIES).map(([cle, [nom]]) => [cle, nom]));
        document.getElementById("concerne").innerHTML = options(secretariat ? [["", "Toute la promo"], ...apprentis] : apprentis);
        document.getElementById("visible-entreprise").hidden = !secretariat;
        document.getElementById("aide-depot").hidden = secretariat;
        document.getElementById("depot").hidden = false;
        document.getElementById("depot").addEventListener("submit", publier);
    }

    afficher();
    montrerPage();
}

function afficher() {
    const texte = document.getElementById("texte").value;
    const onglets = [["", "Tous"], ...Object.entries(CATEGORIES).map(([cle, [, pluriel]]) => [cle, pluriel])];

    document.getElementById("onglets").innerHTML = onglets.map(([cle, nom]) => `
        <button type="button" class="btn ${cle === categorie ? "btn-secondary" : "btn-ghost"} btn-sm"
            data-action="onglet" data-id="${cle}">${nom}</button>`).join("");

    const trouves = liste.filter((document) => (!categorie || document.categorie === categorie)
        && contient(`${document.titre} ${document.concerne ?? ""}`, texte));

    document.getElementById("documents").innerHTML = trouves.map((document) => {
        const [nom, , couleur] = CATEGORIES[document.categorie];
        const bouton = (action, libelle) =>
            `<button type="button" class="btn btn-ghost btn-sm" data-action="${action}" data-id="${e(document.id)}">${libelle}</button>`;
        return `
            <tr>
                <td><strong>${e(document.titre)}</strong></td>
                <td>${statut(nom, couleur)}</td>
                <td>${e(document.concerne ?? "Toute la promo")}</td>
                <td>${document.visible.map((cle) => PUBLICS[cle]).join(" · ") || "Secrétariat"}</td>
                <td>
                    <div class="app-ligne">
                        ${bouton("document", "Télécharger")}
                        ${secretariat ? bouton("remplacer", "Remplacer") + bouton("supprimer", "Supprimer") : ""}
                    </div>
                </td>
            </tr>`;
    }).join("") || "<tr><td colspan=\"5\" class=\"app-vide\">Aucun document</td></tr>";
}

async function actualiser(message) {
    const { ok, data } = await appeler(() => api.getDocuments());
    if (ok) {
        liste = data;
        afficher();
        toast("succes", message);
    }
}

async function publier(evenement) {
    evenement.preventDefault();
    const formulaire = evenement.target;

    const fichier = await lirePdf(document.getElementById("fichier").files[0]);
    if (!fichier) return;

    const { ok } = await appeler(() => api.deposerDocument({
        titre: document.getElementById("titre").value,
        categorie: document.getElementById("categorie").value,
        apprentiId: document.getElementById("concerne").value,
        visible: new FormData(formulaire).getAll("visible"),
        ...fichier,
    }));
    if (ok) {
        formulaire.reset();
        actualiser("Document publié");
    }
}

async function remplacer({ target }) {
    const fichier = target.files.length ? await lirePdf(target.files[0]) : null;
    target.value = "";

    if (fichier && (await appeler(() => api.remplacerDocument(aRemplacer, fichier))).ok) {
        actualiser("Document remplacé");
    }
}

async function supprimer(id) {
    if (window.confirm("Supprimer ce document pour tout le monde ?") && (await appeler(() => api.supprimerDocument(id))).ok) {
        actualiser("Document supprimé");
    }
}
