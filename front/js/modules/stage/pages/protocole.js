import {
    apiHelper, loadStyles, chargerProfil, entete, esc, formatDate, formatTaille,
    extension, messageErreur, afficherAccesRefuse, telechargerDocument,
    chargerMonStage, libelleRole,
} from "../common.js";

loadStyles();
const racine = document.getElementById("stage-root");

const ETAPES = [
    {
        titre: "1. Avant le début du stage",
        lignes: [
            "Vérifier les informations de l’étudiant, le sujet et les dates du stage.",
            "Préparer la convention et identifier le tuteur en entreprise.",
        ],
    },
    {
        titre: "2. À l’arrivée du stagiaire",
        lignes: [
            "Présenter l’équipe, les missions et le lieu du stage.",
            "Partager les consignes de travail, de sécurité et de confidentialité.",
        ],
    },
    {
        titre: "3. Pendant le stage",
        lignes: [
            "Accompagner les missions et échanger avec le tuteur universitaire.",
            "Signaler au département tout changement de dates, de lieu ou de conditions.",
        ],
    },
    {
        titre: "4. À la fin du stage",
        lignes: [
            "Réaliser le bilan et consulter la fiche d’évaluation.",
            "Transmettre les documents de fin de stage au secrétariat.",
        ],
    },
];

let profils = [];
let protocoleDoc = null;
let secretariat = null;
let message = null; // { type: "ok" | "err", texte: string }

function carteProtocole() {
    if (!protocoleDoc) {
        return `
            <section class="stage-card stage-card-primary">
                <h2>Protocole de stage</h2>
                <p>Aucun document de protocole n’est encore disponible au téléchargement.</p>
            </section>`;
    }

    const ext = extension(protocoleDoc.nomFichier || "pdf").toUpperCase();
    const taille = formatTaille(protocoleDoc.taille);
    const maj = protocoleDoc.dateDepot ? `Mis à jour le ${formatDate(protocoleDoc.dateDepot)}` : "";
    const meta = [ext, taille, maj].filter(Boolean).join(" · ");

    return `
        <section class="stage-card stage-card-primary">
            <h2>${esc(protocoleDoc.titre || "Protocole de stage")}</h2>
            ${protocoleDoc.description ? `<p>${esc(protocoleDoc.description)}</p>` : ""}
            ${meta ? `<p>${esc(meta)}</p>` : ""}
            <div class="stage-actions">
                <button type="button" id="proto-dl" class="btn btn-secondary btn-md">Télécharger le ${esc(ext)}</button>
            </div>
        </section>`;
}

function carteSecretariat() {
    const nom = secretariat?.nom || "Secrétariat du département Informatique";
    const email = secretariat?.email || "stages@univ.exemple.fr";
    const tel = secretariat?.telephone || "02 40 00 00 10";

    return `
        <section class="stage-card">
            <h2>Une question sur le protocole ?</h2>
            <p>${esc(nom)}</p>
            <p>${esc(email)}${tel ? `<br>${esc(tel)}` : ""}</p>
            ${email ? `<div class="stage-actions"><a href="mailto:${esc(email)}" class="btn btn-secondary btn-md">Contacter le secrétariat</a></div>` : ""}
        </section>`;
}

function afficher() {
    const role = libelleRole(profils);

    racine.innerHTML = `
        ${entete({
            fil: ["Stages", role],
            role,
            titre: "Protocole de stage",
            sousTitre: "Consultez les étapes et les documents utiles à l’accueil du stagiaire.",
        })}
        ${message ? `<div class="stage-msg stage-msg-${message.type}">${esc(message.texte)}</div>` : ""}
        ${carteProtocole()}
        <h2 class="stage-section-title">Les étapes d’accueil et de suivi</h2>
        ${ETAPES.map((e) => `
            <article class="stage-card">
                <h2>${esc(e.titre)}</h2>
                ${e.lignes.map((l) => `<p>${esc(l)}</p>`).join("")}
            </article>`).join("")}
        ${carteSecretariat()}
        <p class="stage-footer">ST-192 · Gestion des stages</p>`;

    brancher();
}

function brancher() {
    const btn = document.getElementById("proto-dl");
    if (!btn || !protocoleDoc) return;

    btn.addEventListener("click", async () => {
        btn.disabled = true;
        try {
            await telechargerDocument(protocoleDoc.id);
        } catch (e) {
            message = { type: "err", texte: messageErreur(e) };
            afficher();
        } finally {
            btn.disabled = false;
        }
    });
}

try {
    const profil = await chargerProfil();
    profils = profil?.profils ?? [];

    if (!profil) {
        afficherAccesRefuse(racine, "Connectez-vous pour accéder au protocole de stage.");
    } else if (!profils.length) {
        afficherAccesRefuse(racine);
    } else {
        const [docsRes, monRes] = await Promise.allSettled([
            apiHelper.get("stage/documents"),
            chargerMonStage(),
        ]);

        if (docsRes.status === "fulfilled" && Array.isArray(docsRes.value)) {
            protocoleDoc = docsRes.value.find((d) => d.type === "protocole") ?? null;
        }
        if (monRes.status === "fulfilled") {
            secretariat = monRes.value?.secretariat ?? null;
        }

        afficher();
    }
} catch (e) {
    afficherAccesRefuse(racine, messageErreur(e));
}
