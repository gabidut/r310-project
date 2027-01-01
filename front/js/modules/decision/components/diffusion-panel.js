import apiHelper from "../../../api/index.js";
import { escapeHtml } from "../utils/helpers.js";

export function renderDiffusionPanel() {
    return `
        <section class="decision-card decision-diffusion" data-diffusion-panel hidden aria-label="Diffusion par e-mail">
            <div class="decision-page-heading">
                <div>
                    <h3 class="decision-card-title">
                        <i class="bi bi-envelope-paper"></i>
                        Diffuser par e-mail
                    </h3>
                    <p class="decision-hint">
                        Choisissez un gabarit, adaptez le message et sélectionnez les destinataires.
                    </p>
                </div>
            </div>

            <form class="decision-form decision-diffusion-form" data-diffusion-form novalidate>
                <div class="decision-form-grid">
                    <div class="form-group decision-form-field-wide">
                        <label for="diffusion-gabarit" class="form-label">Gabarit d'e-mail</label>
                        <select id="diffusion-gabarit" name="gabaritId" class="form-control" required>
                            <option value="">Sélectionner un gabarit</option>
                        </select>
                        <p class="decision-hint" data-diffusion-gabarit-info></p>
                    </div>

                    <div class="form-group decision-form-field-wide">
                        <label for="diffusion-objet" class="form-label">Objet</label>
                        <input type="text"
                               id="diffusion-objet"
                               name="objet"
                               class="form-control"
                               maxlength="255"
                               autocomplete="off"
                               required>
                    </div>

                    <div class="form-group decision-form-field-wide">
                        <label for="diffusion-corps" class="form-label">Message</label>
                        <textarea id="diffusion-corps"
                                  name="corps"
                                  class="form-control"
                                  rows="9"
                                  maxlength="10000"
                                  required></textarea>
                    </div>

                    <div class="form-group decision-form-field-wide">
                        <div class="decision-diffusion-recipients-header">
                            <span class="form-label">Destinataires</span>
                            <span class="decision-hint" data-diffusion-count>0 sélectionné</span>
                        </div>
                        <div class="decision-diffusion-tools">
                            <input type="search"
                                   class="form-control"
                                   data-diffusion-recherche-personnes
                                   placeholder="Filtrer les destinataires..."
                                   aria-label="Filtrer les destinataires"
                                   autocomplete="off">
                            <button type="button" class="btn btn-secondary btn-sm" data-diffusion-select-all>
                                <i class="bi bi-check2-square"></i>
                                <span>Tout sélectionner</span>
                            </button>
                            <button type="button" class="btn btn-secondary btn-sm" data-diffusion-select-none>
                                <i class="bi bi-square"></i>
                                <span>Tout désélectionner</span>
                            </button>
                        </div>
                        <div class="decision-diffusion-recipients" data-diffusion-recipients></div>
                    </div>
                </div>

                <p class="decision-hint">
                    <i class="bi bi-info-circle"></i>
                    Variables disponibles : {{prenom}}, {{nom}}, {{nom_complet}}, {{email}},
                    {{entite}}, {{titre}}, {{type}}, {{date}}, {{description}}.
                </p>

                <div class="decision-form-message" data-diffusion-message role="status"></div>

                <div class="decision-form-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-send"></i>
                        <span>Envoyer</span>
                    </button>
                    <button type="button" class="btn btn-secondary" data-diffusion-cancel>
                        <i class="bi bi-x-lg"></i>
                        <span>Fermer</span>
                    </button>
                </div>
            </form>
        </section>
    `;
}

export function brancherDiffusionPanel(root, { entite, id, nom }) {
    const panel = root.querySelector("[data-diffusion-panel]");
    const bouton = root.querySelector("[data-diffusion-toggle]");

    if (!panel || !bouton) return;

    const form = panel.querySelector("[data-diffusion-form]");
    const selectGabarit = form.querySelector('select[name="gabaritId"]');
    const champObjet = form.querySelector('input[name="objet"]');
    const champCorps = form.querySelector('textarea[name="corps"]');
    const infoGabarit = panel.querySelector("[data-diffusion-gabarit-info]");
    const recipientsContainer = panel.querySelector("[data-diffusion-recipients]");
    const recherchePersonnes = panel.querySelector("[data-diffusion-recherche-personnes]");
    const compteur = panel.querySelector("[data-diffusion-count]");
    const boutonTout = panel.querySelector("[data-diffusion-select-all]");
    const boutonAucun = panel.querySelector("[data-diffusion-select-none]");
    const boutonAnnuler = panel.querySelector("[data-diffusion-cancel]");
    const boutonEnvoyer = form.querySelector('button[type="submit"]');
    const message = panel.querySelector("[data-diffusion-message]");

    let optionsChargees = false;
    let chargementEnCours = false;
    let gabarits = [];
    let optionsPersonnes = [];

    const afficherMessage = (texte, type = "error") => {
        if (!message) return;
        message.textContent = texte || "";
        message.dataset.type = texte ? type : "";
    };

    const compterSelection = () => {
        const nombre = recipientsContainer.querySelectorAll('input[type="checkbox"]:checked').length;
        compteur.textContent = nombre === 0
            ? "0 sélectionné"
            : nombre === 1
                ? "1 sélectionné"
                : `${nombre} sélectionnés`;
    };

    const rechercherGabarit = (valeur) => gabarits.find((gabarit) => String(gabarit.id) === String(valeur)) || null;

    const selectionnerDestinataires = (ids) => {
        const ensemble = new Set((ids || []).map((valeur) => String(valeur)));
        for (const caseACocher of recipientsContainer.querySelectorAll('input[type="checkbox"]')) {
            caseACocher.checked = ensemble.has(String(caseACocher.value));
        }
        compterSelection();
    };

    const appliquerGabarit = (valeur) => {
        const gabarit = rechercherGabarit(valeur);

        if (!gabarit) {
            champObjet.value = "";
            champCorps.value = "";
            infoGabarit.textContent = "";
            selectionnerDestinataires([]);
            return;
        }

        champObjet.value = gabarit.objet || "";
        champCorps.value = gabarit.corps || "";
        selectionnerDestinataires(gabarit.destinataires || []);

        const morceaux = [];
        morceaux.push(`${gabarit.nbDestinataires || 0} destinataire(s) par défaut`);
        if ((gabarit.nbPiecesJointes || 0) > 0) {
            morceaux.push(`${gabarit.nbPiecesJointes} pièce(s) jointe(s) du gabarit non ajoutée(s)`);
        }
        infoGabarit.textContent = morceaux.join(" · ");
    };

    const filtrerPersonnes = () => {
        const filtre = normaliser(recherchePersonnes?.value || "");

        for (const label of recipientsContainer.querySelectorAll("[data-diffusion-recipient]")) {
            const correspond = !filtre || label.dataset.recherche.includes(filtre);
            label.hidden = !correspond;
        }
    };

    const construireOptions = () => {
        selectGabarit.innerHTML = `
            <option value="">Sélectionner un gabarit</option>
            ${gabarits.map((gabarit) => `
                <option value="${escapeHtml(gabarit.id)}">
                    ${escapeHtml(gabarit.objet || `Gabarit ${gabarit.id}`)}
                </option>
            `).join("")}
        `;

        const personnes = Array.isArray(optionsPersonnes) ? optionsPersonnes : [];
        recipientsContainer.innerHTML = personnes.map((personne) => {
            const libelle = personne.nomComplet || `${personne.prenom || ""} ${personne.nom || ""}`.trim() || personne.id;
            const recherche = normaliser(`${libelle} ${personne.email || ""}`);
            return `
                <label class="decision-diffusion-recipient" data-diffusion-recipient data-recherche="${escapeHtml(recherche)}">
                    <input type="checkbox" name="destinataires" value="${escapeHtml(personne.id)}">
                    <span>
                        <strong>${escapeHtml(libelle)}</strong>
                        <small>${escapeHtml(personne.email || "")}</small>
                    </span>
                </label>
            `;
        }).join("");

        if (personnes.length === 0) {
            recipientsContainer.innerHTML = `<p class="decision-hint">Aucune personne avec une adresse e-mail disponible.</p>`;
        }

        compterSelection();
    };

    const chargerOptions = async () => {
        if (optionsChargees || chargementEnCours) return;
        chargementEnCours = true;
        afficherMessage("Chargement des gabarits et des destinataires...", "info");
        boutonEnvoyer.disabled = true;

        try {
            const reponse = await apiHelper.decision.diffusionOptions();
            gabarits = Array.isArray(reponse?.gabarits) ? reponse.gabarits : [];
            optionsPersonnes = Array.isArray(reponse?.personnes) ? reponse.personnes : [];
            construireOptions();
            optionsChargees = true;
            afficherMessage("");

            if (gabarits.length === 0) {
                afficherMessage("Aucun gabarit d'e-mail n'est disponible.", "error");
                boutonEnvoyer.disabled = true;
            } else {
                boutonEnvoyer.disabled = false;
            }
        } catch (erreur) {
            afficherMessage(erreur?.message || "Erreur lors du chargement des gabarits et destinataires.", "error");
            boutonEnvoyer.disabled = true;
        } finally {
            chargementEnCours = false;
        }
    };

    const ouvrir = async () => {
        panel.hidden = false;
        bouton.setAttribute("aria-expanded", "true");
        await chargerOptions();
        if (optionsChargees) {
            selectGabarit.focus();
        }
    };

    const fermer = () => {
        panel.hidden = true;
        bouton.setAttribute("aria-expanded", "false");
    };

    bouton.setAttribute("aria-expanded", "false");
    bouton.addEventListener("click", async () => {
        if (panel.hidden) {
            await ouvrir();
            panel.scrollIntoView({ behavior: "smooth", block: "start" });
        } else {
            fermer();
        }
    });

    boutonAnnuler?.addEventListener("click", fermer);

    selectGabarit.addEventListener("change", () => {
        afficherMessage("");
        appliquerGabarit(selectGabarit.value);
    });

    recipientsContainer.addEventListener("change", (event) => {
        if (event.target.matches('input[type="checkbox"]')) {
            compterSelection();
        }
    });

    recherchePersonnes?.addEventListener("input", filtrerPersonnes);

    const selectionnerVisibles = (cocher) => {
        for (const label of recipientsContainer.querySelectorAll("[data-diffusion-recipient]")) {
            if (label.hidden) continue;
            const caseACocher = label.querySelector('input[type="checkbox"]');
            if (caseACocher) {
                caseACocher.checked = cocher;
            }
        }
        compterSelection();
    };

    boutonTout?.addEventListener("click", () => selectionnerVisibles(true));
    boutonAucun?.addEventListener("click", () => selectionnerVisibles(false));

    form.addEventListener("submit", async (event) => {
        event.preventDefault();

        if (!selectGabarit.value) {
            afficherMessage("Veuillez sélectionner un gabarit.", "error");
            selectGabarit.focus();
            return;
        }

        const destinataires = [...recipientsContainer.querySelectorAll('input[type="checkbox"]:checked')]
            .map((caseACocher) => caseACocher.value);

        if (destinataires.length === 0) {
            afficherMessage("Sélectionnez au moins un destinataire.", "error");
            return;
        }

        if (!champObjet.value.trim()) {
            afficherMessage("L'objet du message est obligatoire.", "error");
            champObjet.focus();
            return;
        }

        if (!champCorps.value.trim()) {
            afficherMessage("Le message est obligatoire.", "error");
            champCorps.focus();
            return;
        }

        boutonEnvoyer.disabled = true;
        afficherMessage("Envoi des e-mails en cours...", "info");

        try {
            const reponse = await apiHelper.decision.envoyerDiffusion({
                entite,
                id,
                gabaritId: Number(selectGabarit.value),
                destinataires,
                objet: champObjet.value.trim(),
                corps: champCorps.value,
            });

            const envoyes = Number(reponse?.envoyes || 0);
            const echecs = Number(reponse?.echecs || 0);
            const transport = reponse?.transport === "smtp" ? "via SMTP" : "enregistrés localement (SMTP non configuré)";
            const detailsEchecs = echecs > 0 ? `, ${echecs} échec(s)` : "";
            afficherMessage(`${envoyes} e-mail(s) envoyé(s)${detailsEchecs} — ${transport}.`, "success");
        } catch (erreur) {
            afficherMessage(erreur?.message || "Erreur lors de l'envoi des e-mails.", "error");
        } finally {
            boutonEnvoyer.disabled = false;
        }
    });

    if (nom) {
        panel.dataset.cible = nom;
    }
}

function normaliser(texte) {
    return String(texte ?? "")
        .toLowerCase()
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "");
}
