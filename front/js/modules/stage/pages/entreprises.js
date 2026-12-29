// Liste des entreprises (ST-189).
import {
    apiHelper, loadStyles, chargerProfil, entete, esc, libelleRole, messageErreur, afficherAccesRefuse,
} from "../common.js";

loadStyles();
const racine = document.getElementById("stage-root");
const AUTORISES = ["administrateur", "secretaire", "responsable_stage", "enseignant", "etudiant"];

function carte(e) {
    const lieu = [e.codePostal, e.ville].filter(Boolean).join(" ");
    const lignes = [
        [[e.ville, e.secteur], "stage-ent-resume"],
        [[[e.adresse, lieu].filter(Boolean).join(", ")], ""],
        [[e.email, e.telephone], ""],
        [e.responsableStages ? [e.responsableStages, "Responsable des stages"] : [], "stage-ent-resp"],
    ].map(([valeurs, classe]) => {
        const texte = valeurs.filter(Boolean).join(" · ");
        return texte ? `<p class="${classe}">${esc(texte)}</p>` : "";
    }).join("");

    return `
        <article class="stage-card stage-ent">
            <h3>${esc(e.nom)}</h3>
            ${lignes}
            ${e.email ? `<a class="btn btn-secondary btn-md" href="mailto:${esc(encodeURIComponent(e.email).replace("%40", "@"))}">Contacter</a>` : ""}
        </article>`;
}

function afficherListe(entreprises) {
    const n = entreprises.length;
    document.getElementById("ent-compte").textContent =
        n === 0 ? "Aucune entreprise trouvée" : `${n} entreprise${n > 1 ? "s" : ""} partenaire${n > 1 ? "s" : ""}`;
    document.getElementById("ent-liste").innerHTML = n
        ? entreprises.map(carte).join("")
        : "<p>Modifiez le nom, le secteur ou la ville, puis relancez la recherche.</p>";
}

async function rechercher(ev) {
    ev?.preventDefault();
    const formulaire = document.getElementById("ent-recherche");
    const bouton = formulaire.querySelector("button");
    const erreur = document.getElementById("ent-erreur");
    const { q, ville } = Object.fromEntries(new FormData(formulaire));

    bouton.disabled = true;
    erreur.innerHTML = "";
    try {
        afficherListe(await apiHelper.get("stage/entreprises", { q: q.trim() || null, ville: ville || null }));
    } catch (e) {
        document.getElementById("ent-compte").textContent = "";
        document.getElementById("ent-liste").innerHTML = "";
        erreur.innerHTML = `<p class="stage-msg stage-msg-err">${esc(messageErreur(e))}</p>`;
    } finally {
        bouton.disabled = false;
    }
}

try {
    const profil = await chargerProfil();
    if (!profil) {
        afficherAccesRefuse(racine, "Connectez-vous pour consulter la liste des entreprises.");
    } else if (!AUTORISES.some((p) => profil.profils.includes(p))) {
        afficherAccesRefuse(racine);
    } else {
        const villes = await apiHelper.get("stage/entreprises/villes");
        const role = libelleRole(profil.profils);
        racine.innerHTML = `
            ${entete({ fil: ["Stages", role], role, titre: "Liste des entreprises",
                sousTitre: "Retrouvez les entreprises et leurs coordonnées pour votre recherche de stage." })}
            <form id="ent-recherche" class="stage-ent-filtres">
                <div class="stage-field"><label for="ent-q">Nom ou secteur</label>
                    <input id="ent-q" name="q" type="search" maxlength="64" placeholder="Entreprise, domaine…"></div>
                <div class="stage-field"><label for="ent-ville">Ville</label>
                    <select id="ent-ville" name="ville"><option value="">Toutes les villes</option>
                        ${villes.map((v) => `<option value="${esc(v)}">${esc(v)}</option>`).join("")}
                    </select></div>
                <button type="submit" class="btn btn-primary btn-md">Rechercher</button>
            </form>
            <div id="ent-erreur" role="alert"></div>
            <h2 id="ent-compte" class="stage-section-title" aria-live="polite"></h2>
            <div id="ent-liste"></div>
            <p class="stage-footer">Les coordonnées sont à votre disposition pour préparer vos candidatures.</p>
            <p class="stage-footer">ST-189 · Gestion des stages</p>`;
        document.getElementById("ent-recherche").addEventListener("submit", rechercher);
        await rechercher();
    }
} catch (e) {
    afficherAccesRefuse(racine, messageErreur(e));
}
