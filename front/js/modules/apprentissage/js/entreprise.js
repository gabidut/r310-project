import {
    api, appeler, aujourdhui, charger, dateFr, e, lienMail, listeDocuments, montrerPage, nomComplet, options,
    ouvrirDocument, ouvrirPage, preparerDialogue, soutenanceFr, statut, surClic, toast,
} from "./commun.js";

const NB_DOCUMENTS = 4;

let candidatures = [];

export default async function entreprise() {
    const vue = await ouvrirPage("entreprise");
    if (!vue) return;

    const donnees = await charger(
        () => api.getApprentis(), () => api.getContacts(), () => api.getDocuments(), () => api.getCandidatures(),
    );
    if (!donnees) return;
    const [apprentis, contacts, documents, recues] = donnees;
    candidatures = recues;

    // la liste n'a pas les jalons ni le calendrier, on charge chaque fiche
    const fiches = await charger(...apprentis.map((apprenti) => () => api.getApprenti(apprenti.id)));
    if (!fiches) return;

    document.getElementById("titre").textContent = `Bonjour ${vue.prenom}`;
    if (fiches.length) {
        document.getElementById("sous-titre").textContent = `Espace entreprise · ${fiches[0].entreprise.nom}`;
    }

    document.getElementById("apprentis").innerHTML = fiches.map(carteApprenti).join("")
        || "<section class=\"app-carte\"><h2>Mon apprenti</h2><p class=\"app-discret\">Aucun apprenti pour l'instant.</p></section>";
    document.getElementById("documents").innerHTML = listeDocuments(documents.slice(0, NB_DOCUMENTS));

    document.getElementById("contacts").innerHTML = [
        ...contacts.map((contact) => [contact.fonction, contact]),
        ...fiches.filter((fiche) => fiche.tuteur).map((fiche) => [`Tuteur de ${fiche.prenom}`, fiche.tuteur]),
    ].map(([titre, personne]) => `
        <dt>${e(titre)}</dt>
        <dd>${e(nomComplet(personne))}<br><a href="mailto:${e(personne.mail)}">${e(personne.mail)}</a></dd>`).join("");

    const dialogue = preparerDialogue("dialogue", signaler);
    surClic(document.getElementById("app-contenu"), {
        document: ouvrirDocument,
        repondre,
        absence: (id) => {
            document.getElementById("apprenti").innerHTML = options(fiches.map((fiche) => [fiche.id, nomComplet(fiche)]), id);
            document.getElementById("date").value = aujourdhui();
            dialogue.showModal();
        },
    });

    afficherCandidatures();
    montrerPage();
}

function carteApprenti(fiche) {
    const semaine = fiche.semaines.findLast((ligne) => ligne.date <= aujourdhui());
    const lieu = semaine && aujourdhui() <= fiche.dateFin ? semaine.lieu : null;

    return `
        <section class="app-carte">
            <h2>Mon apprenti</h2>
            <strong>${e(nomComplet(fiche))}</strong>
            <p class="app-discret">${e(fiche.promo)} Informatique · tuteur IUT : ${e(nomComplet(fiche.tuteur))}</p>
            ${lieu ? statut(lieu === "IUT" ? "À l'IUT cette semaine" : "En entreprise cette semaine", lieu === "IUT" ? "bleu" : "vert") : ""}
            <div class="app-ligne">
                ${lienMail(fiche.mail, `Contacter ${fiche.prenom}`, "btn-primary")}
                <a class="btn btn-secondary btn-sm" data-link
                    href="/apprentissage/evaluation?apprenti=${encodeURIComponent(fiche.id)}">Évaluer mon apprenti</a>
                <button type="button" class="btn btn-tertiary btn-sm" data-action="absence" data-id="${e(fiche.id)}">Signaler une absence</button>
            </div>
        </section>
        <section class="app-carte">
            <h2>Dates à retenir</h2>
            <dl class="app-infos">
                <dt>Calendrier d'alternance</dt><dd>IUT ${fiche.rythme} sem. / entreprise ${fiche.rythme} sem.</dd>
                ${fiche.jalons.map((jalon) => `<dt>${e(jalon.libelle)}</dt><dd>${dateFr(jalon.debut)}</dd>`).join("")}
                <dt>Soutenance de ${e(fiche.prenom)}</dt><dd>${e(soutenanceFr(fiche.soutenance))}</dd>
            </dl>
            <a class="btn btn-ghost btn-sm" data-link href="/apprentissage/planning">Voir le planning</a>
        </section>`;
}

async function signaler(donnees) {
    const { ok } = await appeler(() => api.ajouterAbsence(donnees));
    if (ok) {
        toast("succes", "Absence signalée", "Le secrétariat la voit dans son suivi.");
    }
    return ok;
}

// ---------------------------------------------------------------- candidatures

function afficherCandidatures() {
    document.getElementById("candidatures").innerHTML = candidatures.map((candidature) => `
        <tr>
            <td><strong>${e(nomComplet(candidature.etudiant))}</strong></td>
            <td>${e(candidature.etudiant.promo)} Informatique</td>
            <td>${e(candidature.offre)}</td>
            <td>${dateFr(candidature.date)}</td>
            <td>${candidature.cvId ? `<button type="button" class="btn btn-ghost btn-sm" data-action="document"
                data-id="${e(candidature.cvId)}">CV.pdf</button>` : "—"}</td>
            <td>${statut(candidature.statut)}</td>
            <td><div class="app-ligne">${reponses(candidature)}</div></td>
        </tr>`).join("") || "<tr><td colspan=\"7\" class=\"app-vide\">Aucune candidature</td></tr>";
}

function reponses({ id, statut: actuel }) {
    const bouton = (nouveau, classe, texte) => `
        <button type="button" class="btn ${classe} btn-sm" data-action="repondre" data-id="${e(id)}"
            data-statut="${nouveau}">${texte}</button>`;

    if (actuel === "Acceptée" || actuel === "Refusée") return "";
    return (actuel === "Nouvelle" ? bouton("Entretien prévu", "btn-tertiary", "Entretien") : "")
        + bouton("Acceptée", "btn-primary", "Accepter")
        + bouton("Refusée", "btn-danger", "Refuser");
}

async function repondre(id, bouton) {
    const reponse = bouton.dataset.statut;
    if (reponse !== "Entretien prévu" && !window.confirm(`Candidature « ${reponse} » : confirmer ? L'étudiant est prévenu par mail.`)) {
        return;
    }

    const { ok, data } = await appeler(() => api.repondreCandidature(id, reponse));
    if (ok) {
        candidatures = candidatures.map((candidature) => (candidature.id === id ? data : candidature));
        afficherCandidatures();
        toast("succes", "Réponse envoyée", "L'étudiant est prévenu par mail.");
    }
}
