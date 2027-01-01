export function renderUploadPlaceholder() {
    return `
        <div class="form-group decision-form-field-wide">
            <span class="form-label">Ajouter un fichier</span>
            <label class="decision-upload-placeholder">
                <input type="file" class="decision-upload-input" disabled aria-label="Ajouter un fichier (fonctionnalité non codée)">
                <span class="decision-upload-title">Fonctionnalité non codée</span>
            </label>
        </div>
    `;
}
