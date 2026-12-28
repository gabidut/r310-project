import apiHelper from "../../../../api/index.js"
import { guardViewAccess } from "../../access.js"

await guardViewAccess(['101', '201'])

/**
 * Vue « Affectation des enseignants aux ressources ».
 *
 * Le responsable des heures (201) répartit librement les heures des matières
 * entre les enseignants, les natures de cours, les semestres et les mois.
 * Le brouillon n'existe qu'en mémoire : il n'est envoyé à l'API qu'au clic sur
 * « Enregistrer », qui synchronise alors les lignes de l'année universitaire
 * (table ENSEIGNER). L'administrateur (101) consulte la page en lecture seule.
 *
 * Accès : 101 (lecture seule), 201 (lecture et écriture).
 */

/** Tolérance sur les comparaisons d'heures. */
const EPSILON = 0.005

/** Mois de l'année universitaire, dans l'ordre d'affichage. */
const MOIS = [
    { num: '09', label: 'Sept.' },
    { num: '10', label: 'Oct.' },
    { num: '11', label: 'Nov.' },
    { num: '12', label: 'Déc.' },
    { num: '01', label: 'Janv.' },
    { num: '02', label: 'Févr.' },
    { num: '03', label: 'Mars' },
    { num: '04', label: 'Avr.' },
    { num: '05', label: 'Mai' },
    { num: '06', label: 'Juin' },
]

/** Mois des semestres impairs (S1, S3, S5). */
const MOIS_IMPAIRS = ['09', '10', '11', '12', '01']

/** Mois des semestres pairs (S2, S4, S6). */
const MOIS_PAIRS = ['02', '03', '04', '05', '06']

/* ---------- Références DOM ---------- */

const arrayEl = document.querySelector('.array')
const feedbackEl = document.querySelector('.feedback')
const lectureSeuleEl = document.querySelector('.lecture-seule')
const modeButtons = Array.from(document.querySelectorAll('.mode-btn'))
const yearSelect = document.getElementById('year-select')
const repriseSelect = document.getElementById('reprise-select')
const repriseGroup = document.getElementById('reprise-group')
const btnReprendre = document.getElementById('btn-reprendre')
const btnEnregistrer = document.getElementById('btn-enregistrer')

/* ---------- État de la page ---------- */

let lectureSeule = false
let annees = []
let matieres = []
let matieresParId = new Map()
let cibles = {}
let enseignants = []
let enseignantsParId = new Map()
let types = []
let typesParId = new Map()
let typesCours = []
let typesStage = []
let semestres = []
let semestresParId = new Map()

let currentAnnee = null
let repriseSource = null
let mode = 'cours'
let occupe = false
let saving = false

let draft = { cours: [], stages: [] }
let pendingCours = new Map()
let pendingStage = { perId: null, typeId: null }
let expanded = new Set()

/* ---------- Petits utilitaires ---------- */

/** Arrondit une valeur au centième. */
function round2(valeur) {
    return Math.round((Number(valeur) + Number.EPSILON) * 100) / 100
}

/** Échappe un texte avant insertion dans du HTML. */
function escapeHtml(texte) {
    return String(texte ?? '').replace(/[&<>"']/g, caractere => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caractere])
}

/** Formate un nombre d'heures (sans zéros inutiles). */
function formatHeures(valeur) {
    const nombre = round2(Number(valeur) || 0)
    if (Number.isInteger(nombre)) return String(nombre)

    return nombre.toFixed(2).replace(/0$/, '').replace('.', ',')
}

/** Formate un écart signé. */
function formatEcart(valeur) {
    const ecart = round2(Number(valeur) || 0)
    if (Math.abs(ecart) <= EPSILON) return '0 h'

    return `${ecart > 0 ? '+' : '-'}${formatHeures(Math.abs(ecart))} h`
}

/** Classe CSS d'un écart. */
function classeEcart(ecart) {
    if (Math.abs(ecart) <= EPSILON) return 'ecart-zero'
    return ecart > 0 ? 'ecart-positif' : 'ecart-negatif'
}

/** Libellé d'une année universitaire. */
function formatAnnee(valeur) {
    const annee = Number(valeur)
    const trouvee = annees.find(item => Number(item.value) === annee)
    if (trouvee) return trouvee.label

    return Number.isFinite(annee) ? `${annee}-${annee + 1}` : ''
}

/** Libellé d'un enseignant. */
function enseignantLabel(perId) {
    const enseignant = enseignantsParId.get(String(perId))
    if (!enseignant) return String(perId ?? '')

    return `${enseignant.prenom} ${enseignant.nom.toUpperCase()}`
}

/** Libellé d'une nature de cours. */
function typeLabel(typeId) {
    return typesParId.get(Number(typeId))?.libelle ?? String(typeId ?? '')
}

/** Numéro du semestre (1 à 6), ou null si inconnu. */
function semestreNumero(semId) {
    const semestre = semestresParId.get(String(semId))
    if (semestre) return semestre.numero

    const correspondance = /_S(\d+)$/.exec(String(semId))
    return correspondance ? Number(correspondance[1]) : null
}

/** Semestres de l'année universitaire courante, triés. */
function semestresDisponibles() {
    return semestres.filter(semestre => Number(semestre.annee) === Number(currentAnnee)).sort((a, b) => a.numero - b.numero)
}

/** Clé d'identité d'une ligne de cours du brouillon. */
function cleCours(ligne) {
    return `${ligne.matId}|${ligne.perId}|${ligne.typeId}|${ligne.semId}`
}

/** Clé d'identité d'une ligne de stage du brouillon. */
function cleStage(ligne) {
    return `${ligne.perId}|${ligne.typeId}`
}

/** Mois calendaire (AAAA-MM) d'un mois de l'année universitaire. */
function anneeMois(annee, mois) {
    return ['09', '10', '11', '12'].includes(mois) ? `${annee}-${mois}` : `${annee + 1}-${mois}`
}

/** Indique si un mois appartient à la parité d'un semestre. */
function moisAutorise(mois, numeroSemestre) {
    if (!numeroSemestre) return false

    return numeroSemestre % 2 === 0 ? MOIS_PAIRS.includes(mois) : MOIS_IMPAIRS.includes(mois)
}

/* ---------- Accès au brouillon ---------- */

/** Lignes de cours d'une matière. */
function lignesCoursMatiere(matId) {
    return draft.cours.filter(ligne => ligne.matId === matId)
}

/** Total d'une ligne de cours (somme de ses mois). */
function totalLigne(ligne) {
    return round2(Object.values(ligne.mois || {}).reduce((somme, heures) => somme + (Number(heures) || 0), 0))
}

/** Total affecté à une matière. */
function totalMatiere(matId) {
    return round2(lignesCoursMatiere(matId).reduce((somme, ligne) => somme + totalLigne(ligne), 0))
}

/** Total des heures de stage. */
function totalStages() {
    return round2(draft.stages.reduce((somme, ligne) => somme + (Number(ligne.heures) || 0), 0))
}

/**
 * Cible d'une matière pour l'année en cours : somme des heures adaptées de la
 * maquette si elle existe pour cette année, sinon MAT_NB_HEURE en secours.
 */
function cibleMatiere(matiere) {
    const parAnnee = cibles[String(currentAnnee)]
    if (parAnnee && Object.prototype.hasOwnProperty.call(parAnnee, matiere.id)) return Number(parAnnee[matiere.id]) || 0

    return Number(matiere.heures) || 0
}

/** Statut d'une matière selon son total et son volume prévu. */
function statutPour(total, prevu) {
    if (prevu > 0 && total > prevu + EPSILON) return 'depassement'
    if (Math.abs(total - prevu) <= EPSILON) return 'couvert'

    return 'non_couvert'
}

/** Colonnes de mois à afficher pour une matière. */
function moisColonnesMatiere(matId) {
    const parites = new Set()

    for (const ligne of lignesCoursMatiere(matId)) {
        const numero = semestreNumero(ligne.semId)
        if (numero !== null && numero % 2 === 0) parites.add('pair')
        else parites.add('impair')
    }

    // Matière vide : on affiche par défaut les mois d'un semestre impair (S1).
    if (parites.size === 0) parites.add('impair')

    return MOIS.filter(mois => (MOIS_PAIRS.includes(mois.num) ? parites.has('pair') : parites.has('impair'))).map(mois => ({ ...mois, key: anneeMois(currentAnnee, mois.num) }))
}

/** Signature normalisée du brouillon, utilisée pour détecter les modifications. */
function draftSignature() {
    const cours = draft.cours.map(ligne => {
        const mois = {}
        for (const cle of Object.keys(ligne.mois || {}).filter(cle => Number(ligne.mois[cle]) > 0).sort()) mois[cle] = round2(Number(ligne.mois[cle]))

        return {
            matId: ligne.matId,
            perId: ligne.perId,
            typeId: Number(ligne.typeId),
            semId: ligne.semId,
            mois,
        }
    }).filter(ligne => Object.keys(ligne.mois).length > 0).sort((a, b) => cleCours(a).localeCompare(cleCours(b)))

    const stages = draft.stages.map(ligne => ({
        perId: ligne.perId,
        typeId: Number(ligne.typeId),
        heures: round2(Number(ligne.heures) || 0),
    })).filter(ligne => ligne.heures > 0).sort((a, b) => cleStage(a).localeCompare(cleStage(b)))

    return JSON.stringify({ cours, stages })
}

let savedSignature = ''

/** Indique si le brouillon diffère des données enregistrées. */
function isDirty() {
    return draftSignature() !== savedSignature
}

/** Remplace le brouillon par les lignes renvoyées par l'API. */
function applyServerData(cours, stages) {
    draft = {
        cours: (Array.isArray(cours) ? cours : []).map(ligne => {
            const mois = {}
            for (const [cle, heures] of Object.entries(ligne.mois || {})) {
                const valeur = round2(Number(heures) || 0)
                if (valeur > 0) mois[cle] = valeur
            }

            return {
                matId: String(ligne.matId),
                perId: String(ligne.perId),
                typeId: Number(ligne.typeId),
                semId: String(ligne.semId),
                mois,
            }
        }).filter(ligne => Object.keys(ligne.mois).length > 0),

        stages: (Array.isArray(stages) ? stages : []).map(ligne => ({
            perId: String(ligne.perId),
            typeId: Number(ligne.typeId),
            heures: round2(Number(ligne.heures) || 0),
        })).filter(ligne => ligne.heures > 0)
    }

    savedSignature = draftSignature()
}

/** Lignes à envoyer à l'API (une entrée par mois et par stage). */
function construireLignes() {
    const lignes = []

    for (const ligne of draft.cours) {
        for (const [mois, heures] of Object.entries(ligne.mois || {})) {
            const valeur = round2(Number(heures) || 0)
            if (valeur <= 0) continue

            lignes.push({
                matId: ligne.matId,
                perId: ligne.perId,
                typeId: Number(ligne.typeId),
                semId: ligne.semId,
                anneeMois: mois,
                heures: valeur,
            })
        }
    }

    for (const ligne of draft.stages) {
        const valeur = round2(Number(ligne.heures) || 0)
        if (valeur <= 0) continue

        lignes.push({
            matId: null,
            semId: null,
            perId: ligne.perId,
            typeId: Number(ligne.typeId),
            anneeMois: `${currentAnnee}-09`,
            heures: valeur,
        })
    }

    return lignes
}

/** Nombre de lignes du brouillon qui ne portent aucune heure. */
function compterLignesSansHeures() {
    const cours = draft.cours.filter(ligne => totalLigne(ligne) <= 0).length
    const stages = draft.stages.filter(ligne => round2(Number(ligne.heures) || 0) <= 0).length

    return cours + stages
}

/* ---------- Sélecteur flottant ---------- */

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
    const label = anchor.querySelector('p:not(.picker-icon)')
    if (label) label.textContent = texte
}

/** Crée un champ de sélection. */
function creerSelecteurAncre(placeholder, extraClass = '') {
    const anchor = document.createElement('div')
    anchor.className = 'select_pers' + (extraClass ? ` ${extraClass}` : '')
    anchor.innerHTML = `<p class="select-label">${escapeHtml(placeholder)}</p><p class="picker-icon">&gt;</p>`

    return anchor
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

/** Crée un sélecteur d'ajout de ligne. */
function creerSelecteurAjout(items, formatLabel, valueOf, getSelectedValue, placeholder, onSelect, extraClass = '') {
    const anchor = creerSelecteurAncre(placeholder, extraClass)
    const initiale = getSelectedValue()
    if (initiale !== null && initiale !== undefined) {
        const item = items.find(element => String(valueOf(element)) === String(initiale))
        if (item) setSelecterLabel(anchor, formatLabel(item))
    }

    attachSelecter(anchor, () => ({
        items,
        formatLabel,
        valueOf,
        selectedValue: getSelectedValue(),
        onSelect: item => onSelect(valueOf(item), item),
    }))

    return anchor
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

/* ---------- Messages et barre d'outils ---------- */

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

/** Active ou désactive les interactions pendant une opération réseau. */
function setOccupe(valeur) {
    occupe = Boolean(valeur)
    arrayEl.classList.toggle('busy', occupe)
    updateToolbar()
}

/** Met à jour les libellés et l'état des contrôles. */
function updateToolbar() {
    setSelecterLabel(yearSelect, currentAnnee ? formatAnnee(currentAnnee) : 'Sélectionnez une année')
    setSelecterLabel(repriseSelect, repriseSource ? formatAnnee(repriseSource) : 'Sélectionnez une année')

    lectureSeuleEl.hidden = !lectureSeule
    repriseGroup.hidden = lectureSeule

    btnReprendre.disabled = lectureSeule || occupe || !repriseSource || Number(repriseSource) === Number(currentAnnee)
    btnReprendre.title = !repriseSource ? 'Sélectionnez une année à reprendre' : ''

    const modifie = isDirty()
    btnEnregistrer.disabled = lectureSeule || occupe || !modifie || !currentAnnee

    if (lectureSeule) btnEnregistrer.title = "Accès administrateur en lecture seule : l'enregistrement est réservé au responsable des heures."
    else if (occupe) btnEnregistrer.title = 'Opération en cours…'
    else if (!modifie) btnEnregistrer.title = 'Aucune modification à enregistrer'
    else btnEnregistrer.title = ''
}

/* ---------- Chargement des données ---------- */

/** Charge les affectations enregistrées d'une année. */
async function chargerAnnee(annee) {
    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/affectationressource/lignes', { annee }))

    if (currentAnnee !== annee) return false

    if (error) {
        applyServerData([], [])
        expanded = new Set()
        render()
        updateToolbar()
        showFeedback(errorMessage || `Impossible de charger les affectations de l'année ${formatAnnee(annee)}.`, 'error')
        return false
    }

    applyServerData(data?.cours, data?.stages)
    expanded = new Set()
    render()
    updateToolbar()

    return true
}

/** Change d'année après confirmation en cas de brouillon modifié. */
async function demanderChangementAnnee(valeur) {
    if (occupe) {
        updateToolbar()
        return
    }

    const annee = Number(valeur)
    if (!Number.isFinite(annee) || annee === currentAnnee) {
        updateToolbar()
        return
    }

    if (isDirty() && !window.confirm(`Le brouillon de l'année ${formatAnnee(currentAnnee)} contient des modifications non enregistrées. Changer d'année les abandonnera. Continuer ?`)) {
        updateToolbar()
        return
    }

    currentAnnee = annee
    repriseSource = null
    pendingCours.clear()
    pendingStage = { perId: null, typeId: null }
    closeSelecter()
    updateToolbar()

    setOccupe(true)
    showFeedback(`Chargement des affectations de l'année ${formatAnnee(annee)}…`, 'info')
    const ok = await chargerAnnee(annee)
    setOccupe(false)
    if (ok) hideFeedback()
}

/* ---------- Rendu ---------- */

/** Reconstruit entièrement la zone de tableaux. */
function render() {
    closeSelecter()
    arrayEl.innerHTML = ''

    if (!currentAnnee) {
        arrayEl.innerHTML = '<p class="array-empty">Sélectionnez une année scolaire.</p>'
        return
    }

    if (mode === 'cours') renderCours()
    else renderStages()
}

/** Rendu de l'onglet « Cours ». */
function renderCours() {
    if (matieres.length === 0) {
        arrayEl.innerHTML = '<p class="array-empty">Aucune matière n\'est disponible.</p>'
        return
    }

    for (const matiere of matieres) arrayEl.appendChild(construireBlocMatiere(matiere))
}

/** Construit une matière et son tableau dépliable. */
function construireBlocMatiere(matiere) {
    const lignes = trierLignesCours(lignesCoursMatiere(matiere.id))
    const colonnes = moisColonnesMatiere(matiere.id)
    const total = totalMatiere(matiere.id)
    const prevu = cibleMatiere(matiere)
    const statut = statutPour(total, prevu)
    const ouvert = expanded.has(matiere.id)
    const ecart = round2(total - prevu)

    const bloc = document.createElement('section')
    bloc.className = `matiere-block${ouvert ? ' open' : ''}${statut === 'depassement' ? ' en-depassement' : ''}`
    bloc.dataset.matId = matiere.id

    const header = document.createElement('div')
    header.className = 'matiere-header'
    header.setAttribute('role', 'button')
    header.setAttribute('tabindex', '0')
    header.setAttribute('aria-expanded', String(ouvert))
    header.innerHTML = `
        <span class="chevron"><i class="bi bi-chevron-right"></i></span>
        <span class="mat-nom"><span class="mat-code">${escapeHtml(matiere.id)}</span>${escapeHtml(matiere.nom)}</span>
    `

    const body = document.createElement('div')
    body.className = 'matiere-body'
    body.hidden = !ouvert

    const table = document.createElement('div')
    table.className = 'cours-table'
    table.style.setProperty('--month-count', String(colonnes.length))

    const scroll = document.createElement('div')
    scroll.className = 'cours-scroll'

    const head = document.createElement('div')
    head.className = 'cours-row cours-head'
    head.innerHTML = `
        <div class="cell cell-ens">Enseignant</div>
        <div class="cell">Nature</div>
        <div class="cell">Semestre</div>
        ${colonnes.map(colonne => `<div class="cell">${escapeHtml(colonne.label)}</div>`).join('')}
        <div class="cell">Total</div>
        <div class="cell"></div>
    `
    scroll.appendChild(head)

    for (const ligne of lignes) scroll.appendChild(construireLigneCours(ligne, colonnes))

    const totalRow = document.createElement('div')
    totalRow.className = 'cours-row cours-total-row'
    totalRow.innerHTML = `
        <div class="cell cours-total-label">Total des heures</div>
        ${colonnes.map(colonne => {
            const somme = round2(lignes.reduce((cumul, ligne) => cumul + (Number(ligne.mois[colonne.key]) || 0), 0))
            return `<div class="cell month-total" data-mois-key="${escapeHtml(colonne.key)}">${escapeHtml(formatHeures(somme))}</div>`
        }).join('')}
        <div class="cell grand-total" data-role="mat-total">${escapeHtml(formatHeures(total))} h</div>
        <div class="cell"></div>
    `
    scroll.appendChild(totalRow)

    const footer = document.createElement('div')
    footer.className = 'cours-footer'
    footer.innerHTML = `
        <strong data-role="mat-total-label">Total affecté : ${escapeHtml(formatHeures(total))} h / ${escapeHtml(formatHeures(prevu))} h prévues</strong>
        <span class="ecart-chip ${classeEcart(ecart)}" data-role="mat-ecart">${escapeHtml(Math.abs(ecart) <= EPSILON ? 'Écart : 0 h' : `Écart : ${formatEcart(ecart)}`)}</span>
        <span class="mat-alerte" data-role="mat-alerte"${statut === 'depassement' ? '' : ' hidden'}>Le total dépasse les heures prévues de ${escapeHtml(formatHeures(Math.max(0, total - prevu)))} h.</span>
    `

    if (!lectureSeule) footer.appendChild(construireAjoutCours(matiere.id))

    table.appendChild(scroll)
    body.appendChild(table)
    body.appendChild(footer)
    bloc.appendChild(header)
    bloc.appendChild(body)

    return bloc
}

/** Construit une ligne de cours éditable. */
function construireLigneCours(ligne, colonnes) {
    const cle = cleCours(ligne)
    const numero = semestreNumero(ligne.semId)
    const total = totalLigne(ligne)

    const row = document.createElement('div')
    row.className = 'cours-row cours-line'
    row.dataset.lineKey = cle

    const cellules = [
        `<div class="cell cell-ens" title="${escapeHtml(enseignantLabel(ligne.perId))}">${escapeHtml(enseignantLabel(ligne.perId))}</div>`,
        `<div class="cell cell-type">${escapeHtml(typeLabel(ligne.typeId))}</div>`,
        `<div class="cell cell-sem">${escapeHtml(numero ? `S${numero}` : '—')}</div>`,
    ]

    for (const colonne of colonnes) {
        if (!moisAutorise(colonne.num, numero)) {
            cellules.push('<div class="cell cell-na">—</div>')
            continue
        }

        const valeur = Number(ligne.mois[colonne.key]) || 0
        const texte = valeur > 0 ? formatHeures(valeur) : ''
        const lecture = lectureSeule ? ' readonly' : ''
        cellules.push(`
            <div class="cell">
                <input type="text" inputmode="decimal" class="month-input"
                    data-line-key="${escapeHtml(cle)}"
                    data-annee-mois="${escapeHtml(colonne.key)}"
                    value="${escapeHtml(texte)}"
                    placeholder="0"
                    aria-label="${escapeHtml(`${colonne.label} — ${enseignantLabel(ligne.perId)}`)}"${lecture}>
            </div>
        `)
    }

    cellules.push(`<div class="cell row-total" data-role="line-total">${escapeHtml(formatHeures(total))} h</div>`)
    cellules.push(lectureSeule ? '<div class="cell"></div>' : `<div class="cell cell-action"><button type="button" class="btn-delete" data-action="supprimer-cours" data-line-key="${escapeHtml(cle)}" title="Supprimer la ligne" aria-label="Supprimer la ligne"><i class="bi bi-trash"></i></button></div>`)

    row.innerHTML = cellules.join('')

    return row
}

/** Construit la zone d'ajout d'une ligne de cours. */
function construireAjoutCours(matId) {
    const pending = pendingPourMatiere(matId)
    const zone = document.createElement('div')
    zone.className = 'cours-add'

    const label = document.createElement('span')
    label.className = 'add-label'
    label.textContent = 'Ajouter une ligne :'
    zone.appendChild(label)

    const bouton = document.createElement('button')
    bouton.type = 'button'
    bouton.className = 'btn btn-secondary btn-sm btn-add'
    bouton.dataset.action = 'ajouter-cours'
    bouton.dataset.matId = matId
    bouton.innerHTML = '<i class="bi bi-plus-lg"></i> Ajouter'

    const majBouton = () => {
        const pret = Boolean(pending.perId && pending.typeId && pending.semId)
        bouton.disabled = !pret
        bouton.title = pret ? '' : 'Sélectionnez un enseignant, une nature de cours et un semestre.'
    }

    const enseignant = creerSelecteurAjout(
        enseignants,
        item => enseignantLabel(item.id),
        item => item.id,
        () => pending.perId,
        'Enseignant',
        valeur => { pending.perId = valeur; majBouton() },
        'select-add select-ens'
    )

    const nature = creerSelecteurAjout(
        typesCours,
        item => item.libelle,
        item => String(item.id),
        () => pending.typeId,
        'Nature',
        valeur => { pending.typeId = Number(valeur); majBouton() },
        'select-add'
    )

    const semestre = creerSelecteurAjout(
        semestresDisponibles(),
        item => `S${item.numero}`,
        item => item.id,
        () => pending.semId,
        'Semestre',
        valeur => { pending.semId = valeur; majBouton() },
        'select-add'
    )

    zone.append(enseignant, nature, semestre, bouton)
    majBouton()

    return zone
}

/** Rendu de l'onglet « Stages ». */
function renderStages() {
    const table = document.createElement('div')
    table.className = 'stage-table'

    const scroll = document.createElement('div')
    scroll.className = 'stage-scroll'

    const head = document.createElement('div')
    head.className = 'stage-row stage-head'
    head.innerHTML = `
        <div class="cell cell-ens">Enseignant</div>
        <div class="cell">Type de stage</div>
        <div class="cell">Heures</div>
        <div class="cell"></div>
    `
    scroll.appendChild(head)

    for (const ligne of trierLignesStage(draft.stages)) scroll.appendChild(construireLigneStage(ligne))

    const totalRow = document.createElement('div')
    totalRow.className = 'stage-row stage-total-row'
    totalRow.innerHTML = `
        <div class="cell stage-total-label">Total des heures de stage</div>
        <div class="cell grand-total" data-role="stage-total">${escapeHtml(formatHeures(totalStages()))} h</div>
        <div class="cell"></div>
    `
    scroll.appendChild(totalRow)

    const footer = document.createElement('div')
    footer.className = 'stage-footer'
    footer.innerHTML = '<span class="stage-note">Les stages ne sont rattachés ni à une matière ni à un semestre : les heures sont globales à l\'année.</span>'
    if (!lectureSeule) footer.appendChild(construireAjoutStage())

    table.appendChild(scroll)
    table.appendChild(footer)
    arrayEl.appendChild(table)
}

/** Construit une ligne de stage éditable. */
function construireLigneStage(ligne) {
    const cle = cleStage(ligne)
    const valeur = Number(ligne.heures) > 0 ? formatHeures(ligne.heures) : ''
    const lecture = lectureSeule ? ' readonly' : ''

    const row = document.createElement('div')
    row.className = 'stage-row stage-line'
    row.dataset.stageKey = cle
    row.innerHTML = `
        <div class="cell cell-ens" title="${escapeHtml(enseignantLabel(ligne.perId))}">${escapeHtml(enseignantLabel(ligne.perId))}</div>
        <div class="cell">${escapeHtml(typeLabel(ligne.typeId))}</div>
        <div class="cell">
            <input type="text" inputmode="decimal" class="stage-heures-input"
                data-stage-key="${escapeHtml(cle)}"
                value="${escapeHtml(valeur)}"
                placeholder="0"
                aria-label="${escapeHtml(`Heures de stage — ${enseignantLabel(ligne.perId)}`)}"${lecture}>
        </div>
        <div class="cell cell-action">${lectureSeule ? '' : `<button type="button" class="btn-delete" data-action="supprimer-stage" data-stage-key="${escapeHtml(cle)}" title="Supprimer la ligne" aria-label="Supprimer la ligne"><i class="bi bi-trash"></i></button>`}</div>
    `

    return row
}

/** Construit la zone d'ajout d'une ligne de stage. */
function construireAjoutStage() {
    const pending = pendingStage
    const zone = document.createElement('div')
    zone.className = 'stage-add'

    const label = document.createElement('span')
    label.className = 'add-label'
    label.textContent = 'Ajouter un stage :'
    zone.appendChild(label)

    const bouton = document.createElement('button')
    bouton.type = 'button'
    bouton.className = 'btn btn-secondary btn-sm btn-add'
    bouton.dataset.action = 'ajouter-stage'
    bouton.innerHTML = '<i class="bi bi-plus-lg"></i> Ajouter'

    const majBouton = () => {
        const pret = Boolean(pending.perId && pending.typeId)
        bouton.disabled = !pret
        bouton.title = pret ? '' : 'Sélectionnez un enseignant et un type de stage.'
    }

    const enseignant = creerSelecteurAjout(
        enseignants,
        item => enseignantLabel(item.id),
        item => item.id,
        () => pending.perId,
        'Enseignant',
        valeur => { pending.perId = valeur; majBouton() },
        'select-add select-ens'
    )

    const type = creerSelecteurAjout(
        typesStage,
        item => item.libelle,
        item => String(item.id),
        () => pending.typeId,
        'Type de stage',
        valeur => { pending.typeId = Number(valeur); majBouton() },
        'select-add'
    )

    zone.append(enseignant, type, bouton)
    majBouton()

    return zone
}

/** Trie les lignes de cours pour un affichage stable. */
function trierLignesCours(lignes) {
    return [...lignes].sort((a, b) => {
        const semestreA = semestreNumero(a.semId) ?? 0
        const semestreB = semestreNumero(b.semId) ?? 0

        return (semestreA - semestreB) || (Number(a.typeId) - Number(b.typeId)) || enseignantLabel(a.perId).localeCompare(enseignantLabel(b.perId), 'fr')
    })
}

/** Trie les lignes de stage pour un affichage stable. */
function trierLignesStage(lignes) {
    return [...lignes].sort((a, b) => typeLabel(a.typeId).localeCompare(typeLabel(b.typeId), 'fr') || enseignantLabel(a.perId).localeCompare(enseignantLabel(b.perId), 'fr'))
}

/* ---------- Mise à jour fine des totaux ---------- */

/** Récupère le bloc d'une matière. */
function trouverBlocMatiere(matId) {
    return Array.from(arrayEl.querySelectorAll('.matiere-block')).find(bloc => bloc.dataset.matId === matId) ?? null
}

/** Applique le statut visuel d'une matière. */
function appliquerStatutBloc(bloc, statut, total, prevu) {
    bloc.classList.toggle('en-depassement', statut === 'depassement')

    const alerte = bloc.querySelector('[data-role="mat-alerte"]')
    if (alerte) {
        alerte.hidden = statut !== 'depassement'
        alerte.textContent = statut === 'depassement' ? `Le total dépasse les heures prévues de ${formatHeures(Math.max(0, total - prevu))} h.` : ''
    }
}

/** Recalcule les totaux d'une matière sans reconstruire le tableau. */
function refreshMatiereTotaux(matId) {
    const bloc = trouverBlocMatiere(matId)
    if (!bloc) return

    const matiere = matieresParId.get(matId)
    const prevu = matiere ? cibleMatiere(matiere) : 0
    const lignes = lignesCoursMatiere(matId)
    const total = totalMatiere(matId)
    const statut = statutPour(total, prevu)

    appliquerStatutBloc(bloc, statut, total, prevu)

    for (const ligne of lignes) {
        const row = Array.from(bloc.querySelectorAll('.cours-line')).find(element => element.dataset.lineKey === cleCours(ligne))
        const cellule = row?.querySelector('[data-role="line-total"]')
        if (cellule) cellule.textContent = `${formatHeures(totalLigne(ligne))} h`
    }

    bloc.querySelectorAll('.month-total').forEach(cellule => {
        const cle = cellule.dataset.moisKey
        const somme = round2(lignes.reduce((cumul, ligne) => cumul + (Number(ligne.mois[cle]) || 0), 0))
        cellule.textContent = formatHeures(somme)
    })

    const grandTotal = bloc.querySelector('[data-role="mat-total"]')
    if (grandTotal) grandTotal.textContent = `${formatHeures(total)} h`

    const libelle = bloc.querySelector('[data-role="mat-total-label"]')
    if (libelle) libelle.textContent = `Total affecté : ${formatHeures(total)} h / ${formatHeures(prevu)} h prévues`

    const ecart = round2(total - prevu)
    const puce = bloc.querySelector('[data-role="mat-ecart"]')
    if (puce) {
        puce.className = `ecart-chip ${classeEcart(ecart)}`
        puce.textContent = Math.abs(ecart) <= EPSILON ? 'Écart : 0 h' : `Écart : ${formatEcart(ecart)}`
    }
}

/** Met à jour le total général des stages. */
function refreshStageTotaux() {
    const cellule = arrayEl.querySelector('[data-role="stage-total"]')
    if (cellule) cellule.textContent = `${formatHeures(totalStages())} h`
}

/* ---------- Édition du brouillon ---------- */

/** Récupère (ou crée) les sélections en attente d'une matière. */
function pendingPourMatiere(matId) {
    if (!pendingCours.has(matId)) pendingCours.set(matId, { perId: null, typeId: null, semId: null })

    return pendingCours.get(matId)
}

/** Ajoute une ligne de cours au brouillon. */
function ajouterLigneCours(matId) {
    if (lectureSeule || occupe) return

    const pending = pendingCours.get(matId)
    if (!pending || !pending.perId || !pending.typeId || !pending.semId) return

    const cle = `${matId}|${pending.perId}|${pending.typeId}|${pending.semId}`
    if (draft.cours.some(ligne => cleCours(ligne) === cle)) {
        window.alert('Cette ligne existe déjà : même enseignant, même nature et même semestre pour cette matière.')
        return
    }

    draft.cours.push({
        matId,
        perId: pending.perId,
        typeId: Number(pending.typeId),
        semId: pending.semId,
        mois: {},
    })

    pendingCours.set(matId, { perId: null, typeId: null, semId: null })
    expanded.add(matId)
    render()
    updateToolbar()

    const row = Array.from(arrayEl.querySelectorAll('.cours-line')).find(element => element.dataset.lineKey === cle)
    row?.querySelector('.month-input')?.focus()
}

/** Supprime une ligne de cours du brouillon. */
function supprimerLigneCours(cle) {
    if (lectureSeule || occupe) return

    const index = draft.cours.findIndex(ligne => cleCours(ligne) === cle)
    if (index === -1) return

    draft.cours.splice(index, 1)
    render()
    updateToolbar()
}

/** Ajoute une ligne de stage au brouillon. */
function ajouterStage() {
    if (lectureSeule || occupe) return
    if (!pendingStage.perId || !pendingStage.typeId) return

    const cle = `${pendingStage.perId}|${pendingStage.typeId}`
    if (draft.stages.some(ligne => cleStage(ligne) === cle)) {
        window.alert('Ce stage est déjà affecté à cet enseignant.')
        return
    }

    draft.stages.push({
        perId: pendingStage.perId,
        typeId: Number(pendingStage.typeId),
        heures: 0,
    })

    pendingStage = { perId: null, typeId: null }
    render()
    updateToolbar()

    const row = Array.from(arrayEl.querySelectorAll('.stage-line')).find(element => element.dataset.stageKey === cle)
    row?.querySelector('.stage-heures-input')?.focus()
}

/** Supprime une ligne de stage du brouillon. */
function supprimerStage(cle) {
    if (lectureSeule || occupe) return

    const index = draft.stages.findIndex(ligne => cleStage(ligne) === cle)
    if (index === -1) return

    draft.stages.splice(index, 1)
    render()
    updateToolbar()
}

/** Modifie la valeur d'un mois d'une ligne de cours. */
function setValeurMois(cle, mois, valeur) {
    const ligne = draft.cours.find(element => cleCours(element) === cle)
    if (!ligne) return

    const nombre = round2(Number(valeur) || 0)
    if (nombre > 0) ligne.mois[mois] = nombre
    else delete ligne.mois[mois]

    refreshMatiereTotaux(ligne.matId)
    updateToolbar()
}

/** Modifie les heures d'une ligne de stage. */
function setValeurStage(cle, valeur) {
    const ligne = draft.stages.find(element => cleStage(element) === cle)
    if (!ligne) return

    ligne.heures = round2(Number(valeur) || 0)
    refreshStageTotaux()
    updateToolbar()
}

/** Analyse une saisie d'heures (virgule acceptée, deux décimales max). */
function lireSaisieHeures(brut) {
    const texte = String(brut).trim()
    if (texte === '') return { valide: true, vide: true, valeur: 0 }
    if (!/^\d{0,3}([.,]\d{0,2})?$/.test(texte) || texte === '.' || texte === ',') return { valide: false, vide: false, valeur: 0 }

    const valeur = Number(texte.replace(',', '.'))
    if (!Number.isFinite(valeur) || valeur < 0 || valeur > 999.99) return { valide: false, vide: false, valeur: 0 }

    return { valide: true, vide: false, valeur: round2(valeur) }
}

/** Traite la saisie d'une cellule de mois. */
function handleMonthInput(input) {
    if (occupe) return

    const saisie = lireSaisieHeures(input.value)
    if (!saisie.valide) {
        input.classList.add('invalid')
        return
    }

    input.classList.remove('invalid')
    setValeurMois(input.dataset.lineKey, input.dataset.anneeMois, saisie.valeur)
}

/** Traite la saisie des heures d'un stage. */
function handleStageInput(input) {
    if (occupe) return

    const saisie = lireSaisieHeures(input.value)
    if (!saisie.valide) {
        input.classList.add('invalid')
        return
    }

    input.classList.remove('invalid')
    setValeurStage(input.dataset.stageKey, saisie.valeur)
}

/** Normalise l'affichage d'un champ d'heures à la sortie du focus. */
function normaliserAffichageHeures(input, valeur) {
    if (!input.isConnected) return

    const brut = input.value.trim()
    const invalide = input.classList.contains('invalid')
    input.classList.remove('invalid')

    if (!invalide && brut !== '') {
        const saisie = lireSaisieHeures(brut)
        if (saisie.valide && !saisie.vide) {
            input.value = formatHeures(saisie.valeur)
            return
        }
    }

    input.value = Number(valeur) > 0 ? formatHeures(valeur) : ''
}

/** Restaure l'affichage d'un mois à partir du brouillon. */
function restaurerChampMois(input) {
    const ligne = draft.cours.find(element => cleCours(element) === input.dataset.lineKey)
    const valeur = ligne ? Number(ligne.mois[input.dataset.anneeMois]) || 0 : 0
    normaliserAffichageHeures(input, valeur)
}

/** Restaure l'affichage des heures d'un stage à partir du brouillon. */
function restaurerChampStage(input) {
    const ligne = draft.stages.find(element => cleStage(element) === input.dataset.stageKey)
    normaliserAffichageHeures(input, ligne ? Number(ligne.heures) || 0 : 0)
}

/** Replie ou déplie une matière. */
function basculerMatiere(bloc) {
    if (!bloc) return

    const matId = bloc.dataset.matId
    const body = bloc.querySelector('.matiere-body')
    const header = bloc.querySelector('.matiere-header')
    const ouvrir = !bloc.classList.contains('open')

    bloc.classList.toggle('open', ouvrir)
    if (body) body.hidden = !ouvrir
    if (header) header.setAttribute('aria-expanded', String(ouvrir))

    if (ouvrir) expanded.add(matId)
    else expanded.delete(matId)
}

/* ---------- Enregistrement ---------- */

/** Contrôle le dépassement des heures prévues avant l'envoi. */
function trouverDepassements() {
    const depassements = []

    for (const matiere of matieres) {
        const prevu = cibleMatiere(matiere)
        const total = totalMatiere(matiere.id)
        if (prevu > 0 && total > prevu + EPSILON) depassements.push(`${matiere.nom} (${formatHeures(total)} h pour ${formatHeures(prevu)} h prévues)`)
    }

    return depassements
}

/** Enregistre le brouillon (synchronisation complète de l'année). */
async function enregistrer() {
    if (lectureSeule || occupe || saving || !isDirty()) return

    const depassements = trouverDepassements()
    if (depassements.length > 0) {
        showFeedback(
            "Le total des heures affectées dépasse le nombre d'heures prévu pour : "
            + depassements.join(', ')
            + '.',
            'error'
        )
        return
    }

    const annee = currentAnnee
    const lignes = construireLignes()
    const sansHeures = compterLignesSansHeures()

    saving = true
    setOccupe(true)
    showFeedback(`Enregistrement des affectations de l'année ${formatAnnee(annee)}…`, 'info')

    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/affectationressource/enregistrer', { annee, lignes }))

    saving = false
    setOccupe(false)
    closeSelecter()

    if (currentAnnee !== annee) return

    if (error) {
        showFeedback(errorMessage || "L'enregistrement des affectations a échoué.", 'error')
        return
    }

    applyServerData(data?.cours, data?.stages)
    render()
    updateToolbar()

    const resume = data?.resume || {}
    const details = []
    if (Number(resume.ajoutees) > 0) details.push(`${resume.ajoutees} ligne(s) ajoutée(s)`)
    if (Number(resume.modifiees) > 0) details.push(`${resume.modifiees} ligne(s) modifiée(s)`)
    if (Number(resume.supprimees) > 0) details.push(`${resume.supprimees} ligne(s) supprimée(s)`)
    if (Number(resume.conservees) > 0) details.push(`${resume.conservees} ligne(s) conservée(s) car elles portent déjà une déclaration`)

    let message = 'Affectations enregistrées'
    if (details.length > 0) message += ` : ${details.join(', ')}`
    message += '.'
    if (sansHeures > 0) message += ` ${sansHeures} ligne(s) sans heures ont été ignorée(s).`

    showFeedback(message, 'success')
}

/* ---------- Reprise d'une année ---------- */

/** Recopie les lignes d'une année source dans le brouillon courant. */
async function reprendre() {
    if (lectureSeule || occupe || saving) return
    if (!repriseSource) {
        window.alert('Veuillez sélectionner une année à reprendre.')
        return
    }

    const source = Number(repriseSource)
    const cible = Number(currentAnnee)
    if (source === cible) {
        window.alert("L'année à reprendre doit être différente de l'année en cours.")
        return
    }

    if (isDirty() && !window.confirm(`Le brouillon de l'année ${formatAnnee(cible)} contient des modifications non enregistrées. Le reprendre depuis ${formatAnnee(source)} les remplacera. Continuer ?`)) return

    setOccupe(true)
    closeSelecter()
    showFeedback(`Chargement des lignes de l'année ${formatAnnee(source)}…`, 'info')

    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/affectationressource/lignes', { annee: source }))

    setOccupe(false)

    if (currentAnnee !== cible) return

    if (error) {
        showFeedback(errorMessage || `Impossible de charger les lignes de l'année ${formatAnnee(source)}.`, 'error')
        return
    }

    const delta = cible - source
    let ignorees = 0

    const cours = []
    for (const ligne of (Array.isArray(data?.cours) ? data.cours : [])) {
        const numero = semestreNumero(ligne.semId)
        const semId = numero ? `SEM_${cible}_S${numero}` : null
        if (!semId || !semestresParId.has(semId)) {
            ignorees++
            continue
        }

        const mois = {}
        for (const [anneeMoisSource, heures] of Object.entries(ligne.mois || {})) {
            const valeur = round2(Number(heures) || 0)
            if (valeur <= 0) continue

            const [anneeCalendaire, moisNumero] = String(anneeMoisSource).split('-')
            const nouvelleCle = `${Number(anneeCalendaire) + delta}-${moisNumero}`
            mois[nouvelleCle] = valeur
        }

        if (Object.keys(mois).length === 0) {
            ignorees++
            continue
        }

        cours.push({
            matId: String(ligne.matId),
            perId: String(ligne.perId),
            typeId: Number(ligne.typeId),
            semId,
            mois,
        })
    }

    const stages = []
    for (const ligne of (Array.isArray(data?.stages) ? data.stages : [])) {
        const valeur = round2(Number(ligne.heures) || 0)
        if (valeur <= 0) continue

        stages.push({
            perId: String(ligne.perId),
            typeId: Number(ligne.typeId),
            heures: valeur,
        })
    }

    draft = { cours, stages }
    pendingCours.clear()
    pendingStage = { perId: null, typeId: null }
    expanded = new Set()
    render()
    updateToolbar()

    let message = `Les lignes de l'année ${formatAnnee(source)} ont été reprises dans le brouillon de ${formatAnnee(cible)}. Ajustez-les puis enregistrez.`
    if (ignorees > 0) message += ` ${ignorees} ligne(s) sans semestre disponible pour l'année cible ont été ignorée(s).`

    showFeedback(message, 'info')
}

/* ---------- Événements ---------- */

/** Branche les contrôles de la barre d'outils et des tableaux. */
function bindEvents() {
    modeButtons.forEach(bouton => bouton.addEventListener('click', () => {
        const nouveau = bouton.dataset.mode === 'stage' ? 'stage' : 'cours'
        if (nouveau === mode) return

        mode = nouveau
        modeButtons.forEach(element => {
            const actif = element.dataset.mode === mode
            element.classList.toggle('active', actif)
            element.setAttribute('aria-selected', String(actif))
        })

        render()
    }))

    btnEnregistrer.addEventListener('click', enregistrer)
    btnReprendre.addEventListener('click', reprendre)

    arrayEl.addEventListener('click', event => {
        const header = event.target.closest('.matiere-header')
        if (header) {
            basculerMatiere(header.closest('.matiere-block'))
            return
        }

        if (occupe) return

        const declencheur = event.target.closest('[data-action]')
        if (!declencheur) return

        const action = declencheur.dataset.action
        if (action === 'supprimer-cours') supprimerLigneCours(declencheur.dataset.lineKey)
        else if (action === 'ajouter-cours') ajouterLigneCours(declencheur.dataset.matId)
        else if (action === 'supprimer-stage') supprimerStage(declencheur.dataset.stageKey)
        else if (action === 'ajouter-stage') ajouterStage()
    })

    arrayEl.addEventListener('keydown', event => {
        if ((event.key === 'Enter' || event.key === ' ') && event.target.classList.contains('matiere-header')) {
            event.preventDefault()
            basculerMatiere(event.target.closest('.matiere-block'))
        }
    })

    arrayEl.addEventListener('input', event => {
        const cible = event.target
        if (cible.classList.contains('month-input')) handleMonthInput(cible)
        else if (cible.classList.contains('stage-heures-input')) handleStageInput(cible)
    })

    arrayEl.addEventListener('focusout', event => {
        const cible = event.target
        if (cible.classList.contains('month-input')) restaurerChampMois(cible)
        else if (cible.classList.contains('stage-heures-input')) restaurerChampStage(cible)
    })

    window.addEventListener('beforeunload', event => {
        if (!isDirty()) return

        event.preventDefault()
        event.returnValue = ''
        return ''
    })
}

/** Branche les sélecteurs de la barre d'outils. */
function bindToolbarSelecters() {
    attachSelecter(yearSelect, () => ({
        items: annees,
        formatLabel: item => item.label,
        valueOf: item => item.value,
        selectedValue: currentAnnee,
        onSelect: item => {
            if (occupe) {
                updateToolbar()
                return
            }
            demanderChangementAnnee(Number(item.value))
        },
    }))

    attachSelecter(repriseSelect, () => {
        const items = annees.filter(item => Number(item.value) !== Number(currentAnnee))

        return {
            items,
            formatLabel: item => item.label,
            valueOf: item => item.value,
            selectedValue: repriseSource,
            onSelect: item => {
                if (occupe) {
                    updateToolbar()
                    return
                }
                repriseSource = Number(item.value)
                updateToolbar()
            },
        }
    })
}

/* ---------- Initialisation ---------- */

/** Charge la configuration puis les affectations de l'année en cours. */
async function init() {
    const { data, error, errorMessage, status } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/affectationressource/configuration'))

    if (error || !data) {
        if (status === 401) {
            window.location.assign('/login')
            return
        }

        arrayEl.innerHTML = '<p class="array-empty">La page est momentanément indisponible.</p>'
        showFeedback(errorMessage || 'Impossible de charger la configuration de la page.', 'error')
        return
    }

    lectureSeule = Boolean(data.lectureSeule)

    annees = (Array.isArray(data.annees) ? data.annees : []).map(item => ({
        value: Number(item.value),
        label: String(item.label || `${item.value}-${Number(item.value) + 1}`),
    }))

    matieres = (Array.isArray(data.matieres) ? data.matieres : []).map(item => ({
        id: String(item.id),
        nom: String(item.nom),
        heures: Number(item.heures) || 0,
    }))
    matieresParId = new Map(matieres.map(item => [item.id, item]))
    cibles = data.cibles && typeof data.cibles === 'object' ? data.cibles : {}

    enseignants = (Array.isArray(data.enseignants) ? data.enseignants : []).map(item => ({
        id: String(item.id),
        nom: String(item.nom),
        prenom: String(item.prenom),
    }))
    enseignantsParId = new Map(enseignants.map(item => [item.id, item]))

    types = (Array.isArray(data.types) ? data.types : []).map(item => ({
        id: Number(item.id),
        libelle: String(item.libelle),
        estStage: Boolean(item.estStage),
    }))
    typesParId = new Map(types.map(item => [item.id, item]))
    typesCours = types.filter(item => !item.estStage)
    typesStage = types.filter(item => item.estStage)

    semestres = (Array.isArray(data.semestres) ? data.semestres : []).map(item => ({
        id: String(item.id),
        numero: Number(item.numero),
        annee: Number(item.annee),
    }))
    semestresParId = new Map(semestres.map(item => [item.id, item]))

    const anneeCourante = Number(data.anneeCourante)
    const valeurs = annees.map(item => item.value)
    currentAnnee = valeurs.includes(anneeCourante) ? anneeCourante : (valeurs.length > 0 ? valeurs[valeurs.length - 1] : anneeCourante)

    if (annees.length === 0) annees = [{ value: currentAnnee, label: formatAnnee(currentAnnee) }]

    savedSignature = draftSignature()
    lectureSeuleEl.hidden = !lectureSeule
    repriseGroup.hidden = lectureSeule

    bindToolbarSelecters()
    bindEvents()
    updateToolbar()

    setOccupe(true)
    showFeedback(`Chargement des affectations de l'année ${formatAnnee(currentAnnee)}…`, 'info')
    const ok = await chargerAnnee(currentAnnee)
    setOccupe(false)
    if (ok) hideFeedback()
}

await init()
