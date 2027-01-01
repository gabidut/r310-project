import { loadStyles, chargerProfil, entete, esc, afficherAccesRefuse, messageErreur } from "../common.js";

loadStyles();
const racine = document.getElementById("stage-root");

const LIBELLE_PROFIL = {
    administrateur: "Administrateur",
    secretaire: "Secrétaire",
    responsable_stage: "Responsable de stage",
    enseignant: "Enseignant",
    etudiant: "Étudiant",
    representant_entreprise: "Entreprise",
};

const TOUS = ["administrateur", "secretaire", "responsable_stage", "enseignant", "etudiant", "representant_entreprise"];
const GESTION = ["administrateur", "secretaire", "responsable_stage"];

// Une carte par page ; "profils" = ceux qui la voient (mêmes règles que le back).
const CARTES = [
    { titre: "Calendrier de stage", texte: "Consultez les dates clés de la période de stage.", bouton: "Accéder au calendrier", href: "/stage-calendrier", profils: TOUS },
    { titre: "Protocole", texte: "Les règles et étapes à suivre pour avoir un stage.", bouton: "Accéder au protocole", href: "/stage-protocole", profils: TOUS },
    { titre: "Fiche d'évaluation", texte: "Consultez la fiche d'évaluation.", bouton: "Accéder à la fiche", href: "/stage-evaluation", profils: ["administrateur", "secretaire", "responsable_stage", "enseignant", "representant_entreprise"] },
    { titre: "Infos générales", texte: "Toutes les informations utiles sur le déroulement du stage.", bouton: "Accéder aux infos", href: "/stage-infos", profils: TOUS },
    { titre: "Liste Entreprises", texte: "Consultez la liste des entreprises.", bouton: "Accéder à la liste", href: "/stage-entreprises", profils: ["administrateur", "secretaire", "responsable_stage", "enseignant", "etudiant"] },
    { titre: "Planning Soutenance", texte: "Consultez le planning de soutenance.", bouton: "Accéder au planning", href: "/stage-soutenances", profils: ["administrateur", "secretaire", "responsable_stage", "enseignant", "etudiant"] },
    { titre: "Liste enseignant", texte: "La liste des enseignants qui suivent un stagiaire cette année.", bouton: "Accéder au fichier", href: "/stage-enseignants", profils: ["administrateur", "secretaire", "responsable_stage", "enseignant"] },
    // Cartes absentes de la maquette mais nécessaires à la secrétaire (ST-185/186/187).
    { titre: "Registre des stages", texte: "Complétez les informations des stages et exportez le registre.", bouton: "Accéder au registre", href: "/stage-registre", profils: GESTION },
    { titre: "Documents de stage", texte: "Centralisez les documents de chaque dossier.", bouton: "Accéder aux documents", href: "/stage-documents", profils: GESTION },
];

try {
    const profil = await chargerProfil();
    if (!profil) {
        afficherAccesRefuse(racine, "Connectez-vous pour accéder à la gestion des stages.");
    } else if (!profil.profils.length) {
        afficherAccesRefuse(racine);
    } else {
        const cartes = CARTES.filter((c) => c.profils.some((p) => profil.profils.includes(p)));
        const libelle = profil.profils.map((p) => LIBELLE_PROFIL[p]).filter(Boolean).join(", ");

        racine.innerHTML = `
            <h1 class="stage-title">Gestion des stages</h1>
            <p class="stage-subtitle">Statut ${esc(libelle)} identifié</p>
            <div class="stage-hub">
                ${cartes.map((c) => `
                    <section class="stage-card stage-hub-card">
                        <div><h2>${esc(c.titre)}</h2><p>${esc(c.texte)}</p></div>
                        <a href="${esc(c.href)}" data-link class="btn btn-primary btn-md">${esc(c.bouton)}</a>
                    </section>`).join("")}
            </div>`;
    }
} catch (e) {
    afficherAccesRefuse(racine, messageErreur(e));
}
