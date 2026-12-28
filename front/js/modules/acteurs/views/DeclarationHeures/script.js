import apiHelper from "../../../../api/index.js"
import { guardViewAccess } from "../../access.js"

const ACCESS_ROLES = ['101', '201', '502', '503', '504']
await guardViewAccess(ACCESS_ROLES)

/**
 * Vue « Déclaration des heures des enseignants ».
 *
 * La table ENSEIGNER est l'unique source : chaque carte correspond aux heures
 * d'un mois pour une ressource classique (CM / TD / TP) ou pour un stage
 * (2A / 3A). Les brouillons restent locaux jusqu'à leur enregistrement ; les
 * déclarations rejetées affichent leur motif et peuvent être supprimées ou
 * remises en attente selon le rôle.
 *
 * Accès : admin (101), validateur (201) et enseignants (502 à 504).
 * L'admin consulte toutes les fiches en lecture seule.
 * Le validateur choisit un enseignant et peut valider, modifier,
 * rejeter ou annuler un rejet. Les autres rôles accèdent directement à leur
 * propre fiche lorsqu'ils sont enseignants. Seuls les rôles 502 et 504 peuvent
 * déclarer des heures de stage.
 *
 * @author  joang
 * @version 1.0
 */

/** Profil de l'utilisateur connecté et identifiants de ses rôles (chaînes). */
const user = apiHelper.getUser()
const roleIds = (Array.isArray(user?.roles) ? user.roles : []).map(r => String(r?.ROL_ID ?? r?.id ?? r))
const myId = String(user?.PER_ID ?? user?.id ?? '')

/** Références DOM de la barre d'outils et de la liste des cartes. */
const arrayEl = document.querySelector('.array')
const feedbackEl = document.querySelector('.feedback')
const lectureSeuleEl = document.querySelector('.lecture-seule')
const ensGroup = document.getElementById('ens-group')
const ensSelect = document.getElementById('ens-select')
const tipEl = document.getElementById('tip')
const btnNouvelle = document.getElementById('btn-nouvelle')
const btnExport = document.getElementById('btn-export')
const modeButtons = Array.from(document.querySelectorAll('.mode-btn'))

/** Dix mois de l'année universitaire (septembre à juin), dans l'ordre d'affichage. */
const ACADEMIC_MONTHS = [
    { value: '09', label: 'Septembre' },
    { value: '10', label: 'Octobre' },
    { value: '11', label: 'Novembre' },
    { value: '12', label: 'Décembre' },
    { value: '01', label: 'Janvier' },
    { value: '02', label: 'Février' },
    { value: '03', label: 'Mars' },
    { value: '04', label: 'Avril' },
    { value: '05', label: 'Mai' },
    { value: '06', label: 'Juin' },
]

/** Libellés affichés pour chaque statut, y compris le brouillon local. */
const STATUT_LABELS = {
    'non-envoye': 'Non envoyé',
    'en_attente': 'En attente',
    'validee': 'Validée',
    'rejetee': 'Rejetée',
}

/** Classes CSS du badge de statut pour chaque statut. */
const STATUT_CLASSES = {
    'non-envoye': 'non-envoye',
    'en_attente': 'en-attente',
    'validee': 'valide',
    'rejetee': 'refuse',
}

/** Libellés des cellules d'heures (cours et stages). */
const HEURES_LABELS = {
    'CM': 'CM',
    'TD': 'TD',
    'TP': 'TP',
    'STAGE_2A': 'Stage 2A',
    'STAGE_3A': 'Stage 3A',
}

/** Date de référence pour calculer l'année universitaire courante. */
const today = new Date()
const currentYear = today.getFullYear()

/** Rôles enseignants (502 à 504) : seuls eux peuvent déclarer des heures. */
const TEACHER_ROLES = ['502', '503', '504']
/** Rôles autorisés à déclarer des heures de stage. */
const STAGE_ROLES = ['502', '504']

/** Admin (101) : consultation de tous les enseignants. */
const isAdmin = roleIds.includes('101')
/** Validateur (201) : peut valider, modifier et rejeter les déclarations. */
const isValidator = roleIds.includes('201')
/** Admin et validateur disposent du sélecteur de tous les enseignants. */
const canReadAll = isAdmin || isValidator

/**
 * État local de la vue :
 * - current_ens : enseignant affiché (ou l'utilisateur pour un enseignant seul) ;
 * - ens_list : enseignants renvoyés par getallens ;
 * - resource_list : ressources assignées à l'enseignant courant ;
 * - lines_list : déclarations enregistrées de l'enseignant courant ;
 * - draft : brouillon local non encore envoyé ;
 * - editing_key / editing_backup : carte en cours d'édition et sauvegarde des heures ;
 * - refresh_seq : jeton anti-courses pour ignorer les réponses obsolètes ;
 * - mode : filtre d'affichage Toutes / Cours / Stages.
 */
let current_ens = null
let ens_list = []
let resource_list = []
let lines_list = []
let draft = null
let editing_key = null
let editing_backup = null
let refresh_seq = 0
let mode = 'toutes'

/** Échappe un texte avant insertion dans du HTML. */
function escapeHtml(texte) {
    return String(texte ?? '').replace(/[&<>"']/g, caractere => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caractere])
}

/**
 * Année de début de l'année universitaire (septembre à août).
 *
 * @returns {number}
 */
function academicStartYear() {
    return today.getMonth() + 1 >= 9 ? currentYear : currentYear - 1
}

/**
 * Mois universitaire courant (septembre à juin), au format MM.
 * Juillet et août retombent sur septembre.
 *
 * @returns {string}
 */
function currentMonthValue() {
    const month = today.getMonth() + 1
    return month >= 9 || month <= 6 ? String(month).padStart(2, '0') : '09'
}

/**
 * Période AAAA-MM correspondant à un mois de l'année universitaire en cours.
 *
 * @param {string} month Mois sur deux chiffres.
 * @returns {string}
 */
function periodePourMois(month) {
    const annee = Number(month) >= 9 ? academicStartYear() : academicStartYear() + 1
    return `${annee}-${month}`
}

/**
 * Formate le nom d'un enseignant pour l'affichage : « Prénom NOM ».
 *
 * @param {object} ens Enseignant renvoyé par l'API.
 * @returns {string}
 */
function displayEns(ens) {
    return `${ens?.prenom ?? ''} ${String(ens?.nom ?? '').toUpperCase()}`.trim()
}

/**
 * Indique si l'enseignant peut déclarer des heures de stage.
 *
 * Le drapeau stageAutorise fourni par le back est prioritaire ; à défaut,
 * on vérifie les rôles cibles (502, 504).
 *
 * @param {object|null} ens Enseignant ciblé.
 * @returns {boolean}
 */
function stageAutorise(ens) {
    if (!ens) return false
    if (typeof ens.stageAutorise === 'boolean') return ens.stageAutorise

    return (Array.isArray(ens.roles) ? ens.roles : []).some(role => STAGE_ROLES.includes(String(role)))
}

/**
 * Indique si l'enseignant possède un rôle de déclarant (502 à 504).
 *
 * Un compte sans rôle enseignant ne peut ni déclarer ni être propriétaire
 * d'une déclaration.
 *
 * @param {object|null} ens Enseignant ciblé.
 * @returns {boolean}
 */
function aRoleEnseignant(ens) {
    if (!ens) return false

    const roles = Array.isArray(ens.roles) ? ens.roles.map(String) : []
    return roles.some(role => TEACHER_ROLES.includes(role))
}

/** Indique si l'enseignant sélectionné est l'utilisateur connecté. */
function isSelfTarget() {
    return Boolean(current_ens && String(current_ens.id) === myId)
}

/**
 * Indique si l'utilisateur est le propriétaire enseignant de la fiche
 * (même personne et rôle enseignant). Sert à distinguer ses propres
 * déclarations de celles d'autrui.
 *
 * @returns {boolean}
 */
function estProprietaireDeclaration() {
    return isSelfTarget() && aRoleEnseignant(current_ens)
}

/** Indique si l'utilisateur peut agir en validateur sur la fiche affichée. */
function canValidateCurrent() {
    return Boolean(current_ens) && isValidator && !isAdmin
}

/**
 * Indique si l'utilisateur peut créer une déclaration pour la cible.
 *
 * La cible doit avoir un rôle enseignant ; un validateur peut déclarer pour
 * tous, un enseignant uniquement pour lui-même. L'admin est en lecture seule.
 *
 * @returns {boolean}
 */
function peutCreerPourCible() {
    if (!current_ens || !aRoleEnseignant(current_ens)) return false
    if (isAdmin) return false
    if (isValidator) return true

    return isSelfTarget()
}

/**
 * Construit une clé unique pour identifier une carte (enseignant, période,
 * nature et ressource). Sert à retrouver la carte en cours d'édition.
 *
 * @param {object} line Ligne ENSEIGNER exposée par l'API.
 * @returns {string}
 */
function cleCarte(line) {
    const estStage = estStageLine(line)

    return [
        String(line?.id ?? ''),
        String(line?.periode ?? ''),
        estStage ? 'Stage' : 'Cours',
        estStage ? '' : String(line?.resource ?? ''),
    ].join('|')
}

/** Annule l'état d'édition en cours (clé et sauvegarde des heures). */
function resetEdition() {
    editing_key = null
    editing_backup = null
}

/**
 * Convertit une saisie d'heures en nombre décimal.
 *
 * Accepte une virgule ou un point, jusqu'à deux décimales, entre 0 et 999.99.
 * Une saisie vide vaut zéro.
 *
 * @param {string|number} value Texte ou nombre saisi.
 * @returns {number|null} Nombre valide, ou null si la saisie est invalide.
 */
function parseHeures(value) {
    const texte = String(value ?? '').trim().replace(',', '.')
    if (texte === '') return 0
    if (!/^\d{1,3}(?:\.\d{1,2})?$/.test(texte)) return null

    const nombre = Number(texte)
    if (!Number.isFinite(nombre) || nombre < 0 || nombre > 999.99) return null

    return Math.round(nombre * 100) / 100
}

/**
 * Formate un nombre d'heures pour l'affichage (sans zéros inutiles).
 *
 * @param {string|number} value Valeur à afficher.
 * @returns {string}
 */
function formatHeures(value) {
    const nombre = Number(String(value ?? '').replace(',', '.'))
    if (!Number.isFinite(nombre)) return ''

    const arrondi = Math.round(nombre * 100) / 100
    if (Number.isInteger(arrondi)) return String(arrondi)

    return arrondi.toFixed(2).replace(/0$/, '').replace('.', ',')
}

/** Indique si une ligne de déclaration correspond à un stage. */
function estStageLine(line) {
    return String(line?.nature ?? '').toLowerCase() === 'stage'
}

/** Libellé complet du mois d'une période AAAA-MM. */
function moisLabel(line) {
    const mois = String(line?.periode ?? '').split('-')[1] ?? ''
    return ACADEMIC_MONTHS.find(item => item.value === mois)?.label ?? ''
}

/**
 * Extrait de quoi identifier une déclaration pour les actions API
 * (validation, rejet, suppression, annulation de rejet).
 *
 * @param {object} line Ligne ENSEIGNER exposée par l'API.
 * @returns {{id: string, resource: string|null, periode: string, nature: string}}
 */
function linePayload(line) {
    const estStage = estStageLine(line)

    return {
        id: String(line.id ?? current_ens?.id ?? ''),
        resource: estStage ? null : line.resource,
        periode: line.periode,
        nature: estStage ? 'Stage' : 'Cours',
    }
}

/**
 * Lit et valide les heures saisies dans les cellules éditables d'une carte.
 *
 * @param {HTMLElement} l Carte .decl-block concernée.
 * @param {boolean} estStage Vrai pour une carte de stage (colonnes Stage 2A/3A).
 * @returns {{heures?: Object<string, number>, error?: string}}
 */
function readHeuresFromLine(l, estStage) {
    const labels = estStage ? ['STAGE_2A', 'STAGE_3A'] : ['CM', 'TD', 'TP']
    const heures = {}

    for (const label of labels) {
        const input = l.querySelector(`.decl-line input[data-label="${label}"]`)
        if (!input) {
            heures[label] = 0
            continue
        }

        const valeur = parseHeures(input.value)
        if (valeur === null) return { error: `Heures invalides pour ${HEURES_LABELS[label]} : saisissez un nombre positif avec au plus 2 décimales.` }

        heures[label] = valeur
    }

    if (Object.values(heures).reduce((sum, valeur) => sum + valeur, 0) <= 0) return { error: 'Renseignez au moins une heure.' }

    return { heures }
}

/**
 * Crée un bouton d'action stylé pour une carte.
 *
 * @param {string} label Texte du bouton.
 * @param {string} className Classe de couleur (btn-primary, btn-danger...).
 * @param {string} icon Classe bootstrap-icons du bouton.
 * @param {(button: HTMLButtonElement) => void} onClick Gestionnaire de clic.
 * @returns {HTMLButtonElement}
 */
function actionButton(label, className, icon, onClick) {
    const button = document.createElement('button')
    button.type = 'button'
    button.className = `btn ${className} btn-sm`
    button.innerHTML = `<i class="bi ${icon}"></i> ${escapeHtml(label)}`
    button.addEventListener('click', () => onClick(button))

    return button
}

const selecterEl = document.createElement('div')
selecterEl.className = 'selecter global-selecter'
document.body.appendChild(selecterEl)

let activeAnchor = null

/** Ferme le sélecteur flottant. */
function closeSelecter() {
    if (activeAnchor) activeAnchor.classList.remove('open')
    activeAnchor = null
    selecterEl.classList.remove('open')
    selecterEl.innerHTML = ''
}

/** Met à jour le libellé visible d'un champ de sélection. */
function setSelecterLabel(anchor, texte) {
    const label = anchor?.querySelector('p:not(.picker-icon)')
    if (label) label.textContent = texte
}

/**
 * Ouvre le sélecteur flottant sous (ou au-dessus de) son champ.
 *
 * @param {HTMLElement} anchor  Champ de sélection.
 * @param {object}      options Éléments, formatage et action de sélection.
 */
function openSelecter(anchor, options) {
    if (activeAnchor === anchor) {
        closeSelecter()
        return
    }

    closeSelecter()

    const items = Array.isArray(options.items) ? options.items : []
    if (items.length === 0) return

    const formatLabel = options.formatLabel || (item => String(item?.label ?? item))
    const valueOf = options.valueOf || (item => item?.value ?? item?.id ?? item)
    const selectedValue = options.selectedValue

    activeAnchor = anchor
    anchor.classList.add('open')
    selecterEl.innerHTML = ''

    let selectedEl = null

    items.forEach(item => {
        const element = document.createElement('p')
        element.className = 'selecter-item'
        if (item?.estVacataire) element.classList.add('est-vacataire')
        element.textContent = formatLabel(item)

        if (selectedValue !== null && selectedValue !== undefined && String(valueOf(item)) === String(selectedValue)) {
            element.classList.add('selected')
            selectedEl = element
        }

        element.addEventListener('click', () => {
            setSelecterLabel(anchor, formatLabel(item))
            closeSelecter()
            if (typeof options.onSelect === 'function') options.onSelect(item)
        })

        selecterEl.appendChild(element)
    })

    // Légende affichée au bas de la liste dès qu'un vacataire y figure.
    if (items.some(item => item?.estVacataire)) {
        const legende = document.createElement('div')
        legende.className = 'legende-selecter'

        const pastille = document.createElement('span')
        pastille.className = 'pastille-vacataire'

        const texte = document.createElement('span')
        texte.textContent = 'Enseignant vacataire'

        legende.append(pastille, texte)
        selecterEl.appendChild(legende)
    }

    selecterEl.classList.add('open')

    const rect = anchor.getBoundingClientRect()
    const largeur = Math.min(Math.max(rect.width, 180), Math.max(120, window.innerWidth - 16))
    let gauche = rect.left
    if (gauche + largeur > window.innerWidth - 8) gauche = window.innerWidth - largeur - 8
    gauche = Math.max(8, gauche)

    const espaceDessous = window.innerHeight - rect.bottom - 8
    const espaceDessus = rect.top - 8
    const ouvrirAuDessus = espaceDessous < 160 && espaceDessus > espaceDessous
    const maxHauteur = Math.max(90, Math.min(300, ouvrirAuDessus ? espaceDessus : espaceDessous))
    const hauteur = Math.min(selecterEl.scrollHeight, maxHauteur)

    selecterEl.style.width = `${largeur}px`
    selecterEl.style.left = `${gauche}px`
    selecterEl.style.maxHeight = `${maxHauteur}px`
    selecterEl.style.top = `${ouvrirAuDessus ? rect.top - hauteur - 2 : rect.bottom + 2}px`

    if (selectedEl) selectedEl.scrollIntoView({ block: 'nearest' })
}

/**
 * Branche un champ de sélection sur une source d'options évaluée à l'ouverture.
 *
 * @param {HTMLElement} anchor     Champ de sélection.
 * @param {Function}    getOptions Fonction renvoyant les options du sélecteur.
 */
function attachSelecter(anchor, getOptions) {
    if (!anchor) return

    anchor.setAttribute('role', 'button')
    anchor.setAttribute('tabindex', '0')

    anchor.addEventListener('click', event => {
        event.stopPropagation()
        if (anchor.classList.contains('disabled')) return

        const options = typeof getOptions === 'function' ? getOptions() : getOptions
        if (!options || !Array.isArray(options.items) || options.items.length === 0) return

        openSelecter(anchor, options)
    })

    anchor.addEventListener('keydown', event => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault()
            anchor.click()
        }
    })
}

// Fermeture au clic extérieur, au défilement et au redimensionnement.
document.addEventListener('click', event => {
    if (!activeAnchor) return
    if (activeAnchor.contains(event.target) || selecterEl.contains(event.target)) return
    closeSelecter()
})

window.addEventListener('scroll', event => {
    if (!activeAnchor) return
    if (selecterEl.contains(event.target)) return
    closeSelecter()
}, true)

window.addEventListener('resize', () => {
    if (activeAnchor) closeSelecter()
})

/** Affiche un message sous la barre d'outils. */
function showFeedback(message, type = 'info') {
    feedbackEl.textContent = message
    feedbackEl.className = `feedback ${type}`
    feedbackEl.hidden = false
}

/** Masque le message de retour. */
function hideFeedback() {
    feedbackEl.hidden = true
    feedbackEl.textContent = ''
}

/**
 * Met à jour la visibilité et l'activation du bouton « Nouvelle déclaration »
 * et de l'emplacement du bouton d'export tableur (réservé au 201).
 */
function updateCreateButton() {
    const autorise = Boolean(current_ens) && peutCreerPourCible()
    btnNouvelle.hidden = !autorise
    btnNouvelle.disabled = draft !== null || editing_key !== null
    btnNouvelle.title = btnNouvelle.disabled ? "Terminez la déclaration en cours avant d'en créer une nouvelle." : ''

    // Emplacement de l'export tableur du responsable des heures : en attente du modèle de tableur.
    btnExport.hidden = !(isValidator && !isAdmin) || !current_ens
    btnExport.disabled = true
    btnExport.title = "Export tableur : disponible prochainement (modèle de tableur à venir)."
}

/**
 * Construit la carte DOM d'une déclaration (brouillon ou ligne existante).
 *
 * Les boutons et la possibilité d'éditer les heures dépendent du statut de
 * la ligne et des droits de l'utilisateur sur la fiche affichée :
 * - brouillon local : Enregistrer / Annuler, tout est éditable ;
 * - validateur sur en_attente : Valider, Modifier, puis Supprimer si c'est
 *   sa propre déclaration, sinon Rejeter ;
 * - validateur sur validee : Modifier ; sur rejetee : Annuler le rejet ;
 * - propriétaire enseignant sur rejetee : Supprimer.
 *
 * @param {object} line Déclaration (ligne ENSEIGNER ou brouillon local).
 * @returns {HTMLElement} Élément .decl-block prêt à être inséré dans .array.
 */
function createLine(line) {
    // Statut effectif, droits d'édition et boutons autorisés pour cette carte.
    const statut = line.statut || 'non-envoye'
    const isDraft = statut === 'non-envoye'
    const validationPossible = !isDraft && canValidateCurrent()
    const key = cleCarte(line)
    const enEdition = validationPossible && editing_key === key && (statut === 'en_attente' || statut === 'validee')
    const hoursEditable = isDraft || enEdition
    const estProprietaire = estProprietaireDeclaration()
    const peutAnnulerRejet = validationPossible && statut === 'rejetee'
    const peutSupprimer = !isDraft && !validationPossible && !peutAnnulerRejet && estProprietaire && statut === 'rejetee'

    // Un brouillon démarre avec toutes ses cellules à zéro.
    if (!line.heures || typeof line.heures !== 'object') line.heures = {}
    if (isDraft) for (const label of ['CM', 'TD', 'TP', 'STAGE_2A', 'STAGE_3A']) if (line.heures[label] == null) line.heures[label] = 0

    // Nature courante de la carte (Cours ou Stage), modifiable sur un brouillon.
    let currentStage = estStageLine(line)

    const bloc = document.createElement('section')
    bloc.className = `decl-block statut-${statut}${enEdition ? ' en-edition' : ''}`
    bloc.dataset.key = key

    // En-tête : nature, ressource, mois/année et pastille de statut.
    const header = document.createElement('header')
    header.className = 'decl-header'

    const titre = document.createElement('div')
    titre.className = 'decl-title'

    const natureChip = document.createElement('span')
    natureChip.className = 'decl-chip'
    natureChip.textContent = currentStage ? 'Stage' : 'Cours'

    const nom = document.createElement('span')
    nom.className = 'decl-resource'
    nom.textContent = isDraft ? 'Nouvelle déclaration' : (currentStage ? 'Stage' : (line.resourceNom || line.resource || 'Ressource'))

    const meta = document.createElement('span')
    meta.className = 'decl-meta'
    if (!isDraft) {
        const annee = String(line.periode ?? '').split('-')[0] ?? ''
        const libelleMois = moisLabel(line)
        meta.textContent = [libelleMois, annee].filter(Boolean).join(' ') || String(line.periode ?? '')
    }

    titre.append(natureChip, nom)

    const sousTitre = document.createElement('div')
    sousTitre.className = 'decl-sub'

    const chip = document.createElement('span')
    chip.className = `statut-chip statut-${STATUT_CLASSES[statut] ?? 'non-envoye'}`
    chip.textContent = STATUT_LABELS[statut] ?? 'Non envoyé'

    sousTitre.append(meta, chip)
    header.append(titre, sousTitre)
    bloc.appendChild(header)

    const body = document.createElement('div')
    body.className = 'decl-body'
    bloc.appendChild(body)

    // Formulaire de saisie d'un brouillon : type, ressource, mois, année.
    let ressourceSelect = null
    let moisSelect = null
    let typeSelect = null

    if (isDraft) {
        const form = document.createElement('div')
        form.className = 'decl-form'
        form.innerHTML = `
            <label class="decl-field">
                <span>Type</span>
                <select name="type" class="decl-select">
                    <option value="0">Cours</option>
                    <option value="1">Stage</option>
                </select>
            </label>
            <label class="decl-field">
                <span>Ressource</span>
                <select name="ressource" class="decl-select"></select>
            </label>
            <label class="decl-field">
                <span>Mois</span>
                <select name="mois" class="decl-select"></select>
            </label>
            <div class="decl-field decl-field-static">
                <span>Année</span>
                <span class="year-value"></span>
            </div>
        `

        ressourceSelect = form.querySelector('select[name="ressource"]')
        moisSelect = form.querySelector('select[name="mois"]')
        typeSelect = form.querySelector('select[name="type"]')
        const yearValue = form.querySelector('.year-value')

        /**
         * Remplit la liste des ressources selon la nature de la carte.
         *
         * Pour un stage, une seule option « Stage » est affichée et le select est
         * désactivé ; sinon on propose les ressources assignées, plus la ressource
         * déjà déclarée si elle n'en fait plus partie.
         *
         * @param {string|null} selectedId Ressource à présélectionner.
         * @param {boolean} stageNow Vrai si la carte est de type Stage.
         * @returns {void}
         */
        function fillResources(selectedId, stageNow) {
            ressourceSelect.innerHTML = ''

            if (stageNow) {
                const opt = document.createElement('option')
                opt.value = ''
                opt.textContent = 'Stage'
                ressourceSelect.appendChild(opt)
                ressourceSelect.disabled = true
                return
            }

            const selected = selectedId == null ? '' : String(selectedId)
            const items = resource_list.map(res => ({ id: String(res.id), nom: res.nom ?? res.id }))

            if (selected && !items.some(res => res.id === selected)) items.push({ id: selected, nom: line.resourceNom || selected })

            if (items.length === 0) {
                const opt = document.createElement('option')
                opt.value = ''
                opt.textContent = 'Aucune ressource'
                ressourceSelect.appendChild(opt)
            } else {
                items.forEach(res => {
                    const opt = document.createElement('option')
                    opt.value = res.id
                    opt.textContent = res.nom
                    if (res.id === selected) opt.selected = true
                    ressourceSelect.appendChild(opt)
                })

                if (!selected) ressourceSelect.selectedIndex = 0
            }

            ressourceSelect.disabled = false
        }

        /** Met à jour l'en-tête du brouillon (nature, ressource, mois et année). */
        function updateHeader() {
            natureChip.textContent = currentStage ? 'Stage' : 'Cours'
            nom.textContent = currentStage ? 'Stage' : (ressourceSelect.selectedOptions?.[0]?.textContent || 'Nouvelle déclaration')

            const annee = Number(moisSelect.value) >= 9 ? academicStartYear() : academicStartYear() + 1
            yearValue.textContent = String(annee)

            const libelleMois = ACADEMIC_MONTHS.find(item => item.value === moisSelect.value)?.label ?? ''
            meta.textContent = `${libelleMois} ${annee}`.trim()
        }

        // Mois proposés : septembre à juin uniquement ; la ligne existante garde son mois.
        const monthValue = String(line.periode ?? '').split('-')[1] ?? ''
        ACADEMIC_MONTHS.forEach(m => {
            const opt = document.createElement('option')
            opt.value = m.value
            opt.textContent = m.label
            if (m.value === monthValue) opt.selected = true
            moisSelect.appendChild(opt)
        })

        if (!ACADEMIC_MONTHS.some(m => m.value === monthValue)) moisSelect.value = currentMonthValue()

        // Type figé pour une ligne enregistrée ; sur un brouillon, Stage n'est activé que pour les rôles 502/504.
        typeSelect.value = currentStage ? '1' : '0'
        if (!stageAutorise(current_ens) && !currentStage) {
            const stageOption = typeSelect.querySelector('option[value="1"]')
            if (stageOption) stageOption.disabled = true
        }

        fillResources(currentStage ? null : (line.resource ?? resource_list[0]?.id), currentStage)
        updateHeader()

        ressourceSelect.addEventListener('change', () => {
            if (!currentStage) line.resource = ressourceSelect.value
            updateHeader()
        })

        moisSelect.addEventListener('change', updateHeader)

        // Changement de type sur un brouillon : bascule Cours/Stage et reconstruit le tableau.
        typeSelect.addEventListener('change', () => {
            currentStage = typeSelect.value === '1'
            line.nature = currentStage ? 'Stage' : 'Cours'
            fillResources(currentStage ? null : (line.resource ?? resource_list[0]?.id), currentStage)
            updateHeader()
            renderTable()
        })

        body.appendChild(form)
    }

    // Tableau des heures : une colonne par type d'heures (CM/TD/TP ou Stage 2A/3A) et le total.
    const scroll = document.createElement('div')
    scroll.className = 'decl-scroll'

    const table = document.createElement('div')
    table.className = 'decl-table'

    const head = document.createElement('div')
    head.className = 'cours-row cours-head decl-head'

    const lineRow = document.createElement('div')
    lineRow.className = 'cours-row decl-line'

    /** Somme les heures affichées (saisie en cours ou valeurs enregistrées). */
    function totalCourant(labels) {
        return labels.reduce((total, label) => {
            if (hoursEditable) {
                const input = lineRow.querySelector(`input[data-label="${label}"]`)
                if (input) {
                    const parsed = parseHeures(input.value)
                    return total + (parsed === null ? 0 : parsed)
                }
            }

            const stored = Number(line.heures?.[label] ?? 0)
            return total + (Number.isFinite(stored) ? stored : 0)
        }, 0)
    }

    /** Met à jour l'affichage du total de la carte. */
    function updateTotal(labels) {
        const totalCell = lineRow.querySelector('[data-role="total"]')
        if (!totalCell) return

        totalCell.textContent = formatHeures(totalCourant(labels))
    }

    /**
     * (Re)construit le tableau des heures : en-têtes, cellules et total.
     *
     * Les cellules sont éditables pour un brouillon ou une carte en cours
     * d'édition ; le total est recalculé à chaque saisie.
     *
     * @returns {void}
     */
    function renderTable() {
        const labels = currentStage ? ['STAGE_2A', 'STAGE_3A'] : ['CM', 'TD', 'TP']

        table.classList.toggle('decl-table-stage', currentStage)
        table.style.setProperty('--cols', `repeat(${labels.length}, minmax(70px, 1fr)) 92px`)

        head.innerHTML = labels.map(label => `<div class="cell">${escapeHtml(HEURES_LABELS[label])}</div>`).join('') + '<div class="cell">Total</div>'
        lineRow.innerHTML = ''

        labels.forEach(label => {
            const cell = document.createElement('div')
            cell.className = 'cell'

            if (hoursEditable) {
                const input = document.createElement('input')
                input.type = 'text'
                input.inputMode = 'decimal'
                input.className = 'month-input'
                input.dataset.label = label
                input.value = formatHeures(line.heures?.[label] ?? 0)
                input.placeholder = '0'
                input.setAttribute('aria-label', `${HEURES_LABELS[label]} — ${nom.textContent}`)

                input.addEventListener('input', () => {
                    const parsed = parseHeures(input.value)
                    if (parsed === null) {
                        input.classList.add('invalid')
                        return
                    }

                    input.classList.remove('invalid')
                    line.heures[label] = parsed
                    updateTotal(labels)
                })
                input.addEventListener('focus', () => input.select())
                input.addEventListener('keydown', event => {
                    if (event.key === 'Enter') {
                        event.preventDefault()
                        input.blur()
                    }
                })

                cell.appendChild(input)
            } else cell.textContent = formatHeures(line.heures?.[label] ?? 0)

            lineRow.appendChild(cell)
        })

        const totalCell = document.createElement('div')
        totalCell.className = 'cell row-total'
        totalCell.dataset.role = 'total'
        lineRow.appendChild(totalCell)

        updateTotal(labels)
    }

    renderTable()
    scroll.append(table)
    table.append(head, lineRow)
    body.appendChild(scroll)

    // Motif affiché sous les heures pour une déclaration rejetée.
    if (statut === 'rejetee') {
        const motif = document.createElement('p')
        motif.className = 'motif'
        const strong = document.createElement('strong')
        strong.textContent = 'Motif du rejet : '
        motif.appendChild(strong)
        motif.appendChild(document.createTextNode(line.motif || 'Non précisé'))
        body.appendChild(motif)
    }

    // Boutons d'action selon le statut et les droits sur la fiche.
    const actions = document.createElement('div')
    actions.className = 'decl-actions'

    if (isDraft) {
        actions.appendChild(actionButton('Enregistrer', 'btn-primary', 'bi-check2', button => envoyerDraft(bloc, button)))
        actions.appendChild(actionButton('Annuler', 'btn-secondary', 'bi-x-lg', () => {
            draft = null
            hideFeedback()
            resetEdition()
            renderAll()
        }))
    } else if (enEdition) {
        actions.appendChild(actionButton('Enregistrer', 'btn-primary', 'bi-check2', button => enregistrerLine(line, bloc, button)))
        actions.appendChild(actionButton('Annuler', 'btn-secondary', 'bi-x-lg', () => annulerEdition(line)))
    } else if (validationPossible) {
        if (statut === 'en_attente') {
            actions.appendChild(actionButton('Valider', 'btn-primary', 'bi-check2', button => validerLine(line, button)))
            actions.appendChild(actionButton('Modifier', 'btn-secondary', 'bi-pencil', () => modifierLine(line)))
            if (estProprietaire) actions.appendChild(actionButton('Supprimer', 'btn-danger', 'bi-trash', button => supprimerLine(line, button)))
            else actions.appendChild(actionButton('Rejeter', 'btn-danger', 'bi-x-circle', button => ouvrirPopupRejet(line, button)))
        } else if (statut === 'validee') actions.appendChild(actionButton('Modifier', 'btn-secondary', 'bi-pencil', () => modifierLine(line)))
        else if (statut === 'rejetee') actions.appendChild(actionButton('Annuler', 'btn-secondary', 'bi-arrow-counterclockwise', button => annulerRejet(line, button)))
    } else if (peutSupprimer) actions.appendChild(actionButton('Supprimer', 'btn-danger', 'bi-trash', button => supprimerLine(line, button)))

    if (actions.children.length > 0) body.appendChild(actions)

    return bloc
}

/** Indique si une déclaration correspond au filtre actif (Toutes / Cours / Stages). */
function correspondAuMode(line) {
    if (mode === 'toutes') return true
    if (mode === 'stage') return estStageLine(line)

    return !estStageLine(line)
}

/**
 * Rend l'ensemble des cartes de l'enseignant courant.
 *
 * Le brouillon local éventuel est affiché en premier, suivi des lignes
 * enregistrées filtrées par le mode actif. Un message optionnel remplace
 * l'état vide standard.
 *
 * @param {string|null} message Message d'information à afficher à la place des cartes.
 * @returns {void}
 */
function renderAll(message = null) {
    arrayEl.innerHTML = ''
    arrayEl.classList.remove('busy')

    if (message) {
        const p = document.createElement('p')
        p.className = 'array-empty'
        p.textContent = message
        arrayEl.appendChild(p)
        updateCreateButton()
        return
    }

    // Le brouillon local est affiché en tête, avant les lignes enregistrées.
    if (draft) arrayEl.appendChild(createLine(draft))

    const visibles = lines_list.filter(correspondAuMode)
    visibles.forEach(line => arrayEl.appendChild(createLine(line)))

    if (!draft && visibles.length === 0) {
        const p = document.createElement('p')
        p.className = 'array-empty'
        if (!current_ens) p.textContent = 'Sélectionnez un enseignant pour consulter ses déclarations.'
        else if (lines_list.length === 0) p.textContent = 'Aucune déclaration pour cet enseignant.'
        else p.textContent = 'Aucune déclaration pour ce filtre.'
        arrayEl.appendChild(p)
    }

    updateCreateButton()

    // Place le focus sur la première cellule éditable lors d'une mise en édition.
    if (editing_key) {
        const input = arrayEl.querySelector('.decl-block.en-edition input[data-label]')
        if (input) input.focus()
    }
}

/**
 * Charge les ressources assignées à l'enseignant courant.
 *
 * Ignore la réponse si l'enseignant a changé entre-temps.
 *
 * @returns {Promise<void>}
 */
async function loadData() {
    if (!current_ens) {
        resource_list = []
        return
    }

    const ensId = String(current_ens.id)
    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/declarationheures/getresourcesassigned', { id: ensId }))

    if (!current_ens || String(current_ens.id) !== ensId) return

    if (error) {
        console.warn("Impossible de charger les ressources de l'enseignant : " + errorMessage)
        resource_list = []
        return
    }

    resource_list = Array.isArray(data) ? data.map(res => ({ id: String(res.id), nom: res.nom ?? res.id })) : []
}

/**
 * Charge les déclarations de l'enseignant courant et réaffiche la liste.
 *
 * En cas d'erreur, la liste est vidée et un message est affiché.
 *
 * @returns {Promise<void>}
 */
async function printLines() {
    if (!current_ens) return

    const ensId = String(current_ens.id)
    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/declarationheures/getlines', { id: ensId }))

    if (!current_ens || String(current_ens.id) !== ensId) return

    if (error) {
        console.warn('Impossible de charger les déclarations : ' + errorMessage)
        lines_list = []
        resetEdition()
        renderAll()
        showFeedback('Impossible de charger les déclarations : ' + (errorMessage || 'erreur inconnue'), 'error')
        return
    }

    lines_list = Array.isArray(data) ? data : []
    resetEdition()
    renderAll()
}

/**
 * Recharge les ressources puis les déclarations de l'enseignant courant.
 *
 * Un compteur de séquence permet d'ignorer les réponses d'un chargement
 * précédent lorsque l'utilisateur change rapidement d'enseignant.
 *
 * @returns {Promise<void>}
 */
async function refreshArray() {
    const seq = ++refresh_seq

    if (!current_ens) {
        resource_list = []
        lines_list = []
        draft = null
        resetEdition()
        renderAll()
        return
    }

    arrayEl.classList.add('busy')

    await loadData()
    if (seq !== refresh_seq) return

    await printLines()
    if (seq !== refresh_seq) return
}

/**
 * Applique la réponse d'une action (création, mise à jour, validation...).
 *
 * Si la réponse contient les lignes à jour, on réaffiche directement ;
 * sinon on recharge la fiche depuis l'API.
 *
 * @param {object|null} data Réponse de l'API.
 * @returns {void}
 */
function applyData(data) {
    resetEdition()

    if (data && Array.isArray(data.lignes)) {
        lines_list = data.lignes
        renderAll()
        return
    }

    refreshArray()
}

/**
 * Envoie le brouillon local via l'API de création.
 *
 * Valide la ressource et les heures avant l'envoi ; le bouton est désactivé
 * pendant la requête puis réactivé en cas d'échec.
 *
 * @param {HTMLElement} l Carte du brouillon.
 * @param {HTMLButtonElement} button Bouton « Enregistrer ».
 * @returns {Promise<void>}
 */
async function envoyerDraft(l, button) {
    if (!current_ens) return

    const typeSelect = l.querySelector('select[name="type"]')
    const ressourceSelect = l.querySelector('select[name="ressource"]')
    const moisSelect = l.querySelector('select[name="mois"]')
    const estStage = typeSelect.value === '1'
    const resource = estStage ? null : ressourceSelect.value

    if (!estStage && !resource) {
        showFeedback("Aucune ressource n'est sélectionnée.", 'error')
        return
    }

    const { heures, error } = readHeuresFromLine(l, estStage)
    if (error) {
        showFeedback(error, 'error')
        return
    }

    const body = {
        id: String(current_ens.id),
        resource,
        periode: periodePourMois(moisSelect.value),
        nature: estStage ? 'Stage' : 'Cours',
        heures,
    }

    button.disabled = true
    const { data, error: err, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/declarationheures/create', body))

    if (err) {
        if (button.isConnected) button.disabled = false
        showFeedback(errorMessage || "La déclaration n'a pas pu être envoyée.", 'error')
        return
    }

    draft = null
    applyData(data)
    showFeedback('Déclaration enregistrée et transmise pour validation.', 'success')
}

/**
 * Enregistre les modifications d'une déclaration existante.
 *
 * @param {object} line Déclaration en cours d'édition.
 * @param {HTMLElement} l Carte correspondante.
 * @param {HTMLButtonElement} button Bouton « Enregistrer ».
 * @returns {Promise<void>}
 */
async function enregistrerLine(line, l, button) {
    const estStage = estStageLine(line)
    const { heures, error } = readHeuresFromLine(l, estStage)
    if (error) {
        showFeedback(error, 'error')
        return
    }

    button.disabled = true
    const { data, error: err, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/declarationheures/update', { ...linePayload(line), heures }))

    if (err) {
        if (button.isConnected) button.disabled = false
        showFeedback(errorMessage || "La déclaration n'a pas pu être enregistrée.", 'error')
        return
    }

    applyData(data)
    showFeedback('Déclaration modifiée.', 'success')
}

/**
 * Passe une carte existante en mode édition et mémorise ses heures pour
 * permettre l'annulation.
 *
 * @param {object} line Déclaration à modifier.
 * @returns {void}
 */
function modifierLine(line) {
    hideFeedback()
    editing_key = cleCarte(line)
    editing_backup = {
        key: editing_key,
        heures: { ...(line.heures ?? {}) },
    }
    renderAll()
}

/**
 * Annule l'édition en cours et restaure les heures mémorisées.
 *
 * @param {object} line Déclaration en cours d'édition.
 * @returns {void}
 */
function annulerEdition(line) {
    if (editing_backup && editing_backup.key === cleCarte(line)) line.heures = { ...editing_backup.heures }

    resetEdition()
    hideFeedback()
    renderAll()
}

/**
 * Valide une déclaration en attente.
 *
 * @param {object} line Déclaration à valider.
 * @param {HTMLButtonElement} button Bouton « Valider ».
 * @returns {Promise<void>}
 */
async function validerLine(line, button) {
    button.disabled = true
    const { data, error: err, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/declarationheures/validate', linePayload(line)))

    if (err) {
        if (button.isConnected) button.disabled = false
        showFeedback(errorMessage || "La déclaration n'a pas pu être validée.", 'error')
        return
    }

    applyData(data)
    showFeedback('Déclaration validée.', 'success')
}

/**
 * Annule le rejet d'une déclaration : elle repasse en attente et son motif
 * est effacé (confirmation demandée).
 *
 * @param {object} line Déclaration rejetée.
 * @param {HTMLButtonElement} button Bouton « Annuler ».
 * @returns {Promise<void>}
 */
async function annulerRejet(line, button) {
    if (!window.confirm('Annuler le rejet et remettre cette déclaration en attente ?')) return

    button.disabled = true
    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/declarationheures/unreject', linePayload(line)))

    if (error) {
        if (button.isConnected) button.disabled = false
        showFeedback(errorMessage || "Le rejet n'a pas pu être annulé.", 'error')
        return
    }

    applyData(data)
    showFeedback('Rejet annulé : la déclaration est de nouveau en attente.', 'success')
}

/** Retire la popup de rejet du DOM. */
function fermerPopupRejet(overlay) {
    overlay?.remove()
}

/**
 * Ouvre la popup de rejet d'une déclaration.
 *
 * Le motif est obligatoire (2000 caractères maximum). La popup se ferme par
 * « Annuler », Échap ou clic sur l'arrière-plan ; après un rejet réussi, un
 * éventuel échec d'envoi du mail est signalé à l'utilisateur.
 *
 * @param {object} line Déclaration à rejeter.
 * @param {HTMLButtonElement} triggerButton Bouton « Rejeter » à réactiver à la fermeture.
 * @returns {void}
 */
function ouvrirPopupRejet(line, triggerButton) {
    document.querySelector('.modal-overlay')?.remove()

    const overlay = document.createElement('div')
    overlay.className = 'modal-overlay'
    overlay.innerHTML = `
        <div class="modal-rejet" role="dialog" aria-modal="true" aria-labelledby="rejet-titre">
            <h2 id="rejet-titre">Rejeter la déclaration</h2>
            <label for="rejet-motif">Motif du rejet (obligatoire)</label>
            <textarea id="rejet-motif" maxlength="2000" rows="5"></textarea>
            <p class="modal-error" hidden></p>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary btn-sm" data-action="annuler">Annuler</button>
                <button type="button" class="btn btn-danger btn-sm" data-action="confirmer">Confirmer</button>
            </div>
        </div>
    `

    const textarea = overlay.querySelector('#rejet-motif')
    const errorP = overlay.querySelector('.modal-error')
    const annulerBtn = overlay.querySelector('[data-action="annuler"]')
    const confirmerBtn = overlay.querySelector('[data-action="confirmer"]')

    /** Affiche un message d'erreur dans la popup. */
    function afficherErreur(message) {
        errorP.textContent = message
        errorP.hidden = false
    }

    /** Ferme la popup, retire l'écouteur clavier et réactive le bouton d'origine. */
    function close() {
        document.removeEventListener('keydown', onKeydown)
        fermerPopupRejet(overlay)
        if (triggerButton?.isConnected) triggerButton.disabled = false
    }

    /** Ferme la popup sur la touche Échap. */
    function onKeydown(event) {
        if (event.key === 'Escape') close()
    }

    annulerBtn.addEventListener('click', close)
    overlay.addEventListener('click', event => {
        if (event.target === overlay) close()
    })
    document.addEventListener('keydown', onKeydown)

    confirmerBtn.addEventListener('click', async () => {
        // Validation locale du motif avant l'appel API.
        const motif = textarea.value.trim()
        if (motif === '') {
            afficherErreur('Le motif de rejet est obligatoire.')
            textarea.focus()
            return
        }
        if (motif.length > 2000) {
            afficherErreur('Le motif de rejet est limité à 2000 caractères.')
            return
        }

        // Requête en cours : boutons désactivés pour éviter un double envoi.
        confirmerBtn.disabled = true
        annulerBtn.disabled = true
        errorP.hidden = true

        const { data, error, errorMessage } = await apiHelper.safe(() =>
            apiHelper.post('acteurs/declarationheures/reject', { ...linePayload(line), motif }))

        // Échec : la popup reste ouverte et affiche le message d'erreur.
        if (error) {
            confirmerBtn.disabled = false
            annulerBtn.disabled = false
            afficherErreur(errorMessage || "La déclaration n'a pas pu être rejetée.")
            return
        }

        // Succès : fermeture de la popup, signalement d'un éventuel échec du mail puis rechargement.
        document.removeEventListener('keydown', onKeydown)
        fermerPopupRejet(overlay)

        if (data?.emailEnvoye === false && data?.emailMessage) window.alert(data.emailMessage)

        applyData(data)
        showFeedback('Déclaration rejetée.', 'success')
    })

    document.body.appendChild(overlay)
    textarea.focus()
}

/**
 * Supprime une déclaration (après confirmation).
 *
 * @param {object} line Déclaration à supprimer.
 * @param {HTMLButtonElement} button Bouton « Supprimer ».
 * @returns {Promise<void>}
 */
async function supprimerLine(line, button) {
    if (!window.confirm('Supprimer cette déclaration ?')) return

    button.disabled = true
    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/declarationheures/delete', linePayload(line)))

    if (error) {
        if (button.isConnected) button.disabled = false
        showFeedback(errorMessage || "La déclaration n'a pas pu être supprimée.", 'error')
        return
    }

    applyData(data)
    showFeedback('Déclaration supprimée.', 'success')
}

/**
 * Normalise la liste des enseignants renvoyée par l'API (identifiants en
 * chaînes et rôles sous forme de tableau de chaînes).
 *
 * @param {Array<object>} data Données de getallens.
 * @returns {Array<object>}
 */
function normaliserEnseignants(data) {
    return (Array.isArray(data) ? data : []).map(ens => ({
        ...ens,
        id: String(ens.id ?? ens.PER_ID ?? ''),
        roles: Array.isArray(ens.roles) ? ens.roles.map(String) : [],
    }))
}

/**
 * Recharge la liste des enseignants pour vérifier les rôles à jour de la
 * cible (un rôle retiré ne doit pas laisser croire qu'une déclaration est
 * encore possible).
 *
 * @returns {Promise<boolean>} True si la liste a été rechargée.
 */
async function rechargerEnseignants() {
    const { data, error } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/declarationheures/getallens'))

    if (error || !Array.isArray(data)) return false

    ens_list = normaliserEnseignants(data)
    return true
}

/**
 * Sélectionne un enseignant et recharge sa fiche.
 *
 * Demande confirmation si un brouillon ou une édition est en cours, puis
 * vérifie que l'enseignant est toujours autorisé auprès de l'API avant
 * d'afficher ses déclarations.
 *
 * @param {object} ens Enseignant choisi dans le sélecteur.
 * @returns {Promise<void>}
 */
async function selectEns(ens) {
    if (current_ens && String(current_ens.id) === String(ens.id)) return

    if ((draft || editing_key) && current_ens) {
        const message = draft ? 'Le brouillon local sera abandonné. Continuer ?' : 'Les modifications en cours seront abandonnées. Continuer ?'
        if (!window.confirm(message)) {
            setSelecterLabel(ensSelect, displayEns(current_ens))
            return
        }
        draft = null
        resetEdition()
    }

    let cible = ens
    if (await rechargerEnseignants()) {
        cible = ens_list.find(item => item.id === String(ens.id)) ?? null
        if (!cible) {
            setSelecterLabel(ensSelect, current_ens ? displayEns(current_ens) : 'Sélectionnez un enseignant')
            showFeedback("Cet enseignant n'est plus disponible.", 'error')
            return
        }
    }

    hideFeedback()
    current_ens = cible
    setSelecterLabel(ensSelect, displayEns(cible))

    await refreshArray()
}

// Sélecteur d'enseignants de la barre d'outils.
attachSelecter(ensSelect, () => ({
    items: ens_list,
    formatLabel: item => displayEns(item),
    valueOf: item => item.id,
    selectedValue: current_ens?.id ?? null,
    onSelect: item => selectEns(item),
}))

// Filtre d'affichage Toutes / Cours / Stages.
modeButtons.forEach(bouton => bouton.addEventListener('click', () => {
    const nouveau = ['toutes', 'cours', 'stage'].includes(bouton.dataset.mode) ? bouton.dataset.mode : 'toutes'
    if (nouveau === mode) return

    mode = nouveau
    modeButtons.forEach(element => {
        const actif = element.dataset.mode === mode
        element.classList.toggle('active', actif)
        element.setAttribute('aria-selected', String(actif))
    })

    closeSelecter()
    renderAll()
}))

/**
 * Crée un brouillon local pour l'enseignant affiché.
 *
 * Le brouillon reste en mémoire tant qu'il n'est pas enregistré ou annulé ;
 * il est prérempli avec le mois universitaire courant et la première
 * ressource assignée (ou Stage si l'enseignant n'a que des stages autorisés).
 */
btnNouvelle.addEventListener('click', async () => {
    if (!current_ens || draft || editing_key) return
    if (!peutCreerPourCible()) return

    if (resource_list.length === 0) await loadData()
    if (!current_ens) return

    const stagePossible = stageAutorise(current_ens)
    if (resource_list.length === 0 && !stagePossible) {
        showFeedback("Aucune ressource n'est assignée à cet enseignant.", 'error')
        return
    }

    // Sans ressource assignée, le brouillon démarre en Stage si le rôle le permet.
    const commenceParStage = resource_list.length === 0 && stagePossible
    const month = currentMonthValue()

    hideFeedback()
    draft = {
        id: String(current_ens.id),
        periode: periodePourMois(month),
        resource: commenceParStage ? null : (resource_list[0]?.id ?? null),
        resourceNom: resource_list[0]?.nom ?? null,
        nature: commenceParStage ? 'Stage' : 'Cours',
        statut: 'non-envoye',
        motif: null,
        heures: { CM: 0, TD: 0, TP: 0, STAGE_2A: 0, STAGE_3A: 0 },
        total: 0,
    }

    renderAll()
    arrayEl.closest('.array-scroll').scrollTop = 0
    const input = arrayEl.querySelector('.decl-block.statut-non-envoye input[data-label]')
    if (input) input.focus()
})

/* ---------- Initialisation ---------- */

// Chargement initial : liste des enseignants puis fiche adaptée aux droits.
const { data: ensData, error: ensError, errorMessage: ensErrorMessage } = await apiHelper.safe(() =>
    apiHelper.get('acteurs/declarationheures/getallens'))

if (ensError) {
    console.warn('Impossible de charger la liste des enseignants : ' + ensErrorMessage)
}

ens_list = normaliserEnseignants(!ensError && Array.isArray(ensData) ? ensData : [])

// Admin (101) : bandeau de lecture seule affiché en permanence.
lectureSeuleEl.hidden = !isAdmin

// Admin et validateur : sélecteur visible, aucune fiche présélectionnée.
if (canReadAll) {
    ensGroup.hidden = false
    tipEl.hidden = true
    setSelecterLabel(ensSelect, 'Sélectionnez un enseignant')
    current_ens = null
    renderAll(ensError ? 'Impossible de charger la liste des enseignants.' : null)
} else {
    // Enseignants : fiche personnelle directe, sans sélecteur.
    ensGroup.hidden = true
    tipEl.hidden = false
    current_ens = ens_list.find(ens => ens.id === myId) ?? null

    // Fiche personnelle chargée directement, ou message si aucune fiche enseignant n'existe.
    if (current_ens) {
        setSelecterLabel(ensSelect, displayEns(current_ens))
        await refreshArray()
    } else {
        renderAll('Votre fiche enseignant est introuvable.')
    }
}
