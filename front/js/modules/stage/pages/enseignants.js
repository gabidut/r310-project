// Liste des enseignants qui suivent un stagiaire (ST-188).
import {
    apiHelper, loadStyles, chargerProfil, entete, esc, formatDate, nomComplet, libelleRole,
    messageErreur, afficherAccesRefuse,
} from "../common.js";

loadStyles();
const racine = document.getElementById("stage-root");
const AUTORISES = ["administrateur", "secretaire", "responsable_stage", "enseignant"];

/** "Éléonore" -> "eleonore" : la recherche ignore les accents et la casse. */
const normaliser = (texte) => String(texte ?? "").normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();

const pluriel = (n, mot) => `${n} ${mot}${n > 1 ? "s" : ""}`;

/** "12 avril – 2 juillet 2027" (l'année n'est répétée que si elle change). */
function periode(debut, fin) {
    let du = formatDate(debut);
    if (String(debut).slice(0, 4) === String(fin).slice(0, 4)) du = du.replace(/ \d{4}$/, "");
    return `${du} – ${formatDate(fin)}`;
}

/** Vrai si tous les mots cherchés sont dans le nom de l'enseignant ou d'un même stagiaire. */
function correspond(enseignant, recherche) {
    const mots = normaliser(recherche).split(/\s+/).filter(Boolean);
    return [enseignant, ...enseignant.stagiaires].some((personne) => {
        const nom = normaliser(nomComplet(personne));
        return mots.every((mot) => nom.includes(mot));
    });
}

function carte(t) {
    const stagiaires = t.stagiaires.map((s) => `
        <li>
            <p class="stage-ens-stagiaire">${esc(nomComplet(s))} · ${esc(s.entreprise)}</p>
            <p>${esc(periode(s.dateDebut, s.dateFin))}</p>
        </li>`).join("");

    return `
        <article class="stage-card stage-ens">
            <div>
                <h3>${esc(nomComplet(t))}</h3>
                <p>${esc(t.email)}</p>
            </div>
            <div>
                <p class="stage-ens-libelle">${t.stagiaires.length > 1 ? "Stagiaires suivis" : "Stagiaire suivi"}</p>
                <ul>${stagiaires}</ul>
            </div>
        </article>`;
}

function afficherListe(enseignants) {
    const nbStagiaires = enseignants.reduce((total, t) => total + t.stagiaires.length, 0);
    document.getElementById("ens-compte").textContent = enseignants.length
        ? `${pluriel(enseignants.length, "enseignant")} · ${pluriel(nbStagiaires, "stagiaire")} ${nbStagiaires > 1 ? "accompagnés" : "accompagné"}`
        : "Aucun enseignant trouvé";
    document.getElementById("ens-liste").innerHTML = enseignants.map(carte).join("");
}

try {
    const profil = await chargerProfil();
    if (!profil) {
        afficherAccesRefuse(racine, "Connectez-vous pour consulter la liste des enseignants.");
    } else if (!AUTORISES.some((p) => profil.profils.includes(p))) {
        afficherAccesRefuse(racine);
    } else {
        const enseignants = await apiHelper.get("stage/enseignants");
        const role = libelleRole(profil.profils);
        racine.innerHTML = `
            ${entete({ fil: ["Stages", role], role, titre: "Enseignants référents",
                sousTitre: "Consultez les enseignants qui accompagnent les stagiaires." })}
            <form id="ens-recherche" class="stage-ens-filtres">
                <div class="stage-field"><label for="ens-q">Enseignant ou étudiant</label>
                    <input id="ens-q" name="q" type="search" maxlength="64" placeholder="Nom, prénom…"></div>
                <button type="submit" class="btn btn-primary btn-md">Rechercher</button>
            </form>
            <h2 id="ens-compte" class="stage-section-title" aria-live="polite"></h2>
            <div id="ens-liste"></div>
            <p class="stage-footer">Liste accessible aux enseignants et au personnel de gestion des stages.</p>
            <p class="stage-footer">ST-188 · Gestion des stages</p>`;
        document.getElementById("ens-recherche").addEventListener("submit", (ev) => {
            ev.preventDefault();
            const recherche = new FormData(ev.target).get("q");
            afficherListe(enseignants.filter((t) => correspond(t, recherche)));
        });
        afficherListe(enseignants);
    }
} catch (e) {
    afficherAccesRefuse(racine, messageErreur(e));
}
