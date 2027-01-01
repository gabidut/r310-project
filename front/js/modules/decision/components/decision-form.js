import apiHelper from "../../../api/index.js";
import { escapeHtml, formatDate } from "../utils/helpers.js";
import { renderUploadPlaceholder } from "./upload-placeholder.js";

export function renderDecisionForm({ mode, meta, comptesRendus = [], decision = null, compteRenduId = "" }) {
    const estEdition = mode === "edition";
    const typesDecision = Array.isArray(meta?.typesDecision) ? meta.typesDecision : [];
    const motsCles = Array.isArray(meta?.motsCles) ? meta.motsCles : [];
    const idsMotsCles = new Set((decision?.motsCles || []).map((mot) => String(mot.id)));
    const typeSelectionne = decision?.type?.id || "";
    const compteRenduSelectionne = decision?.compteRendu?.id || compteRenduId || "";
    const dateValeur = decision?.date ? String(decision.date).slice(0, 16) : valeurDateMaintenant();

    return `
        <form class="decision-card decision-form"
              data-decision-form
              data-mode="${estEdition ? "edition" : "creation"}"
              data-decision-id="${escapeHtml(decision?.id || "")}"
              novalidate>
            <div class="decision-form-grid">
                <div class="form-group decision-form-field-wide">
                    <label for="decision-form-nom" class="form-label">Nom de la décision</label>
                    <input type="text"
                           id="decision-form-nom"
                           name="nom"
                           class="form-control"
                           maxlength="32"
                           required
                           value="${escapeHtml(decision?.nom || "")}">
                </div>

                <div class="form-group">
                    <label for="decision-form-date" class="form-label">Date</label>
                    <input type="datetime-local"
                           id="decision-form-date"
                           name="date"
                           class="form-control"
                           required
                           value="${escapeHtml(dateValeur)}">
                </div>

                <div class="form-group">
                    <label for="decision-form-type" class="form-label">Type</label>
                    <select id="decision-form-type" name="typeId" class="form-control" required>
                        <option value="">Sélectionner un type</option>
                        ${typesDecision.map((type) => `
                            <option value="${escapeHtml(type.id)}" ${type.id === typeSelectionne ? "selected" : ""}>
                                ${escapeHtml(type.libelle || type.id)}
                            </option>
                        `).join("")}
                    </select>
                </div>

                <div class="form-group decision-form-field-wide">
                    <label for="decision-form-compte-rendu" class="form-label">Compte rendu associé</label>
                    <select id="decision-form-compte-rendu" name="compteRenduId" class="form-control" required>
                        <option value="">Sélectionner un compte rendu</option>
                        ${construireOptionsComptesRendus(comptesRendus, decision, compteRenduSelectionne)}
                    </select>
                    ${comptesRendus.length === 0 && !compteRenduSelectionne ? `
                        <p class="decision-hint">
                            <i class="bi bi-info-circle"></i>
                            Aucun compte rendu disponible : créez d'abord un compte rendu pour y rattacher la décision.
                        </p>
                    ` : ""}
                </div>

                <div class="form-group decision-form-field-wide">
                    <label for="decision-form-description" class="form-label">Description</label>
                    <textarea id="decision-form-description"
                              name="description"
                              class="form-control"
                              rows="4"
                              maxlength="255">${escapeHtml(decision?.description || "")}</textarea>
                </div>

                <div class="form-group decision-form-field-wide">
                    <label for="decision-form-document" class="form-label">Document</label>
                    <input type="text"
                           id="decision-form-document"
                           name="document"
                           class="form-control"
                           maxlength="255"
                           placeholder="Lien ou référence du document"
                           value="${escapeHtml(decision?.document || "")}">
                </div>

                ${renderUploadPlaceholder()}

                <div class="form-group decision-form-field-wide">
                    <span class="form-label">Mots-clés</span>
                    ${motsCles.length > 0 ? `
                        <div class="decision-checkbox-grid">
                            ${motsCles.map((mot) => `
                                <label class="decision-checkbox-chip">
                                    <input type="checkbox"
                                           name="motsCles"
                                           value="${escapeHtml(mot.id)}"
                                           ${idsMotsCles.has(String(mot.id)) ? "checked" : ""}>
                                    <span>${escapeHtml(mot.motCle || mot.libelle || mot.id)}</span>
                                </label>
                            `).join("")}
                        </div>
                    ` : `<p class="decision-hint">Aucun mot-clé disponible.</p>`}
                </div>

                <div class="form-group decision-form-field-wide">
                    <label class="decision-checkbox-chip decision-checkbox-simple">
                        <input type="checkbox" name="public" value="1" ${decision?.public ? "checked" : ""}>
                        <span>Visible publiquement (sinon lecture interne uniquement)</span>
                    </label>
                </div>
            </div>

            <div class="decision-form-message" data-decision-form-message role="alert"></div>

            <div class="decision-form-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="bi ${estEdition ? "bi-check2" : "bi-plus-lg"}"></i>
                    <span>${estEdition ? "Enregistrer les modifications" : "Créer la décision"}</span>
                </button>
                <a href="${estEdition ? `/decision/decisions/${encodeURIComponent(decision.id)}` : "/decision/decisions"}"
                   data-link
                   class="btn btn-secondary">
                    <i class="bi bi-x-lg"></i>
                    <span>Annuler</span>
                </a>
            </div>
        </form>
    `;
}

export function brancherFormulaireDecision(root, { onSuccess }) {
    const form = root.querySelector("[data-decision-form]");
    if (!form) return;

    const message = form.querySelector("[data-decision-form-message]");

    form.addEventListener("submit", async (event) => {
        event.preventDefault();

        const donnees = lireDonnees(form);
        if (!donnees.nom || !donnees.date || !donnees.typeId || !donnees.compteRenduId) {
            afficherMessage(message, "Veuillez renseigner le nom, la date, le type et le compte rendu associé.");
            return;
        }

        const bouton = form.querySelector('button[type="submit"]');
        if (bouton) bouton.disabled = true;
        afficherMessage(message, "Enregistrement en cours...", "info");

        try {
            const resultat = form.dataset.mode === "edition"
                ? await apiHelper.decision.modifierDecision(form.dataset.decisionId, donnees)
                : await apiHelper.decision.creerDecision(donnees);

            if (typeof onSuccess === "function") {
                onSuccess(resultat);
            }
        } catch (erreur) {
            afficherMessage(message, erreur?.message || "Erreur lors de l'enregistrement.");
            if (bouton) bouton.disabled = false;
        }
    });
}

function construireOptionsComptesRendus(comptesRendus, decision, compteRenduSelectionne) {
    const liste = Array.isArray(comptesRendus) ? [...comptesRendus] : [];

    if (compteRenduSelectionne && !liste.some((cr) => cr.id === compteRenduSelectionne)) {
        liste.unshift({
            id: compteRenduSelectionne,
            nom: decision?.compteRendu?.nom || compteRenduSelectionne,
        });
    }

    if (liste.length === 0) {
        return `<option value="">Aucun compte rendu disponible</option>`;
    }

    return liste.map((cr) => {
        const libelle = cr.date
            ? `${cr.nom || cr.id} — ${formatDate(cr.date)}`
            : (cr.nom || cr.id);
        return `<option value="${escapeHtml(cr.id)}" ${cr.id === compteRenduSelectionne ? "selected" : ""}>
            ${escapeHtml(libelle)}
        </option>`;
    }).join("");
}

function lireDonnees(form) {
    const donnees = new FormData(form);

    return {
        nom: String(donnees.get("nom") || "").trim(),
        date: String(donnees.get("date") || ""),
        typeId: String(donnees.get("typeId") || ""),
        compteRenduId: String(donnees.get("compteRenduId") || ""),
        description: String(donnees.get("description") || "").trim() || null,
        document: String(donnees.get("document") || "").trim() || null,
        motsCles: donnees.getAll("motsCles").filter((valeur) => typeof valeur === "string"),
        public: donnees.get("public") === "1",
    };
}

function valeurDateMaintenant() {
    const maintenant = new Date();
    const pad = (valeur) => String(valeur).padStart(2, "0");

    return `${maintenant.getFullYear()}-${pad(maintenant.getMonth() + 1)}-${pad(maintenant.getDate())}T${pad(maintenant.getHours())}:${pad(maintenant.getMinutes())}`;
}

function afficherMessage(element, texte, type = "error") {
    if (!element) return;

    element.textContent = texte || "";
    element.dataset.type = texte ? type : "";
}
