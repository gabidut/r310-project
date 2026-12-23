import { api, appeler, dateFr, e, soutenanceFr } from "./commun.js";

/**
 * Affiche les jalons d'un apprenti dans une zone : cases à cocher et ajout d'un jalon.
 * Appelle surChangement() après chaque modification enregistrée.
 */
export function afficherJalons(zone, fiche, surChangement) {
    zone.innerHTML = `
        <h3>Jalons</h3>
        <ul class="app-liste">
            ${fiche.jalons.map((jalon) => `
                <li>
                    <label class="app-case">
                        <input type="checkbox" data-jalon="${e(jalon.id)}" ${jalon.fait ? "checked" : ""}>
                        ${e(jalon.libelle)} · ${dateFr(jalon.debut)}
                    </label>
                </li>`).join("")}
            <li>Soutenance · ${e(soutenanceFr(fiche.soutenance))}</li>
        </ul>
        <form class="app-filtres">
            <div class="form-group">
                <label class="form-label" for="jalon-libelle">Nouveau jalon</label>
                <input class="form-control form-control-sm" id="jalon-libelle" maxlength="100" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="jalon-date">Date</label>
                <input class="form-control form-control-sm" type="date" id="jalon-date" required>
            </div>
            <button type="submit" class="btn btn-tertiary btn-sm">Ajouter</button>
        </form>`;

    zone.querySelectorAll("[data-jalon]").forEach((coche) => {
        coche.addEventListener("change", async () => {
            const { ok } = await appeler(() => api.cocherJalon(coche.dataset.jalon, coche.checked));
            if (ok) {
                surChangement();
            } else {
                coche.checked = !coche.checked;
            }
        });
    });

    zone.querySelector("form").addEventListener("submit", async (evenement) => {
        evenement.preventDefault();
        const libelle = document.getElementById("jalon-libelle").value;
        const date = document.getElementById("jalon-date").value;
        if ((await appeler(() => api.ajouterJalon(fiche.id, libelle, date))).ok) {
            surChangement();
        }
    });
}
