import apiHelper from "../../../api/index.js";

export const api = apiHelper.apprentissage;

// menu de chaque vue : [écran, texte]
const MENUS = {
    etudiant: ["Étudiant", [
        ["accueil", "Accueil"],
        ["infos", "Infos & procédure"],
        ["recherche", "Trouver un apprentissage"],
        ["profil", "Mon profil"],
        ["planning", "Planning des soutenances"],
    ]],
    apprenti: ["Étudiant apprenti", [
        ["accueil", "Accueil"],
        ["mon-apprentissage", "Mon apprentissage"],
        ["infos", "Infos & dates"],
        ["profil", "Mon profil"],
        ["planning", "Planning des soutenances"],
    ]],
    enseignant: ["Enseignant tuteur", [
        ["mes-apprentis", "Mes apprentis"],
        ["evaluation", "Évaluer une soutenance"],
        ["planning", "Planning des soutenances"],
    ]],
    secretariat: ["Secrétariat", [
        ["gestion", "Gestion des apprentis"],
        ["absences", "Suivi des absences"],
        ["documents", "Documents"],
        ["planning", "Planning des soutenances"],
    ]],
    entreprise: ["Entreprise", [
        ["entreprise", "Mon espace"],
        ["evaluation", "Évaluer mon apprenti"],
        ["documents", "Documents"],
        ["planning", "Planning des soutenances"],
    ]],
};

const COULEURS = {
    "En apprentissage": "vert",
    "Contrat en cours": "bleu",
    "En recherche": "orange",
    "Rupture de contrat": "rouge",
    "Nouvelle": "bleu",
    "Entretien prévu": "orange",
    "Acceptée": "vert",
    "Refusée": "gris",
    "Fait": "vert",
    "Bientôt": "orange",
    "Passé": "gris",
    "À venir": "gris",
};

const TAILLE_MAX = 2 * 1024 * 1024;

// ---------------------------------------------------------------- page

/**
 * À appeler au début de chaque page : vérifie l'accès et affiche le menu.
 * Retourne l'utilisateur ({ profil, id, nom, prenom }) ou null s'il est redirigé.
 */
export async function ouvrirPage(ecran) {
    const contenu = document.getElementById("app-contenu");
    const reponse = await apiHelper.safe(() => api.getVue());

    // l'utilisateur a déjà changé de page pendant le chargement
    const adresse = ecran ? `/apprentissage/${ecran}` : "/apprentissage";
    if (!contenu?.isConnected || window.location.pathname !== adresse) return null;
    if (reponse.status === 401) {
        window.router.navigateTo("/login");
        return null;
    }
    if (!reponse.ok) {
        document.getElementById("app").innerHTML = `<p class="app-vide">${e(reponse.errorMessage)}</p>`;
        return null;
    }

    const [vue, liens] = MENUS[reponse.data.profil];
    if (!liens.some(([cle]) => cle === ecran)) {
        // écran d'un autre profil : on va sur le premier du sien
        history.replaceState(null, "", `/apprentissage/${liens[0][0]}`);
        window.router.router();
        return null;
    }

    document.getElementById("app-menu").innerHTML = `
        <p class="app-menu-titre">Apprentissage</p>
        <p class="app-menu-vue">Vue : ${vue}</p>
        ${liens.map(([cle, texte]) => `
            <a href="/apprentissage/${cle}" data-link class="btn ${cle === ecran ? "btn-secondary" : "btn-ghost"}">${texte}</a>
        `).join("")}`;

    return reponse.data;
}

// affiche la page une fois les données chargées
export function montrerPage() {
    document.getElementById("app-contenu").hidden = false;
}

// lance une requête et affiche l'erreur s'il y en a une, retourne { ok, data }
export async function appeler(requete) {
    const reponse = await apiHelper.safe(requete);
    if (!reponse.ok) {
        toast("erreur", "Erreur", reponse.errorMessage);
    }
    return reponse;
}

// charge plusieurs données en même temps, retourne null s'il y a une erreur ou si la page a changé
export async function charger(...requetes) {
    const contenu = document.getElementById("app-contenu");
    const reponses = await Promise.all(requetes.map(appeler));
    return contenu.isConnected && reponses.every((reponse) => reponse.ok) ? reponses.map((reponse) => reponse.data) : null;
}

// relie les boutons data-action="nom" d'une zone à leurs fonctions : { nom: (id, bouton) => ... }
export function surClic(zone, actions) {
    zone.addEventListener("click", (evenement) => {
        const bouton = evenement.target.closest("[data-action]");
        if (bouton) {
            actions[bouton.dataset.action](bouton.dataset.id, bouton);
        }
    });
}

// relie le formulaire d'une fenêtre <dialog>, qui se ferme si valider(champs) retourne true
export function preparerDialogue(id, valider) {
    const dialogue = document.getElementById(id);
    const formulaire = dialogue.querySelector("form");

    dialogue.querySelector("[data-fermer]").addEventListener("click", () => dialogue.close());
    formulaire.addEventListener("submit", async (evenement) => {
        evenement.preventDefault();
        if (await valider(Object.fromEntries(new FormData(formulaire)))) {
            dialogue.close();
            formulaire.reset();
        }
    });

    return dialogue;
}

export function toast(type, titre, texte = "") {
    const icones = { succes: "check-lg", alerte: "exclamation-triangle", erreur: "x-octagon" };

    document.querySelector(".app-toast")?.remove();
    const zone = document.createElement("div");
    zone.className = `app-toast app-toast-${type}`;
    zone.setAttribute("role", "status");
    zone.innerHTML = `
        <i class="bi bi-${icones[type]}"></i>
        <div><strong>${e(titre)}</strong><p>${e(texte)}</p></div>
        <button type="button" aria-label="Fermer"><i class="bi bi-x-lg"></i></button>`;
    zone.querySelector("button").addEventListener("click", () => zone.remove());
    document.getElementById("app").append(zone);
    setTimeout(() => zone.remove(), 6000);
}

// ---------------------------------------------------------------- affichage

// échappe un texte avant de le mettre dans du HTML
export function e(texte) {
    const caracteres = { "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#39;" };
    return String(texte ?? "").replace(/[&<>"']/g, (caractere) => caracteres[caractere]);
}

export function statut(texte, couleur = COULEURS[texte] ?? "gris") {
    return `<span class="app-statut app-${couleur}">${e(texte)}</span>`;
}

export function progression(pourcentage) {
    return `<span class="app-progression"><progress max="100" value="${pourcentage}"></progress> ${pourcentage} %</span>`;
}

export function nomComplet(personne) {
    return personne ? `${personne.prenom} ${personne.nom}` : "—";
}

export function options(liste, valeur = "") {
    return liste.map(([cle, texte]) => `<option value="${e(cle)}" ${cle === valeur ? "selected" : ""}>${e(texte)}</option>`).join("");
}

// valeurs différentes d'une liste, triées, pour remplir un filtre
export function optionsUniques(valeurs) {
    return options([...new Set(valeurs.filter(Boolean))].sort().map((valeur) => [valeur, valeur]));
}

export function lienMail(mail, texte, classe = "btn-secondary") {
    return `<a class="btn ${classe} btn-sm" href="mailto:${e(mail)}">${e(texte)}</a>`;
}

export function contient(texte, recherche) {
    const simplifier = (valeur) => valeur.toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "");
    return simplifier(texte).includes(simplifier(recherche.trim()));
}

// ---------------------------------------------------------------- dates

// "2027-06-10" -> "10/06/2027"
export function dateFr(date) {
    return date ? date.slice(0, 10).split("-").reverse().join("/") : "—";
}

// "2027-06-10T10:00:00" -> "10h00"
export function heureFr(date) {
    return date.slice(11, 16).replace(":", "h");
}

export function soutenanceFr(soutenance) {
    return soutenance
        ? `${dateFr(soutenance.date)} · ${heureFr(soutenance.date)} · ${soutenance.salle}`
        : "Pas encore fixée";
}

export function aujourdhui() {
    return new Date().toLocaleDateString("sv"); // format AAAA-MM-JJ
}

export function etatDate(date, fait = false) {
    const jours = (new Date(date) - new Date(aujourdhui())) / 86400000;
    if (fait) return "Fait";
    if (jours < 0) return "Passé";
    return jours <= 30 ? "Bientôt" : "À venir";
}

// ---------------------------------------------------------------- fichiers

export function telecharger(nom, contenu, type) {
    const lien = document.createElement("a");
    lien.href = URL.createObjectURL(new Blob([contenu], { type }));
    lien.download = nom;
    lien.click();
    URL.revokeObjectURL(lien.href);
}

// evenements : [{ id, titre, debut, fin, lieu }], debut en AAAA-MM-JJ (journée) ou AAAA-MM-JJTHH:MM:SS
export function telechargerIcs(nom, evenements) {
    const compact = (date) => date.replace(/[-:]/g, "");
    const lendemain = (date) => {
        const jour = new Date(`${date}T12:00:00Z`);
        jour.setUTCDate(jour.getUTCDate() + 1);
        return jour.toISOString().slice(0, 10);
    };
    const echapper = (texte) => texte.replace(/[\\;,]/g, "\\$&");

    const lignes = evenements.flatMap(({ id, titre, debut, fin, lieu }) => [
        "BEGIN:VEVENT",
        `UID:${id}@apprentissage`,
        `DTSTAMP:${compact(new Date().toISOString()).slice(0, 15)}Z`,
        ...(debut.includes("T")
            ? [`DTSTART:${compact(debut)}`, "DURATION:PT1H"]
            : [`DTSTART;VALUE=DATE:${compact(debut)}`, `DTEND;VALUE=DATE:${compact(lendemain(fin ?? debut))}`]),
        `SUMMARY:${echapper(titre)}`,
        ...(lieu ? [`LOCATION:${echapper(lieu)}`] : []),
        "END:VEVENT",
    ]);

    const contenu = ["BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//Campus 3//Apprentissage//FR", ...lignes, "END:VCALENDAR", ""];
    telecharger(nom, contenu.join("\r\n"), "text/calendar");
}

export async function ouvrirDocument(id) {
    const { ok, data } = await appeler(() => api.getDocument(id));
    if (!ok) return;

    const octets = Uint8Array.from(atob(data.contenu), (caractere) => caractere.charCodeAt(0));
    telecharger(data.nomFichier, octets, "application/pdf");
}

// liste de documents avec un bouton « Télécharger » (data-action="document")
export function listeDocuments(documents) {
    return documents.map((document) => `
        <li>
            <strong>${e(document.titre)}</strong>
            <button type="button" class="btn btn-ghost btn-sm" data-action="document" data-id="${e(document.id)}">Télécharger</button>
        </li>`).join("") || "<li>Aucun document</li>";
}

// prépare un PDF pour l'API : { nomFichier, contenu en base64 }, ou null s'il n'est pas valide
export async function lirePdf(fichier) {
    if (fichier.type !== "application/pdf" || fichier.size > TAILLE_MAX) {
        toast("erreur", "Fichier refusé", "Il faut un PDF de 2 Mo maximum.");
        return null;
    }

    const url = await new Promise((resolve) => {
        const lecteur = new FileReader();
        lecteur.onload = () => resolve(lecteur.result);
        lecteur.readAsDataURL(fichier);
    });

    return { nomFichier: fichier.name, contenu: url.split(",")[1] };
}

// ---------------------------------------------------------------- profil étudiant

// ce qu'il manque dans le profil (5 éléments, donc 20 % chacun)
export function manquesProfil(fiche, documents) {
    const aDepose = (titre) => documents.some((doc) => doc.categorie === "candidature" && doc.titre === titre);

    return [
        ["téléphone", fiche.telephone],
        ["mobilité", fiche.mobilite.length],
        ["compétences", fiche.competences.length],
        ["CV", aDepose("CV")],
        ["lettre de motivation", aDepose("Lettre de motivation")],
    ].filter(([, rempli]) => !rempli).map(([nom]) => nom);
}
