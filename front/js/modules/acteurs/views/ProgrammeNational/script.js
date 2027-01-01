import apiHelper from "../../../../api/index.js"
import { guardViewAccess } from "../../access.js"
import {
    round2,
    escapeHtml,
    formatHeures,
    parseHeures,
    cleRessource,
    showFeedback as showFeedbackOn,
    hideFeedback as hideFeedbackOn,
    createGlobalSelecter,
} from "../acteurs-common.js"

await guardViewAccess(['101', '201', '301'])

/**
 * Vue « Programme national et adaptations ».
 *
 * Pour chaque année scolaire, la page présente les ressources regroupées par
 * niveau (1re / 2e / 3e année, déduit du numéro de semestre). Chaque ressource
 * porte deux blocs : le programme national (PN) et l'adaptation locale, avec
 * des colonnes séparées CM / TD / TP / Total. Le responsable des heures (201)
 * modifie librement le PN et l'adaptation locale, ajoute une ressource et crée
 * l'année scolaire suivante (qui recopie la maquette de l'année la plus
 * récente). L'administrateur (101) consulte la page en lecture seule.
 *
 * Accès : 101 (lecture seule), 201 (lecture et écriture).
 */

/** Types de cours de la maquette, dans l'ordre d'affichage. */
const TYPES = ['CM', 'TD', 'TP']

/* ---------- Références DOM ---------- */

const arrayEl = document.querySelector('.array')
const feedbackEl = document.querySelector('.feedback')
const lectureSeuleEl = document.querySelector('.lecture-seule')
const yearSelect = document.getElementById('year-select')
const btnAjouterAnnee = document.getElementById('btn-ajouter-annee')
const btnAjouterRessource = document.getElementById('btn-ajouter-ressource')

const modalEl = document.getElementById('modal-ressource')
const modalCloseBtn = document.getElementById('modal-close')
const modalCancelBtn = document.getElementById('modal-cancel')
const formRessource = document.getElementById('form-ressource')
const modalSubmitBtn = document.getElementById('modal-submit')
const formFeedbackEl = formRessource.querySelector('.modal-error')
const modeButtons = Array.from(document.querySelectorAll('[data-ajout-mode]'))
const panelNouvelle = formRessource.querySelector('[data-mode-panel="nouvelle"]')
const panelExistante = formRessource.querySelector('[data-mode-panel="existante"]')

const inputCodePn = document.getElementById('new-code-pn')
const inputNom = document.getElementById('new-nom')
const selectSemestre = document.getElementById('new-semestre')
const selectResponsable = document.getElementById('new-responsable')
const selectMatieres = document.getElementById('existing-matieres')

const modalInfosEl = document.getElementById('modal-infos-ressource')
const modalInfosCloseBtn = document.getElementById('modal-infos-close')
const modalInfosCancelBtn = document.getElementById('modal-infos-cancel')
const formInfosRessource = document.getElementById('form-infos-ressource')
const modalInfosSubmitBtn = document.getElementById('modal-infos-submit')
const formInfosFeedbackEl = formInfosRessource.querySelector('.modal-error')
const inputEditCodePn = document.getElementById('edit-code-pn')
const inputEditNom = document.getElementById('edit-nom')
const selectEditSemestre = document.getElementById('edit-semestre')
const selectEditResponsable = document.getElementById('edit-responsable')

/* ---------- État de la page ---------- */

let lectureSeule = false
let annees = []
let currentAnnee = null
let matieres = []
let enseignants = []
let semestres = []
let niveaux = []

let expanded = new Set()
let editingKey = null
let occupe = false

let modalMode = 'nouvelle'
let envoiEnCours = false

let infosMatId = null
let envoiInfosEnCours = false

/* ---------- Petits utilitaires ---------- */

/** Libellé d'une année universitaire. */
function formatAnnee(valeur) {
    const annee = Number(valeur)
    const trouvee = annees.find(item => Number(item.value) === annee)
    if (trouvee) return trouvee.label

    return Number.isFinite(annee) ? `${annee}-${annee + 1}` : ''
}

/** Libellé d'un enseignant. */
function enseignantLabel(enseignant) {
    return `${enseignant.prenom} ${String(enseignant.nom).toUpperCase()}`.trim()
}

/** Libellé d'une matière pour les listes déroulantes. */
function matiereLabel(matiere) {
    const code = matiere.codePn ? `${matiere.codePn} — ` : ''
    const semestre = matiere.semestre ? ` (S${matiere.semestre})` : ''

    return `${code}${matiere.nom}${semestre}`
}

/** Toutes les ressources de la maquette courante, aplaties. */
function toutesLesRessources() {
    return niveaux.flatMap(niveau => niveau.ressources)
}

/** Indique si une matière figure déjà dans la maquette courante. */
function matiereDansMaquette(matId) {
    return toutesLesRessources().some(ressource => ressource.matId === matId)
}

/* ---------- Messages et état occupé ---------- */

/** Affiche un message sous la barre d'outils. */
function showFeedback(message, type = 'info') {
    showFeedbackOn(feedbackEl, message, type)
}

/** Masque le message de retour. */
function hideFeedback() {
    hideFeedbackOn(feedbackEl)
}

/** Active ou désactive les interactions pendant une opération réseau. */
function setOccupe(valeur) {
    occupe = Boolean(valeur)
    arrayEl.classList.toggle('busy', occupe)
    btnAjouterAnnee.disabled = occupe || lectureSeule
    btnAjouterRessource.disabled = occupe || lectureSeule
    yearSelect.classList.toggle('disabled', occupe)
}

/* ---------- Sélecteur flottant ---------- */

const { closeSelecter, setSelecterLabel, attachSelecter } = createGlobalSelecter()

/* ---------- Rendu de la maquette ---------- */

/** Rendu d'un bloc d'heures (PN ou adaptation locale). */
function renderBlocHeures(ressource, genre, enEdition) {
    const valeurs = genre === 'PN' ? ressource.pn : ressource.local
    const titre = genre === 'PN' ? 'Programme national' : 'Adaptation locale'
    const classe = genre === 'PN' ? 'bloc-pn' : 'bloc-local'
    const libelle = genre === 'PN' ? 'PN' : 'Local'

    let cellules = ''
    if (enEdition) cellules = TYPES.map(type => `<div class="cell"><input type="text" class="heures-input" inputmode="decimal" autocomplete="off" data-bloc="${genre}" data-type="${type}" value="${escapeHtml(formatHeures(valeurs[type]))}" aria-label="${titre} ${type}"></div>`).join('')
    else cellules = TYPES.map(type => `<div class="cell">${escapeHtml(formatHeures(valeurs[type]))}</div>`).join('')

    const total = round2(TYPES.reduce((somme, type) => somme + (Number(valeurs[type]) || 0), 0))

    return `
        <div class="bloc-heures ${classe}${enEdition ? ' edition' : ''}">
            <div class="bloc-heures-titre">${titre}</div>
            <div class="heures-row heures-head">
                <div class="cell cell-libelle"></div>
                <div class="cell">CM</div>
                <div class="cell">TD</div>
                <div class="cell">TP</div>
                <div class="cell">Total</div>
            </div>
            <div class="heures-row">
                <div class="cell cell-libelle">Heures ${libelle}</div>
                ${cellules}
                <div class="cell cell-total" data-total-bloc="${genre}">${escapeHtml(formatHeures(total))}</div>
            </div>
        </div>
    `
}

/** Rendu d'une carte ressource. */
function renderRessource(ressource) {
    const cle = cleRessource(ressource)
    const enEdition = !lectureSeule && editingKey === cle
    const code = ressource.codePn ? `<span class="mat-code">${escapeHtml(ressource.codePn)}</span>` : ''
    const semestre = ressource.semestre ? `<span class="sem-chip">S${ressource.semestre}</span>` : ''
    const bouton = lectureSeule ? ''
                                : `<div class="ressource-actions">
                                        <button type="button" class="btn btn-secondary btn-sm btn-infos" data-action="modifier-infos" data-key="${escapeHtml(cle)}" title="Modifier les informations de la ressource" aria-label="Modifier les informations de la ressource">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>
                                        <button type="button" class="btn btn-secondary btn-sm btn-modifier" data-action="modifier" data-key="${escapeHtml(cle)}" title="Modifier les heures (PN et adaptation locale)" aria-label="Modifier les heures (PN et adaptation locale)">
                                            <i class="bi bi-pencil"></i>
                                            ${enEdition ? 'Modification en cours' : 'Heures'}
                                        </button>
                                    </div>`

    const actions = enEdition ? `<div class="ressource-edition-actions">
                                    <span class="feedback-local" data-role="feedback-local"></span>
                                    <button type="button" class="btn btn-secondary btn-sm" data-action="annuler">Annuler</button>
                                    <button type="button" class="btn btn-primary btn-sm" data-action="enregistrer" data-key="${escapeHtml(cle)}">Enregistrer</button>
                                </div>`
                              : ''

    return `
        <article class="ressource-card" data-key="${escapeHtml(cle)}">
            <div class="ressource-head">
                <div class="ressource-titre">
                    ${code}
                    <span class="ressource-nom" title="${escapeHtml(ressource.nom)}">${escapeHtml(ressource.nom)}</span>
                </div>
                ${semestre}
                ${bouton}
            </div>
            <div class="ressource-blocs">
                ${renderBlocHeures(ressource, 'PN', enEdition)}
                ${renderBlocHeures(ressource, 'LOCAL', enEdition)}
            </div>
            ${actions}
        </article>
    `
}

/** Rendu d'un accordéon de niveau. */
function renderNiveau(niveau) {
    const ouvert = expanded.has(niveau.niveau)
    const ressources = Array.isArray(niveau.ressources) ? niveau.ressources : []
    const contenu = ressources.length === 0 ? '<p class="niveau-vide">Aucune ressource pour ce niveau.</p>' : ressources.map(renderRessource).join('')

    return `
        <section class="niveau-block${ouvert ? ' open' : ''}" data-niveau="${niveau.niveau}">
            <div class="niveau-header" data-action="toggle-niveau" data-niveau="${niveau.niveau}" role="button" tabindex="0" aria-expanded="${ouvert}">
                <span class="chevron"><i class="bi bi-chevron-right"></i></span>
                <span>${escapeHtml(niveau.libelle)}</span>
                <span class="niveau-count">${ressources.length} ressource${ressources.length > 1 ? 's' : ''}</span>
            </div>
            <div class="niveau-body"${ouvert ? '' : ' hidden'}>
                ${contenu}
            </div>
        </section>
    `
}

/** Rendu complet de la maquette. */
function render() {
    closeSelecter()

    if (niveaux.length === 0) {
        arrayEl.innerHTML = '<p class="array-empty">Aucune ressource n\'est définie pour cette année scolaire.</p>'
        return
    }

    arrayEl.innerHTML = niveaux.map(renderNiveau).join('')
}

/* ---------- Édition d'une ressource ---------- */

/** Recalcule le total affiché d'un bloc en cours d'édition. */
function recalculerTotalBloc(carte, genre) {
    const totalEl = carte.querySelector(`[data-total-bloc="${genre}"]`)
    if (!totalEl) return

    const somme = Array.from(carte.querySelectorAll(`.heures-input[data-bloc="${genre}"]`)).reduce((total, input) => total + (parseHeures(input.value) ?? 0), 0)
    totalEl.textContent = formatHeures(somme)
}

/** Affiche un message d'erreur local dans une carte en édition. */
function showErreurLocale(carte, message) {
    const zone = carte?.querySelector('[data-role="feedback-local"]')
    if (zone) zone.textContent = message
}

/** Récupère les heures d'un bloc depuis les champs de la carte. */
function lireBloc(carte, genre) {
    const valeurs = {}
    let valide = true

    for (const type of TYPES) {
        const input = carte.querySelector(`.heures-input[data-bloc="${genre}"][data-type="${type}"]`)
        const valeur = parseHeures(input?.value ?? '')
        if (valeur === null) {
            valide = false
            input?.classList.add('invalid')
        } else {
            input?.classList.remove('invalid')
            valeurs[type] = valeur
        }
    }

    return valide ? valeurs : null
}

/** Enregistre les heures PN et locales d'une ressource. */
async function enregistrerRessource(cle) {
    if (occupe) return
    const carte = arrayEl.querySelector(`.ressource-card[data-key="${CSS.escape(cle)}"]`)
    const ressource = toutesLesRessources().find(item => cleRessource(item) === cle)
    if (!carte || !ressource) return

    const pn = lireBloc(carte, 'PN')
    const local = lireBloc(carte, 'LOCAL')

    if (!pn || !local) {
        showErreurLocale(carte, 'Heures invalides : saisissez un nombre positif avec au plus 2 décimales.')
        return
    }

    showErreurLocale(carte, '')
    setOccupe(true)
    showFeedback('Enregistrement de la ressource…', 'info')

    const { data, error, errorMessage, status } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/programmenational/enregistrer', {
            annee: currentAnnee,
            matId: ressource.matId,
            semId: ressource.semId,
            pn,
            local,
        }))

    setOccupe(false)

    if (status === 401) {
        window.location.assign('/login')
        return
    }

    if (error || !data) {
        showFeedback(errorMessage || "Impossible d'enregistrer la ressource.", 'error')
        return
    }

    editingKey = null
    const ok = await chargerMaquette(currentAnnee, false)
    if (ok) showFeedback(`Ressource « ${ressource.nom} » enregistrée pour ${formatAnnee(currentAnnee)}.`, 'success')
}

/* ---------- Chargement ---------- */

/**
 * Charge la configuration (années, matières, enseignants, semestres).
 *
 * @param {boolean} initial Vrai au premier chargement.
 * @returns {Promise<boolean>}
 */
async function chargerConfiguration(initial = false) {
    const { data, error, errorMessage, status } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/programmenational/configuration'))

    if (error || !data) {
        if (status === 401) {
            window.location.assign('/login')
            return false
        }

        if (initial) {
            arrayEl.innerHTML = '<p class="array-empty">La page est momentanément indisponible.</p>'
            showFeedback(errorMessage || 'Impossible de charger la configuration de la page.', 'error')
        }
        return false
    }

    lectureSeule = Boolean(data.lectureSeule)

    annees = (Array.isArray(data.annees) ? data.annees : []).map(item => ({
        value: Number(item.value),
        label: String(item.label || `${item.value}-${Number(item.value) + 1}`),
    }))

    matieres = (Array.isArray(data.matieres) ? data.matieres : []).map(item => ({
        id: String(item.id),
        nom: String(item.nom),
        codePn: String(item.codePn || ''),
        semId: item.semId ? String(item.semId) : null,
        semestre: item.semestre !== null && item.semestre !== undefined ? Number(item.semestre) : null,
        niveau: Number(item.niveau) || 0,
    }))

    enseignants = (Array.isArray(data.enseignants) ? data.enseignants : []).map(item => ({
        id: String(item.id),
        nom: String(item.nom),
        prenom: String(item.prenom || ''),
    }))

    semestres = (Array.isArray(data.semestres) ? data.semestres : []).map(item => ({
        id: String(item.id),
        numero: Number(item.numero),
        annee: Number(item.annee),
    }))

    if (initial) {
        const anneeCourante = Number(data.anneeCourante)
        const valeurs = annees.map(item => item.value)
        currentAnnee = valeurs.includes(anneeCourante) ? anneeCourante : (valeurs.length > 0 ? valeurs[valeurs.length - 1] : anneeCourante)
    }

    return true
}

/**
 * Charge la maquette d'une année scolaire.
 *
 * @param {number}  annee
 * @param {boolean} resetExpanded Réinitialise les accordéons ouverts.
 * @returns {Promise<boolean>}
 */
async function chargerMaquette(annee, resetExpanded = true) {
    const { data, error, errorMessage, status } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/programmenational/maquette', { annee }))

    if (error || !data) {
        if (status === 401) {
            window.location.assign('/login')
            return false
        }

        niveaux = []
        arrayEl.innerHTML = '<p class="array-empty">Impossible de charger la maquette de cette année.</p>'
        showFeedback(errorMessage || 'Impossible de charger la maquette.', 'error')
        return false
    }

    niveaux = (Array.isArray(data.niveaux) ? data.niveaux : []).map(niveau => ({
        niveau: Number(niveau.niveau) || 0,
        libelle: String(niveau.libelle || ''),
        ressources: (Array.isArray(niveau.ressources) ? niveau.ressources : []).map(ressource => ({
            ...ressource,
            pn: { CM: Number(ressource.pn?.CM) || 0, TD: Number(ressource.pn?.TD) || 0, TP: Number(ressource.pn?.TP) || 0 },
            local: { CM: Number(ressource.local?.CM) || 0, TD: Number(ressource.local?.TD) || 0, TP: Number(ressource.local?.TP) || 0 },
        })),
    }))

    if (resetExpanded) expanded = new Set()

    render()

    return true
}

/** Met à jour la barre d'outils selon l'état et les droits. */
function updateToolbar() {
    lectureSeuleEl.hidden = !lectureSeule
    btnAjouterAnnee.hidden = lectureSeule
    btnAjouterRessource.hidden = lectureSeule
    btnAjouterAnnee.disabled = occupe || lectureSeule
    btnAjouterRessource.disabled = occupe || lectureSeule

    if (currentAnnee !== null) setSelecterLabel(yearSelect, formatAnnee(currentAnnee))
}

/* ---------- Changement d'année ---------- */

/** Charge une année après validation éventuelle d'une édition en cours. */
async function changerAnnee(annee) {
    if (occupe || Number(annee) === Number(currentAnnee)) return

    if (editingKey && !window.confirm('Des modifications ne sont pas enregistrées. Changer d\'année les annulera. Continuer ?')) {
        setSelecterLabel(yearSelect, formatAnnee(currentAnnee))
        return
    }

    currentAnnee = Number(annee)
    editingKey = null
    updateToolbar()
    hideFeedback()

    setOccupe(true)
    showFeedback(`Chargement de l'année ${formatAnnee(currentAnnee)}…`, 'info')
    const ok = await chargerMaquette(currentAnnee, true)
    setOccupe(false)
    if (ok) hideFeedback()
}

/* ---------- Ajout de l'année suivante ---------- */

/** Crée l'année scolaire suivant la dernière année enregistrée. */
async function ajouterAnneeSuivante() {
    if (occupe || lectureSeule) return

    const derniere = annees.length > 0 ? Math.max(...annees.map(item => item.value)) : null
    const nouvelle = derniere !== null ? derniere + 1 : Number(new Date().getFullYear())
    const question = derniere !== null ? `Créer l'année scolaire ${nouvelle}-${nouvelle + 1} en recopiant le programme national et les adaptations de ${formatAnnee(derniere)} ?` : `Créer l'année scolaire ${nouvelle}-${nouvelle + 1} ?`
    if (!window.confirm(question)) return

    if (editingKey && !window.confirm('Des modifications ne sont pas enregistrées. Continuer les annulera.')) return

    setOccupe(true)
    showFeedback("Création de l'année scolaire suivante…", 'info')

    const { data, error, errorMessage, status } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/programmenational/ajouter-annee', {}))

    setOccupe(false)

    if (status === 401) {
        window.location.assign('/login')
        return
    }

    if (error || !data) {
        showFeedback(errorMessage || "Impossible de créer l'année scolaire suivante.", 'error')
        return
    }

    editingKey = null
    await chargerConfiguration()
    currentAnnee = Number(data.annee)
    updateToolbar()

    setOccupe(true)
    const ok = await chargerMaquette(currentAnnee, true)
    setOccupe(false)
    if (ok) showFeedback(data.message || `Année scolaire ${data.label} créée.`, 'success')
}

/* ---------- Modale d'ajout de ressource ---------- */

/** Remplit un select avec une liste d'options. */
function remplirSelect(select, options, placeholder) {
    select.innerHTML = ''
    const vide = document.createElement('option')
    vide.value = ''
    vide.textContent = placeholder
    select.appendChild(vide)

    for (const option of options) {
        const el = document.createElement('option')
        el.value = option.value
        el.textContent = option.label
        select.appendChild(el)
    }
}

/** Semestres de l'année scolaire courante, triés par numéro. */
function semestresDeLAnnee() {
    return semestres.filter(semestre => Number(semestre.annee) === Number(currentAnnee)).sort((a, b) => a.numero - b.numero)
}

/** Matières existantes absentes de la maquette de l'année courante. */
function matieresDisponibles() {
    return matieres.filter(matiere => matiere.semestre !== null && !matiereDansMaquette(matiere.id)).sort((a, b) => (a.semestre - b.semestre) || a.codePn.localeCompare(b.codePn) || a.nom.localeCompare(b.nom))
}

/** Affiche ou masque le message d'erreur de la modale. */
function showFormFeedback(message) {
    if (!message) {
        formFeedbackEl.hidden = true
        formFeedbackEl.textContent = ''
        return
    }

    formFeedbackEl.textContent = message
    formFeedbackEl.hidden = false
}

/** Nettoie les champs invalides de la modale. */
function clearFormInvalid() {
    formRessource.querySelectorAll('.invalid').forEach(el => el.classList.remove('invalid'))
}

/** Bascule la modale sur le mode d'ajout choisi. */
function setModalMode(mode) {
    modalMode = mode === 'existante' ? 'existante' : 'nouvelle'

    modeButtons.forEach(button => {
        const actif = button.dataset.ajoutMode === modalMode
        button.classList.toggle('active', actif)
        button.setAttribute('aria-selected', actif ? 'true' : 'false')
    })

    panelNouvelle.hidden = modalMode !== 'nouvelle'
    panelExistante.hidden = modalMode !== 'existante'
    clearFormInvalid()
    showFormFeedback('')
}

/** Prépare et ouvre la modale d'ajout de ressource. */
function openModal() {
    if (occupe || lectureSeule) return

    formRessource.reset()
    clearFormInvalid()
    showFormFeedback('')

    const listeSemestres = semestresDeLAnnee()
    remplirSelect(
        selectSemestre,
        listeSemestres.map(semestre => ({
            value: semestre.id,
            label: `Semestre ${semestre.numero} (S${semestre.numero})`,
        })),
        'Sélectionnez un semestre'
    )

    remplirSelect(
        selectResponsable,
        enseignants.map(enseignant => ({ value: enseignant.id, label: enseignantLabel(enseignant) })),
        'Sélectionnez un responsable'
    )

    const disponibles = matieresDisponibles()
    remplirSelect(
        selectMatieres,
        disponibles.map(matiere => ({ value: matiere.id, label: matiereLabel(matiere) })),
        disponibles.length > 0 ? 'Sélectionnez une ressource' : 'Aucune ressource disponible'
    )

    setModalMode('nouvelle')
    modalEl.hidden = false
    inputCodePn.focus()
}

/** Ferme la modale d'ajout de ressource. */
function closeModal() {
    if (envoiEnCours) return
    modalEl.hidden = true
    showFormFeedback('')
    clearFormInvalid()
}

/** Envoie la création de la ressource à l'API. */
async function soumettreRessource(event) {
    event.preventDefault()
    if (envoiEnCours) return

    clearFormInvalid()
    showFormFeedback('')

    let payload = { annee: currentAnnee, mode: modalMode }

    if (modalMode === 'nouvelle') {
        const codePn = inputCodePn.value.trim()
        const nom = inputNom.value.trim()
        const semId = selectSemestre.value
        const perId = selectResponsable.value

        if (codePn === '' || codePn.length > 20) {
            inputCodePn.classList.add('invalid')
            showFormFeedback('Le code PN est obligatoire (20 caractères maximum).')
            return
        }
        if (nom === '' || nom.length > 32) {
            inputNom.classList.add('invalid')
            showFormFeedback("L'intitulé est obligatoire (32 caractères maximum).")
            return
        }
        if (semId === '') {
            selectSemestre.classList.add('invalid')
            showFormFeedback('Sélectionnez un semestre.')
            return
        }
        if (perId === '') {
            selectResponsable.classList.add('invalid')
            showFormFeedback('Sélectionnez un responsable.')
            return
        }

        payload = { ...payload, codePn, nom, semId, perId }
    } else {
        const matId = selectMatieres.value
        if (matId === '') {
            selectMatieres.classList.add('invalid')
            showFormFeedback('Sélectionnez une ressource existante.')
            return
        }

        payload = { ...payload, matId }
    }

    envoiEnCours = true
    modalSubmitBtn.disabled = true

    const { data, error, errorMessage, status } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/programmenational/ajouter-ressource', payload))

    envoiEnCours = false
    modalSubmitBtn.disabled = false

    if (status === 401) {
        window.location.assign('/login')
        return
    }

    if (error || !data) {
        showFormFeedback(errorMessage || "Impossible d'ajouter la ressource.")
        return
    }

    closeModal()
    editingKey = null

    setOccupe(true)
    showFeedback("Ajout de la ressource à la maquette…", 'info')
    await chargerConfiguration()
    updateToolbar()
    const ok = await chargerMaquette(currentAnnee, false)
    setOccupe(false)

    if (ok) {
        if (modalMode === 'nouvelle') {
            const matiere = matieres.find(item => item.id === String(data.matId))
            if (matiere) expanded.add(matiere.niveau)
        } else {
            const matiere = matieres.find(item => item.id === String(data.matId))
            if (matiere) expanded.add(matiere.niveau)
        }
        render()
        showFeedback(data.message || 'Ressource ajoutée à la maquette.', 'success')
    }
}

/* ---------- Modale de modification des informations d'une ressource ---------- */

/** Affiche ou masque le message d'erreur de la modale d'informations. */
function showInfosFeedback(message) {
    if (!message) {
        formInfosFeedbackEl.hidden = true
        formInfosFeedbackEl.textContent = ''
        return
    }

    formInfosFeedbackEl.textContent = message
    formInfosFeedbackEl.hidden = false
}

/** Nettoie les champs invalides de la modale d'informations. */
function clearInfosInvalid() {
    formInfosRessource.querySelectorAll('.invalid').forEach(el => el.classList.remove('invalid'))
}

/** Prépare et ouvre la modale de modification d'une ressource. */
function openInfosModal(ressource) {
    if (occupe || lectureSeule || !ressource) return

    infosMatId = ressource.matId
    formInfosRessource.reset()
    clearInfosInvalid()
    showInfosFeedback('')

    remplirSelect(
        selectEditSemestre,
        semestresDeLAnnee().map(semestre => ({
            value: semestre.id,
            label: `S${semestre.numero}`,
        })),
        'Sélectionnez un semestre'
    )

    remplirSelect(
        selectEditResponsable,
        enseignants.map(enseignant => ({ value: enseignant.id, label: enseignantLabel(enseignant) })),
        'Sélectionnez un responsable'
    )

    inputEditCodePn.value = ressource.codePn || ''
    inputEditNom.value = ressource.nom || ''
    selectEditSemestre.value = ressource.semId || ''
    selectEditResponsable.value = ressource.perId || ''

    modalInfosEl.hidden = false
    inputEditCodePn.focus()
}

/** Ferme la modale de modification d'une ressource. */
function closeInfosModal() {
    if (envoiInfosEnCours) return
    modalInfosEl.hidden = true
    infosMatId = null
    showInfosFeedback('')
    clearInfosInvalid()
}

/** Envoie la modification des informations de la ressource à l'API. */
async function soumettreInfosRessource(event) {
    event.preventDefault()
    if (envoiInfosEnCours || infosMatId === null) return

    clearInfosInvalid()
    showInfosFeedback('')

    const codePn = inputEditCodePn.value.trim()
    const nom = inputEditNom.value.trim()
    const semId = selectEditSemestre.value
    const perId = selectEditResponsable.value

    if (codePn === '' || codePn.length > 20) {
        inputEditCodePn.classList.add('invalid')
        showInfosFeedback('Le code PN est obligatoire (20 caractères maximum).')
        return
    }
    if (nom === '' || nom.length > 32) {
        inputEditNom.classList.add('invalid')
        showInfosFeedback("L'intitulé est obligatoire (32 caractères maximum).")
        return
    }
    if (semId === '') {
        selectEditSemestre.classList.add('invalid')
        showInfosFeedback('Sélectionnez un semestre.')
        return
    }
    if (perId === '') {
        selectEditResponsable.classList.add('invalid')
        showInfosFeedback('Sélectionnez un responsable.')
        return
    }

    const matId = infosMatId
    envoiInfosEnCours = true
    modalInfosSubmitBtn.disabled = true

    const { data, error, errorMessage, status } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/programmenational/modifier-ressource', {
            annee: currentAnnee,
            matId,
            codePn,
            nom,
            semId,
            perId,
        }))

    envoiInfosEnCours = false
    modalInfosSubmitBtn.disabled = false

    if (status === 401) {
        window.location.assign('/login')
        return
    }

    if (error || !data) {
        showInfosFeedback(errorMessage || "Impossible de modifier la ressource.")
        return
    }

    const ancienNiveau = Number(toutesLesRessources().find(item => item.matId === matId)?.niveau) || 0
    closeInfosModal()
    editingKey = null

    setOccupe(true)
    showFeedback('Modification de la ressource…', 'info')
    await chargerConfiguration()
    const ok = await chargerMaquette(currentAnnee, false)
    setOccupe(false)

    if (ok) {
        if (ancienNiveau > 0) expanded.add(ancienNiveau)
        const nouveauNiveau = niveauDeRessource(matId)
        if (nouveauNiveau > 0) expanded.add(nouveauNiveau)
        render()
        showFeedback(data.message || 'Ressource modifiée.', 'success')
    }
}

/** Renvoie le niveau d'une ressource à partir de son identifiant. */
function niveauDeRessource(matId) {
    const ressource = toutesLesRessources().find(item => item.matId === matId)
    if (ressource?.niveau !== undefined) return Number(ressource.niveau)
    const matiere = matieres.find(item => item.id === matId)
    return Number(matiere?.niveau) || 0
}

/* ---------- Événements ---------- */

/** Branche les événements de la page. */
function bindEvents() {
    attachSelecter(yearSelect, () => ({
        items: annees,
        formatLabel: item => item.label,
        valueOf: item => item.value,
        selectedValue: currentAnnee,
        onSelect: item => {
            if (occupe) {
                setSelecterLabel(yearSelect, formatAnnee(currentAnnee))
                return
            }
            changerAnnee(Number(item.value))
        },
    }))

    btnAjouterAnnee.addEventListener('click', ajouterAnneeSuivante)
    btnAjouterRessource.addEventListener('click', openModal)

    arrayEl.addEventListener('click', event => {
        const cible = event.target.closest('[data-action]')
        if (!cible || occupe) return

        const action = cible.dataset.action

        if (action === 'toggle-niveau') {
            const niveau = Number(cible.dataset.niveau)
            if (expanded.has(niveau)) expanded.delete(niveau)
            else expanded.add(niveau)
            render()
            return
        }

        if (action === 'modifier') {
            if (lectureSeule) return
            const cle = cible.dataset.key
            if (editingKey === cle) return
            if (editingKey && !window.confirm('Des modifications ne sont pas enregistrées. Continuer les annulera.')) return

            editingKey = cle
            hideFeedback()
            render()
            const premierInput = arrayEl.querySelector('.ressource-card.edition .heures-input, .ressource-card .heures-input')
            premierInput?.focus()
            return
        }

        if (action === 'modifier-infos') {
            if (lectureSeule) return
            const ressource = toutesLesRessources().find(item => cleRessource(item) === cible.dataset.key)
            if (!ressource) return
            if (editingKey && !window.confirm('Des modifications ne sont pas enregistrées. Continuer les annulera.')) return
            editingKey = null
            hideFeedback()
            render()
            openInfosModal(ressource)
            return
        }

        if (action === 'annuler') {
            editingKey = null
            hideFeedback()
            render()
            return
        }

        if (action === 'enregistrer') enregistrerRessource(cible.dataset.key)
    })

    arrayEl.addEventListener('keydown', event => {
        const cible = event.target.closest('[data-action="toggle-niveau"]')
        if (!cible) return
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault()
            cible.click()
        }
    })

    arrayEl.addEventListener('input', event => {
        const input = event.target.closest('.heures-input')
        if (!input) return

        input.classList.remove('invalid')
        const carte = input.closest('.ressource-card')
        if (carte) recalculerTotalBloc(carte, input.dataset.bloc)
    })

    formRessource.addEventListener('submit', soumettreRessource)

    modeButtons.forEach(button => {
        button.addEventListener('click', () => setModalMode(button.dataset.ajoutMode))
    })

    modalCloseBtn.addEventListener('click', closeModal)
    modalCancelBtn.addEventListener('click', closeModal)

    modalEl.addEventListener('click', event => {
        if (event.target === modalEl) closeModal()
    })

    formInfosRessource.addEventListener('submit', soumettreInfosRessource)
    modalInfosCloseBtn.addEventListener('click', closeInfosModal)
    modalInfosCancelBtn.addEventListener('click', closeInfosModal)

    modalInfosEl.addEventListener('click', event => {
        if (event.target === modalInfosEl) closeInfosModal()
    })

    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return
        if (!modalEl.hidden) closeModal()
        if (!modalInfosEl.hidden) closeInfosModal()
    })

    ;[inputCodePn, inputNom, selectSemestre, selectResponsable, selectMatieres].forEach(field => {
        field.addEventListener('input', () => field.classList.remove('invalid'))
        field.addEventListener('change', () => field.classList.remove('invalid'))
    })

    ;[inputEditCodePn, inputEditNom, selectEditSemestre, selectEditResponsable].forEach(field => {
        field.addEventListener('input', () => field.classList.remove('invalid'))
        field.addEventListener('change', () => field.classList.remove('invalid'))
    })
}

/* ---------- Initialisation ---------- */

/** Charge la configuration puis la maquette de l'année courante. */
async function init() {
    if (!await chargerConfiguration(true)) return

    if (annees.length === 0) annees = [{ value: currentAnnee, label: formatAnnee(currentAnnee) }]

    updateToolbar()
    bindEvents()

    setOccupe(true)
    showFeedback(`Chargement de l'année ${formatAnnee(currentAnnee)}…`, 'info')
    const ok = await chargerMaquette(currentAnnee, true)
    setOccupe(false)
    if (ok) hideFeedback()
}

await init()
