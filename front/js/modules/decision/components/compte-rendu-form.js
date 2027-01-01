import apiHelper from "../../../api/index.js";
import { escapeHtml, formatDate } from "../utils/helpers.js";
import { renderUploadPlaceholder } from "./upload-placeholder.js";

export function renderCompteRenduForm({ mode, meta, compteRendu = null }) {
    const estEdition = mode === "edition";
    const typesCompteRendu = Array.isArray(meta?.typesCompteRendu) ? meta.typesCompteRendu : [];
    const typeSelectionne = compteRendu?.type?.id || "";
    const dateValeur = compteRendu?.date ? String(compteRendu.date).slice(0, 16) : valeurDateMaintenant();
    const decisionsLiees = Array.isArray(compteRendu?.decisions) ? compteRendu.decisions : [];

    return `
        <form class="decision-card decision-form"
              data-compte-rendu-form
              data-mode="${estEdition ? "edition" : "creation"}"
              data-compte-rendu-id="${escapeHtml(compteRendu?.id || "")}"
              novalidate>
            <div class="decision-form-grid">
                <div class="form-group decision-form-field-wide">
                    <label for="compte-rendu-form-nom" class="form-label">Nom du compte rendu</label>
                    <input type="text"
                           id="compte-rendu-form-nom"
                           name="nom"
                           class="form-control"
                           maxlength="255"
                           required
                           value="${escapeHtml(compteRendu?.nom || "")}">
                </div>

                <div class="form-group">
                    <label for="compte-rendu-form-date" class="form-label">Date</label>
                    <input type="datetime-local"
                           id="compte-rendu-form-date"
                           name="date"
                           class="form-control"
                           required
                           value="${escapeHtml(dateValeur)}">
                </div>

                <div class="form-group">
                    <label for="compte-rendu-form-type" class="form-label">Type de conseil</label>
                    <select id="compte-rendu-form-type" name="typeId" class="form-control" required>
                        <option value="">Sélectionner un type</option>
                        ${typesCompteRendu.map((type) => `
                            <option value="${escapeHtml(type.id)}" ${type.id === typeSelectionne ? "selected" : ""}>
                                ${escapeHtml(type.libelle || type.id)}
                            </option>
                        `).join("")}
                    </select>
                </div>

                <div class="form-group decision-form-field-wide">
                    <label for="compte-rendu-form-description" class="form-label">Description / ordre du jour</label>
                    <textarea id="compte-rendu-form-description"
                              name="description"
                              class="form-control"
                              rows="4"
                              maxlength="255">${escapeHtml(compteRendu?.description || "")}</textarea>
                </div>

                <div class="form-group decision-form-field-wide">
                    <label for="compte-rendu-form-document" class="form-label">Compte rendu officiel</label>
                    <input type="text"
                           id="compte-rendu-form-document"
                           name="document"
                           class="form-control"
                           maxlength="255"
                           placeholder="Lien ou référence du document"
                           value="${escapeHtml(compteRendu?.document || "")}">
                    <p class="decision-hint">
                        <i class="bi bi-info-circle"></i>
                        Indiquez un lien ou la référence du document officiel.
                    </p>
                </div>

                ${renderUploadPlaceholder()}

                <div class="form-group decision-form-field-wide">
                    <span class="form-label">Décisions liées</span>
                    ${decisionsLiees.length > 0 ? `
                        <ul class="decision-linked-list">
                            ${decisionsLiees.map((decision) => `
                                <li class="decision-linked-item">
                                    <a href="/decision/decisions/${encodeURIComponent(decision.id)}" data-link>
                                        <i class="bi bi-journal-check"></i>
                                        <span>${escapeHtml(decision.nom || decision.id)}</span>
                                    </a>
                                    <span class="decision-linked-meta">
                                        ${escapeHtml(formatDate(decision.date))}
                                        ${decision.type?.libelle ? ` — ${escapeHtml(decision.type.libelle)}` : ""}
                                    </span>
                                </li>
                            `).join("")}
                        </ul>
                    ` : `
                        <p class="decision-hint">
                            <i class="bi bi-info-circle"></i>
                            ${estEdition
                                ? "Aucune décision liée. Ajoutez-en une depuis le bouton ci-dessous."
                                : "Les décisions pourront être rattachées depuis leur fiche après création."}
                        </p>
                    `}
                    ${estEdition ? `
                        <div class="decision-linked-actions">
                            <a href="/decision/decisions?action=nouvelle&compteRenduId=${encodeURIComponent(compteRendu.id)}"
                               data-link
                               class="btn btn-secondary btn-sm">
                                <i class="bi bi-plus-lg"></i>
                                <span>Ajouter une décision</span>
                            </a>
                        </div>
                    ` : ""}
                </div>

                <div class="form-group decision-form-field-wide">
                    <label class="decision-checkbox-chip decision-checkbox-simple">
                        <input type="checkbox" name="public" value="1" ${compteRendu?.public ? "checked" : ""}>
                        <span>Visible publiquement (sinon lecture interne uniquement)</span>
                    </label>
                </div>
            </div>

            <div class="decision-form-message" data-compte-rendu-form-message role="alert"></div>

            <div class="decision-form-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="bi ${estEdition ? "bi-check2" : "bi-plus-lg"}"></i>
                    <span>${estEdition ? "Enregistrer les modifications" : "Créer le compte rendu"}</span>
                </button>
                <a href="${estEdition
                    ? `/decision/comptes-rendus/${encodeURIComponent(compteRendu.id)}`
                    : "/decision/comptes-rendus"}"
                   data-link
                   class="btn btn-secondary">
                    <i class="bi bi-x-lg"></i>
                    <span>Annuler</span>
                </a>
            </div>
        </form>
    `;
}

export function brancherFormulaireCompteRendu(root, { onSuccess }) {
    const form = root.querySelector("[data-compte-rendu-form]");
    if (!form) return;

    const message = form.querySelector("[data-compte-rendu-form-message]");

    form.addEventListener("submit", async (event) => {
        event.preventDefault();

        const donnees = lireDonnees(form);
        if (!donnees.nom || !donnees.date || !donnees.typeId) {
            afficherMessage(message, "Veuillez renseigner le nom, la date et le type de conseil.");
            return;
        }

        const bouton = form.querySelector('button[type="submit"]');
        if (bouton) bouton.disabled = true;
        afficherMessage(message, "Enregistrement en cours...", "info");

        try {
            const resultat = form.dataset.mode === "edition"
                ? await apiHelper.decision.modifierCompteRendu(form.dataset.compteRenduId, donnees)
                : await apiHelper.decision.creerCompteRendu(donnees);

            if (typeof onSuccess === "function") {
                onSuccess(resultat);
            }
        } catch (erreur) {
            afficherMessage(message, erreur?.message || "Erreur lors de l'enregistrement.");
            if (bouton) bouton.disabled = false;
        }
    });
}

function lireDonnees(form) {
    const donnees = new FormData(form);

    return {
        nom: String(donnees.get("nom") || "").trim(),
        date: String(donnees.get("date") || ""),
        typeId: String(donnees.get("typeId") || ""),
        description: String(donnees.get("description") || "").trim() || null,
        document: String(donnees.get("document") || "").trim() || null,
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
