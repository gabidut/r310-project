import {
    loadStyles, chargerProfil, entete, esc, formatDate, messageErreur,
    afficherAccesRefuse, nomComplet, chargerMonStage, libelleRole,
} from "../common.js";

loadStyles();
const racine = document.getElementById("stage-root");

let profils = [];
let stages = [];
let indexStage = 0;
let secretariat = null;

function estEtudiantSeul() {
    return profils.includes("etudiant")
        && !profils.some((p) => ["administrateur", "secretaire", "responsable_stage", "enseignant", "representant_entreprise"].includes(p));
}

function cartePrincipale(s) {
    if (!s) {
        return `
            <section class="stage-card stage-card-primary">
                <h2>Aucun stage enregistré</h2>
                <p>Aucun stage n’est actuellement associé à votre compte.</p>
            </section>`;
    }

    const etu = s.etudiant ?? {};
    const titre = estEtudiantSeul() ? "Votre stage" : "Votre stagiaire";
    const sousLigne = [nomComplet(etu), etu.promotion || s.promotion].filter(Boolean).join(" · ");

    return `
        <section class="stage-card stage-card-primary">
            <h2>${esc(titre)}</h2>
            ${sousLigne ? `<p>${esc(sousLigne)}</p>` : ""}
            ${etu.email || etu.telephone ? `<p>${[etu.email, etu.telephone].filter(Boolean).map(esc).join("<br>")}</p>` : ""}
        </section>`;
}

function carteEnBref(s) {
    if (!s) return "";

    const periode = s.dateDebut && s.dateFin
        ? `${formatDate(s.dateDebut)} – ${formatDate(s.dateFin)}`
        : "";
    const lieu = s.lieu || [s.entreprise?.adresse, s.entreprise?.codePostal, s.entreprise?.ville].filter(Boolean).join(", ");
    const teletravail = typeof s.teletravail === "boolean"
        ? (s.teletravail ? "Oui · modalités définies dans la convention" : "Non")
        : (s.teletravail || "");

    const lignes = [
        ["Sujet", s.sujet],
        ["Période", periode],
        ["Entreprise", s.entreprise?.nom],
        ["Lieu", lieu],
        ["Télétravail", teletravail],
    ].filter(([, val]) => Boolean(val));

    return `
        <section class="stage-card">
            <h2>Le stage en bref</h2>
            ${lignes.map(([label, val]) => `<p>${esc(label)} : ${esc(val)}</p>`).join("") || "<p>Aucune information complémentaire renseignée.</p>"}
        </section>`;
}

function blocContact(libelle, personne) {
    if (!personne) return "";
    const nom = nomComplet(personne);
    const coords = [personne.email, personne.telephone].filter(Boolean).map(esc).join("<br>");
    return `
        ${nom ? `<p>${esc(libelle)} : ${esc(nom)}</p>` : ""}
        ${coords ? `<p>${coords}</p>` : ""}`;
}

function carteContacts(s) {
    const nomSec = secretariat?.nom || "Secrétariat du département";
    const emailSec = secretariat?.email || "stages@univ.exemple.fr";
    const telSec = secretariat?.telephone || "02 40 00 00 10";
    const coordsSec = [emailSec, telSec].filter(Boolean).join(" · ");

    return `
        <section class="stage-card">
            <h2>Vos contacts</h2>
            ${blocContact("Tuteur entreprise", s?.tuteurEntreprise)}
            ${blocContact("Tuteur universitaire", s?.tuteurUniversitaire)}
            <p>${esc(nomSec)}</p>
            ${coordsSec ? `<p>${esc(coordsSec)}</p>` : ""}
            ${emailSec ? `<div class="stage-actions"><a href="mailto:${esc(emailSec)}" class="btn btn-secondary btn-md">Contacter le secrétariat</a></div>` : ""}
        </section>`;
}

function carteRessources() {
    const ressources = [
        {
            titre: "Calendrier de stage",
            texte: "Période de stage, suivi et dates clés.",
            bouton: "Consulter le calendrier",
            lien: "/stage-calendrier",
        },
        {
            titre: "Protocole de stage",
            texte: "Étapes d’accueil et de suivi du stagiaire.",
            bouton: "Consulter le protocole",
            lien: "/stage-protocole",
        },
        {
            titre: "Fiche d’évaluation",
            texte: "Documents et grille d’évaluation du stagiaire.",
            bouton: "Consulter les documents",
            lien: "/stage-documents",
        },
    ];

    return `
        <h2 class="stage-section-title">Ressources utiles</h2>
        ${ressources.map((r) => `
            <article class="stage-card">
                <h2>${esc(r.titre)}</h2>
                <p>${esc(r.texte)}</p>
                <div class="stage-actions">
                    <a href="${r.lien}" data-link class="btn btn-secondary btn-md">${esc(r.bouton)}</a>
                </div>
            </article>`).join("")}`;
}

function afficher() {
    const role = libelleRole(profils);
    const stage = stages[indexStage] ?? null;

    racine.innerHTML = `
        ${entete({
            fil: ["Stages", role],
            role,
            titre: "Informations générales",
            sousTitre: "Retrouvez les informations pratiques et vos contacts universitaires.",
        })}
        ${stages.length > 1 ? `
            <div class="stage-field stage-select">
                <label for="infos-stage">Stagiaire</label>
                <select id="infos-stage">
                    ${stages.map((s, i) => `<option value="${i}" ${i === indexStage ? "selected" : ""}>${esc(nomComplet(s.etudiant))} · ${esc(s.entreprise?.nom ?? "")}</option>`).join("")}
                </select>
            </div>` : ""}
        ${cartePrincipale(stage)}
        ${carteEnBref(stage)}
        ${carteContacts(stage)}
        ${carteRessources()}
        <p class="stage-footer">Gestion des stages</p>`;

    brancher();
}

function brancher() {
    document.getElementById("infos-stage")?.addEventListener("change", (e) => {
        indexStage = Number(e.target.value);
        afficher();
    });
}

try {
    const profil = await chargerProfil();
    profils = profil?.profils ?? [];

    if (!profil) {
        afficherAccesRefuse(racine, "Connectez-vous pour accéder aux informations générales.");
    } else if (!profils.length) {
        afficherAccesRefuse(racine);
    } else {
        const mon = await chargerMonStage();
        stages = Array.isArray(mon?.stages) ? mon.stages : [];
        secretariat = mon?.secretariat ?? null;
        afficher();
    }
} catch (e) {
    afficherAccesRefuse(racine, messageErreur(e));
}
