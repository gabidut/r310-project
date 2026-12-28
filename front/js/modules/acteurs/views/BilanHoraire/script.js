import apiHelper from "../../../../api/index.js"
import { guardViewAccess } from "../../access.js"
import { buildXlsx } from "../xlsx.js"
import { buildWorkbookSheets, normalizeVacataires } from "../exportWorkbook.js"

await guardViewAccess(['101', '304', '305'])

/**
 * Vue « Bilan horaire des vacataires ».
 *
 * Deux modes d'affichage : annuel (une ligne par ressource / nature / semestre
 * ou par stage, heures réparties sur les dix mois) et mensuel (heures
 * CM / TD / TP du mois et heures de stage). Les lignes sont créées et
 * supprimées depuis la page « Affectation des enseignants aux ressources » :
 * le bilan ne fait que consulter et modifier les heures effectuées des lignes
 * existantes. Une modification remet la ligne en attente de validation.
 *
 * Accès : admin (101, lecture seule), secrétaire (304) et représentant des
 * vacataires (305).
 */

const EPSILON = 0.005

/** Mois de l'année universitaire, dans l'ordre d'affichage. */
const MOIS = [
    { label: 'Sept.', full: 'Septembre', num: '09' },
    { label: 'Oct.', full: 'Octobre', num: '10' },
    { label: 'Nov.', full: 'Novembre', num: '11' },
    { label: 'Déc.', full: 'Décembre', num: '12' },
    { label: 'Janv.', full: 'Janvier', num: '01' },
    { label: 'Févr.', full: 'Février', num: '02' },
    { label: 'Mars', full: 'Mars', num: '03' },
    { label: 'Avr.', full: 'Avril', num: '04' },
    { label: 'Mai', full: 'Mai', num: '05' },
    { label: 'Juin', full: 'Juin', num: '06' },
]

const MOIS_FR = [
    'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
    'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre',
]

const user = apiHelper.getUser()
const roleIds = (Array.isArray(user?.roles) ? user.roles : []).map(role => String(role?.ROL_ID ?? role?.id ?? role))

const lectureSeule = !roleIds.some(role => ['304', '305'].includes(role))

const arrayEl = document.querySelector('.array')
const feedbackEl = document.querySelector('.feedback')
const lectureSeuleEl = document.querySelector('.lecture-seule')
const modeButtons = Array.from(document.querySelectorAll('.mode-btn'))
const vacSelect = document.getElementById('vac-select')
const periodLabel = document.getElementById('period-label')
const echeancierEl = document.getElementById('echeancier')
const downloadBtn = document.querySelector('.download-btn')
const sendBtn = document.querySelector('.send-btn')

let format = 'annuel'
let currentMonth = currentMonthIndex()
let currentVac = null
let vacs = []
let datas = []
let saving = false
let actionEnCours = false

/** Année de début de l'année universitaire (septembre à août). */
function academicStartYear() {
    const now = new Date()
    return now.getMonth() + 1 >= 9 ? now.getFullYear() : now.getFullYear() - 1
}

/** Libellé de l'année universitaire, par exemple « 2026-2027 ». */
function academicYearLabel() {
    const start = academicStartYear()
    return `${start}-${start + 1}`
}

/** Index du mois courant dans l'année universitaire (0 = septembre), 0 en été. */
function currentMonthIndex() {
    const month = new Date().getMonth() + 1
    if (month >= 9) return month - 9
    if (month <= 6) return month + 3
    return 0
}

/** Clé AAAA-MM du mois correspondant à un index (0 = septembre). */
function monthKey(index) {
    const start = academicStartYear()
    const month = index < 4 ? 9 + index : index - 3
    const year = index < 4 ? start : start + 1
    return `${year}-${String(month).padStart(2, '0')}`
}

/** Libellé « Décembre 2026 » d'un mois de l'année universitaire. */
function monthYearLabel(index) {
    const [year, month] = monthKey(index).split('-')
    return `${MOIS_FR[Number(month) - 1]} ${year}`
}

/** Arrondit une valeur au centième. */
function round2(valeur) {
    return Math.round((Number(valeur) + Number.EPSILON) * 100) / 100
}

/** Convertit une valeur en nombre fini (0 par défaut). */
function toNumber(value) {
    const result = Number(value)
    return Number.isFinite(result) ? result : 0
}

/** Échappe un texte avant insertion dans du HTML. */
function escapeHtml(texte) {
    return String(texte ?? '').replace(/[&<>"']/g, caractere => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caractere])
}

/** Affichage d'un nombre d'heures (virgule décimale, sans zéros inutiles). */
function formatHeures(valeur) {
    const nombre = round2(toNumber(valeur))
    if (Number.isInteger(nombre)) return String(nombre)
    return nombre.toFixed(2).replace(/0$/, '').replace('.', ',')
}

/** Valeur d'un champ de saisie (point décimal, sans zéros inutiles). */
function formatInput(valeur) {
    const nombre = round2(toNumber(valeur))
    return nombre > 0 ? String(nombre) : ''
}

/** Normalise les paiements sur dix mois (septembre à juin). */
function normalizePaiements(value) {
    const source = Array.isArray(value) ? value : []
    return Array.from({ length: 10 }, (_, index) => round2(toNumber(source[index])))
}

/** Normalise une ligne renvoyée par l'API. */
function normalizeLigne(raw) {
    const estStage = Boolean(raw?.estStage)
    const semestre = raw?.semestre === null || raw?.semestre === undefined ? null : Number(raw.semestre)

    return {
        ressource: raw?.ressource === null || raw?.ressource === undefined ? null : String(raw.ressource),
        ressourceNom: String(raw?.ressourceNom ?? raw?.ressource ?? ''),
        nature: String(raw?.nature ?? '').trim().toUpperCase(),
        semestre: Number.isInteger(semestre) ? semestre : null,
        estStage,
        hetd: round2(toNumber(raw?.hetd)),
        total: round2(toNumber(raw?.total)),
        paiements: normalizePaiements(raw?.paiements),
        disponible: Array.from({ length: 10 }, (_, index) => Boolean(Array.isArray(raw?.disponible) && raw.disponible[index])),
    }
}

/** Clé unique d'une ligne. */
function lineKey(line) {
    return line.estStage ? `stage|${line.nature}` : `${line.ressource}|${line.nature}|${line.semestre}`
}

/** Libellé lisible d'une ligne (ressource ou type de stage). */
function labelLigne(line) {
    if (line.estStage) return line.ressourceNom || line.nature || 'Stage'
    return line.ressource || line.ressourceNom || '—'
}

/** Indique si un mois (0 = septembre) appartient au semestre donné. */
function isMonthInSemestre(semestre, month) {
    if (!semestre) return false
    const months = semestre % 2 === 0 ? [5, 6, 7, 8, 9] : [0, 1, 2, 3, 4]
    return months.includes(month)
}

/** Lit une saisie d'heures ; signale les valeurs invalides. */
function parseHoursInput(raw) {
    const texte = String(raw ?? '').trim()
    if (texte === '') return { valid: true, value: 0 }
    if (!/^\d{1,3}([.,]\d{1,2})?$/.test(texte)) return { valid: false, value: 0 }

    const value = Number(texte.replace(',', '.'))
    if (!Number.isFinite(value) || value < 0 || value > 999.99) return { valid: false, value: 0 }

    return { valid: true, value: round2(value) }
}

/** Message d'erreur affiché pour une saisie d'heures invalide. */
const MESSAGE_SAISIE = 'Saisie invalide : entrez un nombre d\'heures positif avec au plus 2 décimales (999,99 maximum).'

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
    const largeur = Math.min(Math.max(rect.width, 190), Math.max(120, window.innerWidth - 16))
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

/** Branche un champ de sélection sur une source d'options évaluée à l'ouverture. */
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

attachSelecter(vacSelect, () => ({
    items: vacs,
    formatLabel: vac => `${vac.prenom ?? ''} ${String(vac.nom ?? '').toUpperCase()}`.trim(),
    valueOf: vac => vac.id,
    selectedValue: currentVac?.id,
    onSelect: vac => selectionnerVacataire(vac),
}))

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

/** Met à jour les libellés et l'état des contrôles. */
function updateToolbar() {
    setSelecterLabel(vacSelect, currentVac ? `${currentVac.prenom ?? ''} ${String(currentVac.nom ?? '').toUpperCase()}`.trim() : 'Sélectionnez un vacataire')

    vacSelect.classList.toggle('disabled', saving || actionEnCours)

    modeButtons.forEach(button => {
        const actif = button.dataset.mode === format
        button.classList.toggle('active', actif)
        button.setAttribute('aria-selected', String(actif))
    })

    periodLabel.textContent = format === 'annuel' ? `Année ${academicYearLabel()}` : monthYearLabel(currentMonth)

    echeancierEl.hidden = format !== 'mensuel'
    renderEcheancier()

    lectureSeuleEl.hidden = !lectureSeule
    downloadBtn.disabled = lectureSeule || actionEnCours
    downloadBtn.title = lectureSeule ? "Accès en lecture seule : le téléchargement du bilan est réservé aux rôles 304 et 305." : 'Télécharger le tableur'
    sendBtn.disabled = lectureSeule || actionEnCours
    sendBtn.title = lectureSeule ? "Accès en lecture seule : l'envoi des bilans est réservé aux rôles 304 et 305." : 'Envoyer les bilans par mail'
}

/**
 * Construit l'échéancier chronologique (septembre à juin) : une ligne
 * horizontale relie les pastilles des dix mois, le mois affiché est mis en
 * évidence.
 */
function renderEcheancier() {
    echeancierEl.innerHTML = ''

    if (format !== 'mensuel') return

    const line = document.createElement('div')
    line.className = 'chrono-line'
    line.setAttribute('aria-hidden', 'true')
    echeancierEl.appendChild(line)

    MOIS.forEach((mois, index) => {
        const button = document.createElement('button')
        button.type = 'button'
        button.className = 'ech-month' + (index === currentMonth ? ' current' : '') + (index < currentMonth ? ' past' : '')
        button.style.setProperty('--pos', `${(index + 1) / (MOIS.length + 1) * 100}%`)
        button.title = monthYearLabel(index)
        button.setAttribute('role', 'tab')
        button.setAttribute('aria-selected', String(index === currentMonth))
        button.setAttribute('aria-label', monthYearLabel(index))

        const pastille = document.createElement('span')
        pastille.className = 'pastille'
        pastille.setAttribute('aria-hidden', 'true')

        const label = document.createElement('span')
        label.className = 'ech-label'
        label.textContent = mois.label

        button.append(pastille, label)

        button.addEventListener('click', () => {
            if (saving || currentMonth === index) return
            currentMonth = index
            hideFeedback()
            render()
            updateToolbar()
        })

        echeancierEl.appendChild(button)
    })
}

/** Charge la liste des vacataires. */
async function chargerVacataires() {
    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/bilanhoraire/getall'))

    if (error) {
        vacs = []
        showFeedback(errorMessage || 'Impossible de charger la liste des vacataires.', 'error')
        render()
        updateToolbar()
        return
    }

    vacs = Array.isArray(data) ? data : []

    if (vacs.length === 0) showFeedback("Aucun enseignant vacataire n'est enregistré.", 'info')

    updateToolbar()
}

/** Charge les lignes d'enseignement d'un vacataire. */
async function loadLines(vac, { silent = false } = {}) {
    if (!vac) return false

    if (!silent) showFeedback('Chargement du bilan horaire…', 'info')

    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/bilanhoraire/getfromvac', { id: vac.id }))

    if (currentVac?.id !== vac.id) return false

    if (error) {
        datas = []
        render()
        updateToolbar()
        showFeedback(errorMessage || 'Impossible de charger le bilan horaire de ce vacataire.', 'error')
        return false
    }

    datas = (Array.isArray(data) ? data : []).map(normalizeLigne)
    render()
    updateToolbar()

    if (!silent) hideFeedback()
    return true
}

/** Sélectionne un vacataire et charge son bilan. */
async function selectionnerVacataire(vac) {
    if (saving || actionEnCours) return
    if (currentVac?.id === vac.id) return

    currentVac = vac
    datas = []
    closeSelecter()
    updateToolbar()
    await loadLines(vac)
}

/** Reconstruit entièrement la zone de tableau. */
function render() {
    closeSelecter()
    arrayEl.innerHTML = ''

    if (!currentVac) {
        arrayEl.innerHTML = '<p class="array-empty">Sélectionnez un vacataire pour consulter son bilan horaire.</p>'
        return
    }

    if (datas.length === 0) {
        arrayEl.innerHTML = `<p class="array-empty">Aucune heure enregistrée pour ce vacataire sur l'année ${escapeHtml(academicYearLabel())}.</p>`
        return
    }

    if (format === 'annuel') renderAnnual()
    else renderMonthly()
}

/** Construit un champ d'heures éditable (ou en lecture seule). */
function construireChampHeures(line, monthIndex) {
    const input = document.createElement('input')
    input.type = 'text'
    input.inputMode = 'decimal'
    input.className = 'month-input'
    input.value = formatInput(line.paiements[monthIndex])
    input.placeholder = '0'
    input.setAttribute('aria-label', `${MOIS[monthIndex].full} — ${labelLigne(line)}`)
    if (lectureSeule) input.readOnly = true

    input.addEventListener('change', () => {
        handleMonthChange(line, monthIndex, input)
    })

    input.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault()
            input.blur()
        }
        if (event.key === 'Escape') {
            event.preventDefault()
            input.value = formatInput(line.paiements[monthIndex])
            input.classList.remove('invalid')
            input.blur()
        }
    })

    return input
}

/** Rendu du tableau annuel. */
function renderAnnual() {
    const table = document.createElement('div')
    table.className = 'cours-table annual-table'

    const scroll = document.createElement('div')
    scroll.className = 'cours-scroll'

    const head = document.createElement('div')
    head.className = 'cours-row cours-head'
    head.innerHTML = `
        <div class="cell">Semestre</div>
        <div class="cell cell-ens">Matière / Ressource</div>
        <div class="cell">Nature</div>
        <div class="cell">TOTAL HETD</div>
        ${MOIS.map(mois => `<div class="cell">${escapeHtml(mois.label)}</div>`).join('')}
        <div class="cell">TOTAL</div>
    `
    scroll.appendChild(head)

    for (const line of datas) scroll.appendChild(construireLigneAnnuelle(line))

    const totals = datas.reduce((acc, line) => {
        acc.hetd = round2(acc.hetd + line.hetd)
        acc.total = round2(acc.total + line.total)
        for (let i = 0; i < 10; i++) acc.mois[i] = round2(acc.mois[i] + line.paiements[i])
        return acc
    }, { hetd: 0, total: 0, mois: Array(10).fill(0) })

    const totalRow = document.createElement('div')
    totalRow.className = 'cours-row cours-total-row'
    totalRow.innerHTML = `
        <div class="cell cours-total-label">Total vacataire</div>
        <div class="cell row-total">${escapeHtml(formatHeures(totals.hetd))} h</div>
        ${totals.mois.map(somme => `<div class="cell month-total">${escapeHtml(formatHeures(somme))}</div>`).join('')}
        <div class="cell grand-total">${escapeHtml(formatHeures(totals.total))} h</div>
    `
    scroll.appendChild(totalRow)

    table.appendChild(scroll)
    arrayEl.appendChild(table)
}

/** Construit une ligne annuelle (cours ou stage). */
function construireLigneAnnuelle(line) {
    const row = document.createElement('div')
    row.className = 'cours-row cours-line' + (line.estStage ? ' is-stage' : '')
    row.dataset.lineKey = lineKey(line)

    const semestre = line.estStage || !line.semestre ? '—' : `S${line.semestre}`
    const ressourceAffichee = line.estStage ? '—' : (line.ressource ?? '—')
    const titleRessource = line.ressourceNom && line.ressourceNom !== ressourceAffichee ? ` title="${escapeHtml(line.ressourceNom)}"` : ''

    const cellules = [
        `<div class="cell cell-sem">${escapeHtml(semestre)}</div>`,
        `<div class="cell cell-ens"${titleRessource}>${escapeHtml(ressourceAffichee)}</div>`,
        `<div class="cell cell-type">${escapeHtml(line.nature)}</div>`,
        `<div class="cell row-total">${escapeHtml(formatHeures(line.hetd))} h</div>`,
    ]

    row.innerHTML = cellules.join('')

    for (let index = 0; index < 10; index++) {
        const cell = document.createElement('div')
        cell.className = 'cell'

        if (line.disponible[index]) cell.appendChild(construireChampHeures(line, index))
        else {
            cell.classList.add('cell-na')
            cell.textContent = '—'
            cell.title = 'Aucune ligne enregistrée pour ce mois'
        }

        row.appendChild(cell)
    }

    const totalCell = document.createElement('div')
    totalCell.className = 'cell grand-total'
    totalCell.textContent = `${formatHeures(line.total)} h`
    row.appendChild(totalCell)

    return row
}

/** Agrège les lignes par ressource pour le mois courant, et isole les stages. */
function getMonthlyRows() {
    const rows = new Map()
    const stages = []

    for (const line of datas) {
        if (line.estStage) {
            if (currentMonth === 0) stages.push(line)
            continue
        }

        if (!isMonthInSemestre(line.semestre, currentMonth)) continue

        const key = line.ressource ?? '—'
        if (!rows.has(key)) {
            rows.set(key, {
                ressource: key,
                ressourceNom: line.ressourceNom,
                cells: { CM: [], TD: [], TP: [] },
            })
        }

        const row = rows.get(key)
        if (row.cells[line.nature]) row.cells[line.nature].push(line)
    }

    return { rows: Array.from(rows.values()), stages }
}

/** Construit la cellule mensuelle d'une nature (CM/TD/TP). */
function construireCelluleMensuelle(lines, monthIndex) {
    const cell = document.createElement('div')
    cell.className = 'cell'

    if (lines.length === 0) {
        cell.classList.add('cell-na')
        cell.textContent = '—'
        return cell
    }

    if (lines.length === 1) {
        const line = lines[0]
        if (line.disponible[monthIndex]) {
            cell.appendChild(construireChampHeures(line, monthIndex))
            return cell
        }

        const valeur = line.paiements[monthIndex]
        if (valeur > 0) cell.innerHTML = `<span class="cell-value">${escapeHtml(formatHeures(valeur))}</span>`
        else {
            cell.classList.add('cell-na')
            cell.textContent = '—'
            cell.title = 'Aucune ligne enregistrée pour ce mois'
        }
        return cell
    }

    /* Plusieurs lignes pour la même ressource et la même nature : lecture seule. */
    const somme = round2(lines.reduce((acc, line) => acc + line.paiements[monthIndex], 0))
    cell.title = 'Plusieurs lignes agrégées : saisie individuelle impossible depuis ce tableau'
    if (somme > 0) cell.innerHTML = `<span class="cell-value">${escapeHtml(formatHeures(somme))}</span>`
    else {
        cell.classList.add('cell-na')
        cell.textContent = '—'
    }
    return cell
}

/** Rendu du tableau mensuel (mois courant). */
function renderMonthly() {
    const { rows, stages } = getMonthlyRows()

    const table = document.createElement('div')
    table.className = 'cours-table monthly-table'

    const scroll = document.createElement('div')
    scroll.className = 'cours-scroll'

    const head = document.createElement('div')
    head.className = 'cours-row cours-head'
    head.innerHTML = `
        <div class="cell cell-ens">Ressource</div>
        <div class="cell">CM</div>
        <div class="cell">TD</div>
        <div class="cell">TP</div>
        <div class="cell">TOTAL</div>
    `
    scroll.appendChild(head)

    const totals = { CM: 0, TD: 0, TP: 0, TOTAL: 0 }

    if (rows.length === 0 && stages.length === 0) {
        const emptyRow = document.createElement('div')
        emptyRow.className = 'cours-row'
        emptyRow.innerHTML = `<div class="cell cell-na" style="grid-column: 1 / -1">Aucune heure pour ${escapeHtml(monthYearLabel(currentMonth))}.</div>`
        scroll.appendChild(emptyRow)
    }

    for (const row of rows) {
        const natureTotal = { CM: 0, TD: 0, TP: 0 }
        for (const nature of ['CM', 'TD', 'TP']) {
            natureTotal[nature] = round2(row.cells[nature].reduce((acc, line) => acc + line.paiements[currentMonth], 0))
            totals[nature] = round2(totals[nature] + natureTotal[nature])
        }
        const total = round2(natureTotal.CM + natureTotal.TD + natureTotal.TP)
        totals.TOTAL = round2(totals.TOTAL + total)

        const line = document.createElement('div')
        line.className = 'cours-row cours-line'
        line.dataset.ressource = row.ressource

        const label = document.createElement('div')
        label.className = 'cell cell-ens'
        label.title = row.ressourceNom || row.ressource
        label.textContent = row.ressource

        line.appendChild(label)
        for (const nature of ['CM', 'TD', 'TP']) line.appendChild(construireCelluleMensuelle(row.cells[nature], currentMonth))

        const totalCell = document.createElement('div')
        totalCell.className = 'cell row-total'
        totalCell.textContent = `${formatHeures(total)} h`
        line.appendChild(totalCell)

        scroll.appendChild(line)
    }

    for (const stageLine of stages) {
        const valeur = stageLine.paiements[currentMonth]
        totals.TOTAL = round2(totals.TOTAL + valeur)

        const line = document.createElement('div')
        line.className = 'cours-row cours-line is-stage'
        line.dataset.lineKey = lineKey(stageLine)

        const label = document.createElement('div')
        label.className = 'cell cell-ens'
        label.innerHTML = `${escapeHtml(labelLigne(stageLine))}<span class="stage-tag">Stage</span>`

        line.appendChild(label)
        for (let i = 0; i < 3; i++) {
            const cell = document.createElement('div')
            cell.className = 'cell cell-na'
            cell.textContent = '—'
            line.appendChild(cell)
        }

        const totalCell = document.createElement('div')
        totalCell.className = 'cell'
        if (stageLine.disponible[currentMonth]) totalCell.appendChild(construireChampHeures(stageLine, currentMonth))
        else {
            totalCell.classList.add('cell-na')
            totalCell.textContent = '—'
            totalCell.title = 'Aucune ligne enregistrée pour ce mois'
        }
        line.appendChild(totalCell)

        scroll.appendChild(line)
    }

    const totalRow = document.createElement('div')
    totalRow.className = 'cours-row cours-total-row'
    totalRow.innerHTML = `
        <div class="cell cours-total-label">Total vacataire</div>
        <div class="cell row-total">${escapeHtml(formatHeures(totals.CM))} h</div>
        <div class="cell row-total">${escapeHtml(formatHeures(totals.TD))} h</div>
        <div class="cell row-total">${escapeHtml(formatHeures(totals.TP))} h</div>
        <div class="cell grand-total">${escapeHtml(formatHeures(totals.TOTAL))} h</div>
    `
    scroll.appendChild(totalRow)

    table.appendChild(scroll)
    arrayEl.appendChild(table)
}

/** Enregistre les heures d'une ligne pour un mois et rafraîchit le tableau. */
async function handleMonthChange(line, monthIndex, input) {
    if (lectureSeule || saving || !currentVac) return

    const saisie = parseHoursInput(input.value)
    if (!saisie.valid) {
        input.classList.add('invalid')
        showFeedback(MESSAGE_SAISIE, 'error')
        return
    }

    input.classList.remove('invalid')

    const avant = round2(toNumber(line.paiements[monthIndex]))
    const valeur = saisie.value

    if (Math.abs(valeur - avant) <= EPSILON) {
        input.value = formatInput(avant)
        return
    }

    saving = true
    arrayEl.classList.add('busy')
    updateToolbar()

    try {
        const { data, error, errorMessage } = await apiHelper.safe(() =>
            apiHelper.post('acteurs/bilanhoraire/updatehours', {
                id: currentVac.id,
                resource: line.estStage ? null : line.ressource,
                type: line.nature,
                semestre: line.semestre,
                periode: monthKey(monthIndex),
                value: valeur,
            }))

        if (error) {
            showFeedback(errorMessage || "La modification n'a pas pu être enregistrée.", 'error')
            await loadLines(currentVac, { silent: true })
            return
        }

        datas = (Array.isArray(data) ? data : []).map(normalizeLigne)
        render()
        showFeedback(`Heures enregistrées pour ${MOIS[monthIndex].full.toLowerCase()} : la ligne est repassée en attente de validation.`, 'success')
    } finally {
        saving = false
        arrayEl.classList.remove('busy')
        updateToolbar()
    }
}

modeButtons.forEach(button => {
    button.addEventListener('click', () => {
        const mode = button.dataset.mode
        if (saving || actionEnCours || !['annuel', 'mensuel'].includes(mode) || mode === format) return

        format = mode
        hideFeedback()
        render()
        updateToolbar()
    })
})

/* -------------------------------------------------------------------------
 * Export du bilan complet au format XLSX
 * ---------------------------------------------------------------------- */

/** Même règle que le back : jour >= 16 → mois courant, sinon mois précédent. */
function bilanMonth(date = new Date()) {
    const ref = date.getDate() >= 16 ? date : new Date(date.getFullYear(), date.getMonth() - 1, 1)

    return { month: ref.getMonth() + 1, annee: ref.getFullYear() }
}

/** Libellé du mois du bilan, par exemple « Novembre 2026 ». */
function bilanMonthLabel(date = new Date()) {
    const { month, annee } = bilanMonth(date)
    return `${MOIS_FR[month - 1]} ${annee}`
}

/** Récupère tous les vacataires et leurs lignes pour l'export. */
async function fetchAllVacataires() {
    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/bilanhoraire/exportall'))

    if (error) {
        console.warn('Erreur : ' + errorMessage)
        showFeedback(errorMessage || "Impossible de récupérer les bilans pour l'export.", 'error')
        return null
    }

    return normalizeVacataires(data)
}

/** Propose le téléchargement d'un fichier binaire. */
function downloadBytes(bytes, filename) {
    const blob = new Blob([bytes], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')

    link.href = url
    link.download = filename
    document.body.appendChild(link)
    link.click()
    link.remove()

    setTimeout(() => URL.revokeObjectURL(url), 1000)
}

/* base64 par blocs : étaler tout le tableau d'un coup ferait sauter la pile */
function bytesToBase64(bytes) {
    const chunk = 0x8000
    let binary = ''

    for (let offset = 0; offset < bytes.length; offset += chunk) binary += String.fromCharCode(...bytes.subarray(offset, offset + chunk))

    return btoa(binary)
}

downloadBtn.addEventListener('click', async () => {
    if (lectureSeule || actionEnCours) return

    actionEnCours = true
    updateToolbar()
    showFeedback('Génération du tableur…', 'info')

    try {
        const vacataires = await fetchAllVacataires()

        if (!vacataires) return

        if (!vacataires.some(vacataire => vacataire.lignes.length > 0)) {
            showFeedback('Aucune heure à exporter.', 'info')
            return
        }

        const sheets = buildWorkbookSheets(vacataires)
        const bytes = buildXlsx(sheets)

        downloadBytes(bytes, `bilan_horaire_${academicYearLabel()}.xlsx`)
        showFeedback(`Tableur bilan_horaire_${academicYearLabel()}.xlsx téléchargé.`, 'success')
    } catch (error) {
        console.warn(error)
        showFeedback("Une erreur est survenue, le tableur n'a pas pu être généré.", 'error')
    } finally {
        actionEnCours = false
        updateToolbar()
    }
})

/* -------------------------------------------------------------------------
 * Envoi des bilans par mail
 *
 * Le front génère les classeurs et les transmet en base64 ; le back résout
 * les adresses (chef de département + PER_MAIL de chaque vacataire) et se
 * charge de l'envoi via SmtpClient.
 * ---------------------------------------------------------------------- */

sendBtn.addEventListener('click', async () => {
    if (lectureSeule || actionEnCours) return

    const { month } = bilanMonth()
    if (month === 7 || month === 8) {
        showFeedback('Aucun bilan horaire pour juillet et août.', 'error')
        return
    }

    const libelle = bilanMonthLabel()
    actionEnCours = true
    updateToolbar()
    showFeedback('Préparation des bilans…', 'info')

    try {
        const vacataires = await fetchAllVacataires()
        if (!vacataires) return

        const destinataires = vacataires.filter(vacataire => vacataire.lignes.length > 0)

        if (destinataires.length === 0) {
            showFeedback('Aucune heure à envoyer.', 'info')
            return
        }

        if (destinataires.some(vacataire => !vacataire.id)) {
            showFeedback("Impossible d'identifier un vacataire : envoi annulé.", 'error')
            return
        }

        const annee = academicYearLabel()
        const cible = destinataires.length > 1 ? `${destinataires.length} vacataires` : '1 vacataire'

        if (!window.confirm(`Envoyer le bilan de ${libelle} (${annee}) au chef de département et à ${cible} ?`)) {
            hideFeedback()
            return
        }

        showFeedback('Envoi des bilans en cours…', 'info')

        const complet = bytesToBase64(buildXlsx(buildWorkbookSheets(vacataires)))
        const parts = destinataires.map(vacataire => ({
            id: vacataire.id,
            fichier: bytesToBase64(buildXlsx(buildWorkbookSheets([vacataire]))),
        }))

        const { data, error, errorMessage } = await apiHelper.safe(() =>
            apiHelper.post(
                'acteurs/bilanhoraire/sendall',
                { annee, complet, vacataires: parts },
                /* l'envoi SMTP dépasse largement le timeout par défaut de 15 s */
                { timeout: Math.min(300000, 60000 + parts.length * 5000) }
            ))

        if (error) {
            showFeedback(errorMessage || "L'envoi des bilans a échoué.", 'error')
            return
        }

        const envoyes = Number(data?.envoyes ?? 0)
        const echecs = Array.isArray(data?.echecs) ? data.echecs : []

        if (echecs.length > 0) {
            console.warn("Échecs d'envoi :", echecs)

            const details = echecs.slice(0, 3).map(echec => `${echec.id ?? '?'}${echec.motif ? ' — ' + echec.motif : ''}`).join(' | ')
            showFeedback(`${envoyes} envoi(s) réussi(s), ${echecs.length} échec(s) : ${details}${echecs.length > 3 ? ' | …' : ''}`, 'error')
            
            return
        }

        showFeedback(`Les bilans de ${libelle} ont été envoyés au chef de département et à ${cible}.`, 'success')
    } catch (error) {
        console.warn(error)
        showFeedback("L'envoi des bilans a échoué.", 'error')
    } finally {
        actionEnCours = false
        updateToolbar()
    }
})

/* ---------- Démarrage ---------- */

updateToolbar()
render()
await chargerVacataires()
