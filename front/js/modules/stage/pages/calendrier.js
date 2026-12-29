import {
    apiHelper, loadStyles, chargerProfil, entete, esc, formatDate, formatHeure, messageErreur,
    afficherAccesRefuse, telecharger, dateLocale, versIso, nomComplet, chargerMonStage, libelleRole, carteStage,
} from "../common.js";

loadStyles();
const racine = document.getElementById("stage-root");

const MOIS = ["janvier", "février", "mars", "avril", "mai", "juin", "juillet", "août", "septembre", "octobre", "novembre", "décembre"];
const JOURS_COURTS = ["Lun.", "Mar.", "Mer.", "Jeu.", "Ven.", "Sam.", "Dim."];

let profils = [];
let stage = null; // stage affiché dans le bandeau vert (ou null)
let evenements = []; // [{date: "AAAA-MM-JJ", heure: "9 h 00"|"", titre, description}]
let promo = "";
let promos = [];
let entrees = []; // dates du calendrier de la promotion
let mois = null; // Date : 1er jour du mois affiché

const libelleMois = (d) => `${MOIS[d.getMonth()]} ${d.getFullYear()}`;

/** Événements de la promotion choisie (+ soutenance de l'étudiant). */
function evenementsAffiches() {
    const dates = entrees
        .filter((e) => !promo || e.promoId === promo)
        .map((e) => ({ date: e.date, heure: "", titre: e.libelle, description: e.description ?? "" }));
    return [...dates, ...evenements].sort((a, b) => a.date.localeCompare(b.date) || a.heure.localeCompare(b.heure));
}

function limitesMois() {
    const dates = evenementsAffiches().map((e) => dateLocale(e.date));
    if (stage) dates.push(dateLocale(stage.dateDebut), dateLocale(stage.dateFin));
    const valides = dates.filter(Boolean);
    if (!valides.length) { const n = new Date(); return [new Date(n.getFullYear(), n.getMonth(), 1), new Date(n.getFullYear(), n.getMonth(), 1)]; }
    const min = new Date(Math.min(...valides)), max = new Date(Math.max(...valides));
    return [new Date(min.getFullYear(), min.getMonth(), 1), new Date(max.getFullYear(), max.getMonth(), 1)];
}

function grille() {
    const debut = stage ? dateLocale(stage.dateDebut) : null;
    const fin = stage ? dateLocale(stage.dateFin) : null;
    const cles = new Set(evenementsAffiches().map((e) => e.date));
    const premier = new Date(mois.getFullYear(), mois.getMonth(), 1);
    const nbJours = new Date(mois.getFullYear(), mois.getMonth() + 1, 0).getDate();
    const decalage = (premier.getDay() + 6) % 7; // lundi = 0

    let cases = "";
    for (let i = 0; i < decalage; i++) cases += `<div class="stage-jour vide"></div>`;
    for (let n = 1; n <= nbJours; n++) {
        const d = new Date(mois.getFullYear(), mois.getMonth(), n);
        const iso = versIso(d);
        const ouvre = d.getDay() !== 0 && d.getDay() !== 6;
        const enStage = debut && fin && d >= debut && d <= fin && ouvre;
        const classe = cles.has(iso) ? "cle" : enStage ? "stage" : "";
        cases += `<div class="stage-jour ${classe}" ${cles.has(iso) ? `title="Date clé"` : ""}>${n}</div>`;
    }
    return `
        <div class="stage-cal">
            ${JOURS_COURTS.map((j) => `<div class="stage-cal-entete">${j}</div>`).join("")}
            ${cases}
        </div>`;
}

function afficher() {
    const [min, max] = limitesMois();
    const options = [];
    for (let d = new Date(min); d <= max; d = new Date(d.getFullYear(), d.getMonth() + 1, 1)) {
        options.push(`<option value="${versIso(d)}" ${d.getTime() === mois.getTime() ? "selected" : ""}>${esc(libelleMois(d))}</option>`);
    }
    const evts = evenementsAffiches();
    const precedent = mois.getTime() > min.getTime(), suivant = mois.getTime() < max.getTime();

    racine.innerHTML = `
        ${entete({ fil: ["Stages", libelleRole(profils)], role: libelleRole(profils), titre: "Calendrier de stage",
            sousTitre: "Retrouvez la période de stage et les prochaines échéances." })}
        ${stage ? carteStage(stage) : ""}
        ${promos.length > 1 ? `<div class="stage-field stage-select"><label for="cal-promo">Promotion</label>
            <select id="cal-promo">${promos.map((p) => `<option value="${esc(p)}" ${p === promo ? "selected" : ""}>${esc(p)}</option>`).join("")}</select></div>` : ""}
        <div class="stage-actions">
            <div class="stage-field"><label for="cal-mois">Mois affiché</label><select id="cal-mois">${options.join("")}</select></div>
            <button type="button" id="cal-prec" class="btn btn-secondary btn-md" ${precedent ? "" : "disabled"}>Mois précédent</button>
            <button type="button" id="cal-suiv" class="btn btn-secondary btn-md" ${suivant ? "" : "disabled"}>Mois suivant</button>
        </div>
        <section class="stage-card">
            <h2>${esc(libelleMois(mois).replace(/^./, (c) => c.toUpperCase()))}</h2>
            ${grille()}
            <p class="stage-hint">${stage ? "Jours verts : période de stage (jours ouvrés). " : ""}Jours foncés : dates clés.</p>
        </section>
        <div class="stage-actions"><button type="button" id="cal-dl" class="btn btn-secondary btn-md" ${evts.length ? "" : "disabled"}>Télécharger le calendrier</button></div>
        <h2 class="stage-section-title">Dates clés</h2>
        ${evts.map((e) => `
            <article class="stage-card">
                <h3 class="stage-cle-titre">${esc(formatDate(e.date))}${e.heure ? " · " + esc(e.heure) : ""} · ${esc(e.titre)}</h3>
                ${e.description ? `<p>${esc(e.description)}</p>` : ""}
            </article>`).join("") || "<p>Aucune date clé n'est encore enregistrée.</p>"}
        <p class="stage-footer">ST-191 · Gestion des stages</p>`;

    brancher();
}

function aller(date) {
    mois = new Date(date.getFullYear(), date.getMonth(), 1);
    afficher();
}

function brancher() {
    document.getElementById("cal-mois").addEventListener("change", (e) => aller(dateLocale(e.target.value)));
    document.getElementById("cal-prec").addEventListener("click", () => aller(new Date(mois.getFullYear(), mois.getMonth() - 1, 1)));
    document.getElementById("cal-suiv").addEventListener("click", () => aller(new Date(mois.getFullYear(), mois.getMonth() + 1, 1)));
    document.getElementById("cal-promo")?.addEventListener("change", (e) => {
        promo = e.target.value;
        mois = limitesMois()[0];
        afficher();
    });
    document.getElementById("cal-dl").addEventListener("click", exporterIcs);
}

/** Fichier .ics (événements sur toute la journée), lisible par tous les agendas. */
function exporterIcs() {
    const echapper = (t) => String(t ?? "").replace(/[\\;,]/g, (c) => "\\" + c).replace(/\r?\n/g, "\\n");
    const maintenant = new Date().toISOString().replace(/[-:]/g, "").replace(/\.\d+/, "");
    const lignes = ["BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//R310//Stage//FR", "CALSCALE:GREGORIAN"];
    evenementsAffiches().forEach((e, i) => {
        const jour = e.date.replaceAll("-", "");
        const lendemain = versIso(new Date(dateLocale(e.date).getTime() + 86400000)).replaceAll("-", "");
        lignes.push("BEGIN:VEVENT", `UID:stage-${jour}-${i}@r310`, `DTSTAMP:${maintenant}`,
            `DTSTART;VALUE=DATE:${jour}`, `DTEND;VALUE=DATE:${lendemain}`,
            `SUMMARY:${echapper(e.titre + (e.heure ? " (" + e.heure + ")" : ""))}`);
        if (e.description) lignes.push(`DESCRIPTION:${echapper(e.description)}`);
        lignes.push("END:VEVENT");
    });
    lignes.push("END:VCALENDAR");
    telecharger("calendrier-de-stage.ics", lignes.join("\r\n"), "text/calendar;charset=utf-8");
}

try {
    const profil = await chargerProfil();
    profils = profil?.profils ?? [];
    if (!profil) afficherAccesRefuse(racine, "Connectez-vous pour accéder au calendrier de stage.");
    else if (!profils.length) afficherAccesRefuse(racine);
    else {
        const [dates, mon] = await Promise.all([apiHelper.get("stage/calendrier"), chargerMonStage()]);
        entrees = dates;
        promos = [...new Set(dates.map((d) => d.promoId))].sort();
        promo = promos[0] ?? "";
        stage = mon.stages[0] ?? null;

        // Un étudiant voit aussi sa soutenance parmi les dates clés (les autres rôles passent par le planning).
        if (profils.includes("etudiant") && !profils.some((p) => ["secretaire", "responsable_stage", "enseignant", "administrateur"].includes(p))) {
            try {
                const [sou] = await apiHelper.get("stage/soutenances");
                if (sou) evenements.push({ date: sou.dateHeure.slice(0, 10), heure: formatHeure(sou.dateHeure), titre: "Soutenance",
                    description: `${nomComplet(sou.etudiant)}${sou.salle ? " · " + sou.salle : ""}.` });
            } catch { /* pas de soutenance planifiée : rien à ajouter */ }
        }

        const [min, max] = limitesMois();
        const aujourdhui = new Date(new Date().getFullYear(), new Date().getMonth(), 1);
        mois = aujourdhui >= min && aujourdhui <= max ? aujourdhui : min;
        afficher();
    }
} catch (e) {
    afficherAccesRefuse(racine, messageErreur(e));
}
