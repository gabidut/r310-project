import {
    api, charger, e, heureFr, montrerPage, options, optionsUniques, ouvrirPage, surClic, telechargerIcs,
} from "./commun.js";

let soutenances = [];
let seulementMiennes = false;

export default async function planning() {
    const vue = await ouvrirPage("planning");
    if (!vue) return;

    const donnees = await charger(() => api.getSoutenances());
    if (!donnees) return;
    [soutenances] = donnees;
    seulementMiennes = false;

    const jours = [...new Set(soutenances.map((soutenance) => soutenance.date.slice(0, 10)))];
    document.getElementById("jour").innerHTML = options([["", "Tous"], ...jours.map((jour) => [jour, jourFr(jour)])]);
    document.getElementById("salle").innerHTML = `<option value="">Toutes</option>${optionsUniques(soutenances.map((soutenance) => soutenance.salle))}`;
    document.getElementById("miennes").hidden = vue.profil === "secretariat";

    document.getElementById("filtres").addEventListener("input", afficher);
    surClic(document.getElementById("boutons"), { affichage: changerAffichage, exporter, miennes: basculerMiennes });

    afficher();
    montrerPage();
}

// "2027-06-10T10:00:00" -> "Jeu. 10/06"
function jourFr(date) {
    const texte = new Date(`${date.slice(0, 10)}T12:00:00`)
        .toLocaleDateString("fr-FR", { weekday: "short", day: "2-digit", month: "2-digit" });
    return texte.charAt(0).toUpperCase() + texte.slice(1);
}

function filtrer() {
    const jour = document.getElementById("jour").value;
    const salle = document.getElementById("salle").value;

    return soutenances.filter((soutenance) => soutenance.date.startsWith(jour)
        && (!salle || soutenance.salle === salle)
        && (!seulementMiennes || soutenance.concerne));
}

function afficher() {
    const trouvees = filtrer();

    document.getElementById("soutenances").innerHTML = trouvees.map((soutenance) => `
        <tr class="${soutenance.concerne ? "app-choisi" : ""}">
            <td><strong>${jourFr(soutenance.date)}</strong></td>
            <td>${heureFr(soutenance.date)}</td>
            <td>${e(soutenance.salle)}</td>
            <td><strong>${e(soutenance.apprenti)}</strong></td>
            <td>${e(soutenance.entreprise ?? "—")}</td>
            <td>${e(soutenance.tuteur ?? "—")}</td>
            <td>${e(soutenance.maitre ?? "—")}</td>
        </tr>`).join("") || "<tr><td colspan=\"7\" class=\"app-vide\">Aucune soutenance</td></tr>";

    // vue calendrier : une carte par jour
    const parJour = Map.groupBy(trouvees, (soutenance) => jourFr(soutenance.date));
    document.getElementById("calendrier").innerHTML = [...parJour].map(([jour, liste]) => `
        <section class="app-carte">
            <h2>${jour}</h2>
            <ul class="app-liste">
                ${liste.map((soutenance) => `
                    <li>
                        <span><strong>${heureFr(soutenance.date)}</strong> · ${e(soutenance.salle)}</span>
                        <span class="${soutenance.concerne ? "app-marque" : ""}">${e(soutenance.apprenti)}</span>
                    </li>`).join("")}
            </ul>
        </section>`).join("");

    const miennes = soutenances.filter((soutenance) => soutenance.concerne).length;
    document.getElementById("nombre").textContent =
        `${miennes ? `${miennes} soutenance${miennes > 1 ? "s" : ""} me concerne${miennes > 1 ? "nt" : ""} · ` : ""}${soutenances.length} au total`;
}

function changerAffichage(nom, choisi) {
    document.getElementById("liste").hidden = nom !== "liste";
    document.getElementById("calendrier").hidden = nom !== "calendrier";
    document.querySelectorAll("[data-action='affichage']").forEach((bouton) => {
        bouton.classList.toggle("btn-secondary", bouton === choisi);
        bouton.classList.toggle("btn-ghost", bouton !== choisi);
    });
}

function basculerMiennes(_, bouton) {
    seulementMiennes = !seulementMiennes;
    bouton.setAttribute("aria-pressed", seulementMiennes);
    bouton.classList.toggle("btn-primary", seulementMiennes);
    bouton.classList.toggle("btn-tertiary", !seulementMiennes);
    afficher();
}

function exporter() {
    telechargerIcs("soutenances.ics", filtrer().map((soutenance) => ({
        id: soutenance.apprentiId,
        titre: `Soutenance de ${soutenance.apprenti}`,
        debut: soutenance.date,
        lieu: soutenance.salle,
    })));
}
