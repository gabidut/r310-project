import apiHelper from "../../../../api/index.js"
import { guardViewAccess } from "../../access.js"
import { buildXlsx } from "./xlsx.js"
import { buildWorkbookSheets, normalizeVacataires } from "./exportWorkbook.js"

await guardViewAccess(['101', '304', '305'])

/**
 * Vue « Bilan horaire des vacataires ».
 *
 * Deux modes d'affichage : annuel (une ligne par ressource / nature / semestre,
 * heures réparties sur les dix mois) et mensuel (heures CM / TD / TP du mois).
 * Permet d'ajouter ou de supprimer des lignes, de saisir les heures au clic,
 * d'exporter le bilan en XLSX et de l'envoyer par mail.
 *
 * Accès : admin (101), secrétaire (304), représentant des vacataires (305).
 */

const BilanContainer = document.querySelector('#Bilan-container')

const select_pers = document.querySelector('.select_pers')
const selecter = document.querySelector('.selecter')

const temp_text = document.querySelector('.temporal-text')
const year = (new Date()).getFullYear()

/** Année de début de l'année universitaire (septembre à août). */
function academicStartYear() {
    return (new Date()).getMonth() + 1 >= 9 ? year : year - 1
}

let format = 'annuel'
const MONTHS = ['Septembre', 'Octobre', 'Novembre', 'Décembre', 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin']
const ABREV_MONTHS = ['Sept.', 'Oct.', 'Nov.', 'Déc.', 'Janv.', 'Fév.', 'Mars', 'Avril', 'Mai', 'Juin']
let current_month = 0
let current_vac = null

const choice_format = document.querySelector('.choice-format')
const ps = choice_format.querySelectorAll('p')

const array = document.querySelector('.array')

const echeancier = document.querySelector('.echeancier')
const chrono_line = document.querySelector('.chrono-line')

let click = false
let opened = false

let datas = []

/* Ressources connues du back : sert de suggestion et évite les saisies impossibles. */
let materials = []
let materialsLoaded = false

/**
 * Charge la liste des matières proposées par le back (une seule fois).
 *
 * @returns {Promise<Array>} Matières disponibles.
 */
async function loadMaterials() {
    if (materialsLoaded) return materials

    const { data, error } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/bilanhoraire/materials')
    )

    if (!error && Array.isArray(data)) {
        materials = data
        materialsLoaded = true
    }

    return materials
}

/** Branche la liste de suggestions sur un champ ressource. */
function attachMaterials(input) {
    if (!input || materials.length === 0) return

    let list = document.querySelector('#bilan-materials')
    if (!list) {
        list = document.createElement('datalist')
        list.id = 'bilan-materials'
        document.body.appendChild(list)
    }

    if (list.children.length === 0) {
        materials.forEach(item => {
            if (item.id) {
                const option = document.createElement('option')
                option.value = item.id
                if (item.nom) option.label = `${item.id} — ${item.nom}`
                list.appendChild(option)
            }

            if (item.nom) {
                const option = document.createElement('option')
                option.value = item.nom
                list.appendChild(option)
            }
        })
    }

    input.setAttribute('list', 'bilan-materials')
}

const { data: vacs, error: vacsError, errorMessage: vacsErrorMessage } = await apiHelper.safe(() =>
    apiHelper.get("acteurs/bilanhoraire/getall")
)

if (vacsError) console.warn("Erreur : " + vacsErrorMessage)

if (Array.isArray(vacs)) vacs.forEach(vac => {
    const p = document.createElement('p')
    p.textContent = vac.prenom + ' ' + vac.nom

    p.addEventListener('click', async () => {
        select_pers.querySelector('p:not(.picker-icon)').textContent = p.textContent
        current_vac = vac
        datas = []
        await loadDatas()
        renderTable()
        opened = true
        openSelecter()
    })

    selecter.appendChild(p)
})

document.addEventListener('pointerup', () => {
    if (click) {
        select_pers.style.backgroundColor = "#FFFFFFFF"
        openSelecter()
    }
    click = false
    opened = !opened
})

select_pers.addEventListener('pointerdown', () => {
    select_pers.style.backgroundColor = "#FFFFFF50"
    click = true
})

/** Ouvre ou referme la liste de sélection des vacataires. */
function openSelecter() {
    selecter.style.display = opened ? "none" : "block"
    if (!opened) {
        selecter.style.left = select_pers.offsetLeft + "px"
        selecter.style.top = select_pers.offsetTop + select_pers.offsetHeight + "px"
    }
}

/** Applique le mode d'affichage courant (annuel ou mensuel) et redessine. */
function setFormat() {
    if (format === 'annuel') {
        ps[0].style.backgroundColor = '#00000050'
        ps[1].style.backgroundColor = '#00000000'
        temp_text.textContent = 'Année ' + academicStartYear() + '/' + (academicStartYear() + 1)
        clearEcheancier()
        echeancier.style.display = 'none'
    }
    else {
        ps[0].style.backgroundColor = '#00000000'
        ps[1].style.backgroundColor = '#00000050'
        temp_text.textContent = MONTHS[current_month]
        echeancier.style.display = 'flex'
        setEcheancier()
    }

    selecter.style.display = "none"
    opened = false
    if (current_vac) renderTable()
}

/** Charge les lignes d'enseignement du vacataire sélectionné. */
async function loadDatas() {
    if (!current_vac) return

    const { data, error } = await apiHelper.safe(() =>
        apiHelper.get("acteurs/bilanhoraire/getfromvac", { id: current_vac.id })
    )

    if (!error && Array.isArray(data)) datas = data
}

/** Redessine le tableau selon le mode d'affichage courant. */
function renderTable() {
    if (format === 'annuel') renderAnnualTable(datas)
    else renderMonthlyTable(datas)
}

const NATURES = ['CM', 'TD', 'TP']

/** Normalise la nature de cours (CM, TD, TP) ; renvoie null si inconnue. */
function normalizeNature(value) {
    const nature = String(value ?? '').trim().toUpperCase()
    return NATURES.includes(nature) ? nature : null
}

/** Le semestre est le numéro renvoyé par le back : 1 à 6, sans préfixe. */
function normalizeSemestre(value) {
    const num = Number(String(value ?? '').replace(/^S/i, '').trim())
    return Number.isInteger(num) && num >= 1 && num <= 6 ? num : null
}

/** Mois ouverts à la saisie : 0 = septembre … 9 = juin. Semestres impairs = sept.→janv. */
function semestreMonths(value) {
    const semestre = normalizeSemestre(value)
    if (!semestre) return null

    return semestre % 2 === 0 ? [5, 6, 7, 8, 9] : [0, 1, 2, 3, 4]
}

/** Indique si un mois (0 = septembre) appartient au semestre donné. */
function isMonthInSemestre(value, month) {
    const months = semestreMonths(value)
    return months === null || months.includes(month)
}

/** Met à jour la liste globale sans être piégé par le paramètre homonyme des render*(). */
function setDatas(lines) {
    if (Array.isArray(lines)) datas = lines
}

/** Semestre d'un mois (0 = septembre) : S1 de septembre à janvier, S2 ensuite. */
function semestreFromMonth(month) {
    return month <= 4 ? 1 : 2
}

/** Ligne correspondant à une ressource, une nature et un semestre. */
function findLine(lines, ressource, nature, semestre) {
    return lines.find(line => line.ressource === ressource
        && String(line.nature ?? '').toUpperCase() === String(nature ?? '').toUpperCase()
        && normalizeSemestre(line.semestre) === normalizeSemestre(semestre))
}

/** Semestre de la ligne à modifier pour un mois donné (repli : parité du mois). */
function semestreForMonth(ressource, nature, month) {
    const line = datas.find(entry => entry.ressource === ressource
        && String(entry.nature ?? '').toUpperCase() === String(nature ?? '').toUpperCase()
        && isMonthInSemestre(entry.semestre, month))

    return normalizeSemestre(line?.semestre) ?? semestreFromMonth(month)
}

/** Convertit une valeur en nombre fini (0 par défaut). */
function toNumber(value) {
    const result = Number(value)
    return Number.isFinite(result) ? result : 0
}

/** Affichage : au plus 2 décimales, sans zéros inutiles. */
function formatHours(value) {
    return String(Math.round(toNumber(value) * 100) / 100)
}

/** Normalise les paiements sur dix mois (septembre à juin). */
function normalizePaiements(value) {
    const source = Array.isArray(value) ? value : []
    return Array.from({ length: 10 }, (_, index) => toNumber(source[index]))
}

/** Heures brutes d'une ligne = somme des 10 mois. */
function lineBrutes(line) {
    return (line.paiements || []).reduce((sum, value) => sum + toNumber(value), 0)
}

/** Somme des lignes affichées ; le HETD vient du back, il n'est pas recalculé ici. */
function annualTotals(lines) {
    return lines.reduce((totals, line) => {
        totals.hetd += toNumber(line.hetd)
        totals.brutes += lineBrutes(line)
        return totals
    }, { hetd: 0, brutes: 0 })
}

/** Clé unique d'une ligne (ressource + nature + semestre). */
function lineKey(entry) {
    return `${entry.ressource}|${String(entry.nature ?? '').toUpperCase()}|${normalizeSemestre(entry.semestre)}`
}

/**
 * Ajoute une ligne d'enseignement pour le vacataire courant.
 *
 * Les arguments peuvent être fournis dans n'importe quel ordre : si la nature
 * est saisie à la place de la ressource (ou inversement), les deux sont
 * permutés. Le back renvoie les lignes à jour et la ligne créée est retournée.
 *
 * @param {string} resource Identifiant ou nom de la ressource.
 * @param {string} type     Nature du cours (CM, TD, TP).
 * @returns {Promise<object|null>} Ligne ajoutée, ou null en cas d'échec.
 */
async function addLine(resource, type) {
    let code = String(resource ?? '').trim()
    let nature = normalizeNature(type)

    if (!nature && normalizeNature(code)) {
        nature = normalizeNature(code)
        code = String(type ?? '').trim()
    }

    if (code === '' || !nature) {
        window.alert("Renseignez une ressource puis une nature de cours (CM, TD ou TP).")
        return null
    }

    if (!current_vac) {
        window.alert("Sélectionnez d'abord un vacataire.")
        return null
    }

    const semestre = semestreFromMonth(current_month)
    const avant = datas.map(lineKey)

    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/bilanhoraire/addline', {
            id: current_vac.id,
            resource: code,
            type: nature,
            semestre,
        })
    )

    if (error) {
        /* Message précis du back : ressource introuvable, doublon, nature inconnue… */
        window.alert(errorMessage || "Une erreur est survenue, la ligne n'a pas été ajoutée.")
        return null
    }

    if (!Array.isArray(data)) {
        console.error('Réponse inattendue de addline :', data)
        window.alert("Le serveur n'a pas renvoyé les lignes. La ressource est probablement inconnue.")
        return null
    }

    datas = data
    renderTable()

    /* La ligne réellement créée (le back peut avoir résolu un nom vers un MAT_ID). */
    return data.find(entry => !avant.includes(lineKey(entry))) ?? null
}

/** Fait clignoter la ligne ajoutée et l'amène à l'écran. */
function highlightLine(added) {
    if (!added) return

    const cible = format === 'annuel' ? lineKey(added) : String(added.ressource ?? '')
    const lignes = Array.from(array.querySelectorAll('.line'))

    const ligne = lignes.find(elt => format === 'annuel'
        ? elt.dataset.lineKey === cible
        : elt.dataset.ressource === cible)

    if (!ligne) return

    ligne.classList.add('just-added')
    ligne.scrollIntoView({ block: 'nearest', behavior: 'smooth' })
    window.setTimeout(() => ligne.classList.remove('just-added'), 2000)
}

/** Câble le formulaire d'ajout de la vue courante (annuel ou mensuel). */
function bindAddLine() {
    const add_line = array.querySelector('.add-line')
    if (!add_line) return

    const button = add_line.querySelector('button')

    loadMaterials().then(() => attachMaterials(add_line.querySelector('.resource')))

    const submit = async () => {
        if (button.disabled) return

        button.disabled = true

        try {
            const added = await addLine(
                add_line.querySelector('.resource').value,
                add_line.querySelector('.type').value,
            )

            if (added) {
                /* renderTable() a remplacé le DOM : on repart du nouveau formulaire. */
                const fresh = array.querySelector('.add-line')
                if (fresh) {
                    fresh.querySelector('.resource').value = ''
                    fresh.querySelector('.type').value = ''
                    fresh.querySelector('.resource').focus()
                }

                highlightLine(added)
            }
        } finally {
            button.disabled = false
        }
    }

    button.addEventListener('click', submit)
    add_line.querySelectorAll('.resource, .type').forEach(input => {
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter') {
                event.preventDefault()
                submit()
            }
        })
    })
}

/** Clé AAAA-MM du mois correspondant à un index (0 = septembre). */
function monthKey(index) {
    const start = academicStartYear()
    const month = index < 4 ? 9 + index : index - 3
    const monthYear = index < 4 ? start : start + 1
    return `${monthYear}-${String(month).padStart(2, '0')}`
}

/** Lit une saisie d'heures ; renvoie null si la valeur est invalide. */
function parseHours(text) {
    const raw = String(text ?? '').replace(/\s+/g, '').replace(',', '.')
    if (raw === '') return 0
    if (!/^\d+(\.\d+)?$/.test(raw)) return null
    return Number(raw)
}

/**
 * Enregistre un nombre d'heures pour un mois donné.
 *
 * @param {string} ressource Ressource de la ligne.
 * @param {string} nature    Nature du cours (CM, TD, TP).
 * @param {number} month     Index du mois (0 = septembre).
 * @param {number} value     Nombre d'heures saisi.
 * @param {number} semestre  Semestre de la ligne.
 * @returns {Promise<Array|boolean|null>} Lignes à jour, true, ou null en cas d'échec.
 */
async function persistHours(ressource, nature, month, value, semestre) {
    if (!current_vac) return null

    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/bilanhoraire/updatehours', {
            id: current_vac.id,
            resource: ressource,
            type: nature,
            semestre,
            periode: monthKey(month),
            value,
        })
    )

    if (error) {
        console.warn("Erreur : " + errorMessage)
        return null
    }

    /* Le back renvoie toutes les lignes à jour (heures, HETD, totaux). */
    return data ?? true
}

/** Quitte le mode édition de toutes les lignes sauf `except`. */
function deactivateRows(except) {
    array.querySelectorAll('.line.editing').forEach(line => {
        if (line === except) return

        if (line.contains(document.activeElement)) document.activeElement.blur()

        line.classList.remove('editing')
        line.querySelectorAll('[contenteditable="true"]').forEach(cell => {
            cell.removeAttribute('contenteditable')
            cell.removeAttribute('inputmode')
        })
    })
}

/**
 * Rend une ligne éditable au clic et gère la saisie des cellules.
 *
 * Active `contenteditable` sur les cellules fournies, valide la saisie au
 * blur (Entrée valide, Échap annule) puis enregistre la valeur via
 * `persistHours`. Les callbacks `identify`, `commit` et `onActivate`
 * permettent d'adapter le comportement au mode annuel ou mensuel.
 *
 * @param {HTMLElement}          line   Ligne concernée.
 * @param {Iterable<HTMLElement>} cells Cellules éditables.
 * @param {{identify: Function, commit: Function, onActivate?: Function}} hooks Callbacks.
 * @returns {void}
 */
function enableCellEditing(line, cells, { identify, commit, onActivate }) {
    const editable = Array.from(cells)

    line.addEventListener('click', event => {
        if (event.target.closest('.suppr, .toggle')) return

        if (!line.classList.contains('editing')) {
            deactivateRows(line)
            line.classList.add('editing')
            editable.forEach(cell => {
                cell.setAttribute('contenteditable', 'true')
                cell.setAttribute('inputmode', 'decimal')
            })
            onActivate?.(line)
        }

        const cell = event.target.closest('[contenteditable="true"]')
        if (cell && editable.includes(cell) && document.activeElement !== cell) {
            cell.focus()
        }
    })

    editable.forEach(cell => {
        let before = cell.textContent

        cell.addEventListener('focus', () => {
            before = cell.textContent
        })

        cell.addEventListener('keydown', event => {
            if (event.key === 'Enter') {
                event.preventDefault()
                cell.blur()
            }

            if (event.key === 'Escape') {
                event.preventDefault()
                cell.textContent = before
                cell.blur()
            }
        })

        cell.addEventListener('blur', async () => {
            const value = parseHours(cell.textContent)

            if (value === null) {
                cell.textContent = before
                return
            }

            cell.textContent = value
            if (String(value) === String(before).trim()) return

            const { ressource, nature, month, semestre } = identify(cell)
            const saved = await persistHours(ressource, nature, month, value, semestre)

            if (!saved) {
                cell.textContent = before
                window.alert("Une erreur est survenue, la modification n'a pas été enregistrée.")
                return
            }

            commit(cell, value, saved)
        })
    })
}

/**
 * Supprime une ou plusieurs lignes d'enseignement après confirmation.
 *
 * @param {Array<{resource: string, type: string, semestre?: number}>} targets Lignes à supprimer.
 * @param {string} [label]  Libellé affiché dans la confirmation.
 * @param {Function} [remove] Nettoyage local à exécuter après suppression.
 * @returns {Promise<void>}
 */
async function deleteRow(targets, label, remove) {
    if (!current_vac) {
        window.alert("Sélectionnez d'abord un vacataire.")
        return
    }

    const list = Array.isArray(targets) ? targets.filter(target => target?.resource) : []

    if (list.length === 0) {
        remove?.()
        renderTable()
        return
    }

    const libelle = label ?? list[0].resource ?? 'cette ligne'
    if (!window.confirm(`Supprimer la ligne « ${libelle} » ?`)) return

    let fresh = null

    for (const target of list) {
        const { data, error, errorMessage } = await apiHelper.safe(() =>
            apiHelper.post('acteurs/bilanhoraire/deleteline', {
                id: current_vac.id,
                resource: target.resource,
                type: target.type,
                semestre: target.semestre,
            })
        )

        if (error) {
            console.warn("Erreur : " + errorMessage)
            window.alert("Une erreur est survenue, la ligne n'a pas été supprimée.")
            return
        }

        if (Array.isArray(data)) fresh = data
    }

    if (Array.isArray(fresh)) datas = fresh
    remove?.()
    renderTable()
}

/** Déplie ou replie une ligne mensuelle. */
function setMonthlyExpanded(line, expanded) {
    line.dataset.expanded = expanded ? 'true' : 'false'

    const toggle = line.querySelector('.toggle')
    if (toggle) {
        toggle.innerHTML = expanded
            ? '<i class="bi bi-dash-lg"></i>'
            : '<i class="bi bi-plus-lg"></i>'
    }
}

/** Retourne (en la créant au besoin) la ligne de données correspondante. */
function ensureEntry(ressource, nature, semestre) {
    let entry = datas.find(data =>
        data.ressource === ressource
        && String(data.nature ?? '').toUpperCase() === nature
        && (!semestre || normalizeSemestre(data.semestre) === normalizeSemestre(semestre))
    )

    if (!entry) {
        entry = {
            ressource,
            nature,
            semestre: normalizeSemestre(semestre) ?? semestreFromMonth(current_month),
            hetd: 0,
            paiements: Array(10).fill(0),
        }
        datas.push(entry)
    }

    if (!Array.isArray(entry.paiements)) entry.paiements = []
    while (entry.paiements.length < 10) entry.paiements.push(0)

    return entry
}

/** Retire de `datas` toutes les entrées satisfaisant le prédicat. */
function removeEntries(predicate) {
    for (let i = datas.length - 1; i >= 0; i--) {
        if (predicate(datas[i])) datas.splice(i, 1)
    }
}

/** Recalcule le total d'une ligne mensuelle puis le total général. */
function updateMonthlyTotal(line) {
    const totalCell = line.querySelector('[data-label="TOTAL"]')
    if (!totalCell) return

    const total = NATURES.reduce((sum, nature) => {
        const cell = line.querySelector(`[data-label="${nature}"]`)
        return sum + (Number(cell?.textContent) || 0)
    }, 0)

    totalCell.textContent = formatHours(total)
    refreshMonthlyTotals()
}

/** Ligne « Total vacataire » : somme des lignes affichées pour le mois courant. */
function refreshMonthlyTotals() {
    const totalLine = array.querySelector('.total-line.monthly')
    if (!totalLine) return

    const rows = Array.from(
        array.querySelectorAll('.line.monthly:not(.legend):not(.total-line)')
    )

    const totals = NATURES.reduce((acc, nature) => {
        acc[nature] = rows.reduce((sum, line) => {
            const cell = line.querySelector(`[data-label="${nature}"]`)
            return sum + (Number(cell?.textContent) || 0)
        }, 0)
        return acc
    }, {})

    NATURES.forEach(nature => {
        const cell = totalLine.querySelector(`[data-label="${nature}"]`)
        if (cell) cell.textContent = formatHours(totals[nature])
    })

    const totalCell = totalLine.querySelector('[data-label="TOTAL"]')
    if (totalCell) {
        totalCell.textContent = formatHours(NATURES.reduce((sum, nature) => sum + totals[nature], 0))
    }
}

/** Met à jour la ligne de total annuel (HETD et heures brutes). */
function refreshAnnualTotals() {
    const totals = annualTotals(datas)
    const totalLine = array.querySelector('.total-line')
    if (!totalLine) return

    const hetdCell = totalLine.querySelector('.hetd-total')
    const totalCell = totalLine.querySelector('.total-total')

    if (hetdCell) hetdCell.textContent = formatHours(totals.hetd)
    if (totalCell) totalCell.textContent = formatHours(totals.brutes)
}

/** Construit le tableau annuel (lignes, totaux et formulaire d'ajout). */
function renderAnnualTable(datas) {
    array.classList.remove('view-monthly')
    array.innerHTML = `
        <div class="line legend">
            <p>Semestre</p>
            <p>Matière / Ressource / SAE</p>
            <p>Nature du cours</p>
            <p>TOTAL HETD</p>
            <div></div>
            <p>TOTAL</p>
        </div>

        <div class="line add-line">
            <button class="bi bi-plus-lg btn-primary">Ajouter une ligne</button>
            <input class="resource" placeholder="Code de la matière / ressource / SAE">
            <input class="type" placeholder="Nature du cours">
            <p>Cliquez sur une ligne pour la modifier</p>
        </div>
    `

    const m_div = array.querySelector('div:not(.line)')
    m_div.innerHTML = `
        <p>Mise en paiement</p>
        <div></div>
    `
    ABREV_MONTHS.forEach(m => {
        const p = document.createElement('p')
        p.textContent = m
        m_div.querySelector('div').appendChild(p)
    })

    const add_line = array.querySelector('.add-line')
    add_line.classList.remove('mensuel')

    datas.forEach(data => {
        data.paiements = normalizePaiements(data.paiements)
        const semestre = normalizeSemestre(data.semestre)
        const editableMonths = semestreMonths(semestre) ?? ABREV_MONTHS.map((_, index) => index)

        const line = document.createElement('div')
        line.className = 'line'
        line.dataset.lineKey = lineKey({ ressource: data.ressource, nature: data.nature, semestre })
        line.innerHTML = `
            <p class="suppr">X</p>
            <p>${data.semestre ?? ''}</p>
            <p class="ressource">${data.ressource ?? ''}</p>
            <p>${data.nature ?? ''}</p>
            <p class="hetd">${formatHours(data.hetd)}</p>
            <div></div>
            <p class="total">${formatHours(lineBrutes(data))}</p>
        `

        const paiement = line.querySelector('div')
        data.paiements.forEach((paie, monthIdx) => {
            const p = document.createElement('p')
            p.textContent = formatHours(paie)
            p.dataset.month = monthIdx

            if (!editableMonths.includes(monthIdx)) {
                p.classList.add('locked')
                p.title = `Hors semestre ${data.semestre ?? ''}`
            }

            paiement.appendChild(p)
        })

        enableCellEditing(line, paiement.querySelectorAll('p:not(.locked)'), {
            identify: cell => ({
                ressource: data.ressource,
                nature: data.nature,
                month: Number(cell.dataset.month),
                semestre,
            }),
            commit: (cell, value, payload) => {
                const month = Number(cell.dataset.month)
                data.paiements[month] = value

                /* Le back renvoie toutes les lignes à jour : HETD et totaux compris. */
                if (Array.isArray(payload)) {
                    setDatas(payload)
                    const fresh = findLine(payload, data.ressource, data.nature, semestre)
                    if (fresh) {
                        data.hetd = fresh.hetd
                        data.total = fresh.total
                        data.paiements = normalizePaiements(fresh.paiements)
                    }
                }

                const hetdCell = line.querySelector('.hetd')
                if (hetdCell) hetdCell.textContent = formatHours(data.hetd)

                const totalCell = line.querySelector('.total')
                if (totalCell) totalCell.textContent = formatHours(lineBrutes(data))

                refreshAnnualTotals()
            },
        })

        line.querySelector('.suppr').addEventListener('click', event => {
            event.stopPropagation()
            deleteRow(
                [{ resource: data.ressource, type: data.nature, semestre }],
                data.ressource,
                () => removeEntries(entry => entry === data)
            )
        })

        array.insertBefore(line, add_line)
    })

    const totals = annualTotals(datas)
    const totalLine = document.createElement('div')
    totalLine.className = 'line total-line'
    totalLine.innerHTML = `
        <p></p>
        <p class="total-label">Total vacataire</p>
        <p></p>
        <p class="hetd-total">${formatHours(totals.hetd)}</p>
        <div></div>
        <p class="total-total">${formatHours(totals.brutes)}</p>
    `

    array.insertBefore(totalLine, add_line)
    bindAddLine()
}

/** Construit le tableau mensuel (lignes CM / TD / TP et total). */
function renderMonthlyTable(datas) {
    array.classList.add('view-monthly')
    array.innerHTML = `
        <div class="line legend monthly">
            <p>Ressources</p>
            <p>CM</p>
            <p>TD</p>
            <p>TP</p>
            <p>TOTAL</p>
        </div>

        <div class="line add-line mensuel">
            <button class="bi bi-plus-lg btn-primary">Ajouter une ligne</button>
            <input class="resource" placeholder="Code de matière / ressource / SAE">
            <input class="type" placeholder="Nature du cours">
            <p>Cliquez sur une ligne pour la modifier</p>
        </div>
    `

    const add_line = array.querySelector('.add-line')

    getMonthlyRows(datas).forEach(row => {
        const line = document.createElement('div')
        line.className = 'line monthly'
        line.dataset.expanded = 'false'
        line.dataset.ressource = row.ressource
        line.innerHTML = `
            <p class="suppr">X</p>
            <p class="ressource">${row.ressource}</p>
            <p data-label="CM">${formatHours(row.CM)}</p>
            <p data-label="TD">${formatHours(row.TD)}</p>
            <p data-label="TP">${formatHours(row.TP)}</p>
            <p data-label="TOTAL">${formatHours(row.TOTAL)}</p>
            <p class="toggle"><i class="bi bi-plus-lg"></i></p>
        `

        const toggle = line.querySelector('.toggle')
        toggle.addEventListener('click', event => {
            event.stopPropagation()
            setMonthlyExpanded(line, line.dataset.expanded !== 'true')
        })

        const hourCells = line.querySelectorAll(
            '[data-label="CM"], [data-label="TD"], [data-label="TP"]'
        )

        /* Verrouille les natures absentes pour le semestre du mois affiché. */
        const natures = new Set(datas
            .filter(entry => entry.ressource === row.ressource
                && isMonthInSemestre(entry.semestre, current_month))
            .map(entry => String(entry.nature ?? '').toUpperCase()))

        hourCells.forEach(cell => {
            if (natures.has(cell.dataset.label)) return
            cell.classList.add('locked')
            cell.title = `Aucune ligne « ${cell.dataset.label} » pour ce semestre`
        })

        enableCellEditing(line, Array.from(hourCells).filter(cell => !cell.classList.contains('locked')), {
            identify: cell => ({
                ressource: row.ressource,
                nature: cell.dataset.label,
                month: current_month,
                semestre: semestreForMonth(row.ressource, cell.dataset.label, current_month),
            }),
            commit: (cell, value, payload) => {
                const nature = cell.dataset.label
                const semestre = semestreForMonth(row.ressource, nature, current_month)

                if (Array.isArray(payload)) {
                    setDatas(payload)
                    const fresh = findLine(payload, row.ressource, nature, semestre)
                    if (fresh) {
                        fresh.paiements = normalizePaiements(fresh.paiements)
                        fresh.paiements[current_month] = value
                    }
                }

                ensureEntry(row.ressource, nature, semestre).paiements[current_month] = value
                updateMonthlyTotal(line)
            },

            onActivate: () => setMonthlyExpanded(line, true),
        })

        line.querySelector('.suppr').addEventListener('click', event => {
            event.stopPropagation()

            const targets = datas
                .filter(entry => entry.ressource === row.ressource)
                .map(entry => ({
                    resource: entry.ressource,
                    type: entry.nature,
                    semestre: normalizeSemestre(entry.semestre),
                }))

            deleteRow(targets, row.ressource, () => {
                removeEntries(entry => entry.ressource === row.ressource)
            })
        })

        array.insertBefore(line, add_line)
    })

    const totalLine = document.createElement('div')
    totalLine.className = 'line monthly total-line'
    totalLine.innerHTML = `
        <p class="suppr"></p>
        <p class="ressource">Total vacataire</p>
        <p data-label="CM">0</p>
        <p data-label="TD">0</p>
        <p data-label="TP">0</p>
        <p data-label="TOTAL">0</p>
        <p class="toggle"></p>
    `

    array.insertBefore(totalLine, add_line)
    refreshMonthlyTotals()
    bindAddLine()
}

/** Agrège les lignes par ressource pour le mois courant. */
function getMonthlyRows(datas) {
    const rows = new Map()

    datas.forEach(data => {
        const key = data.ressource ?? '—'

        if (!rows.has(key)) {
            rows.set(key, { ressource: key, CM: 0, TD: 0, TP: 0, TOTAL: 0 })
        }

        const row = rows.get(key)
        const nature = String(data.nature ?? '').toUpperCase()
        const value = isMonthInSemestre(data.semestre, current_month)
            ? toNumber(data.paiements?.[current_month])
            : 0

        if (nature === 'CM' || nature === 'TD' || nature === 'TP') {
            row[nature] += value
        }
        row.TOTAL += value
    })

    return Array.from(rows.values())
}

/** Vide l'échéancier mensuel. */
function clearEcheancier() {
    Array.from(chrono_line.parentNode.children).forEach(child => {
        if (child !== chrono_line) chrono_line.parentNode.removeChild(child)
    })

    chrono_line.style.display = "none"
}

/** Construit l'échéancier (pastilles de septembre à juin). */
function setEcheancier() {
    clearEcheancier()
    chrono_line.style.display = "flex"

    ABREV_MONTHS.forEach((m, i) => {
        const ech_month = document.createElement('div')
        ech_month.className = 'echeancier-month'
        if (ABREV_MONTHS[current_month] === m) ech_month.classList.add('current-month')
        
        ech_month.innerHTML = `
            <div class="pastille"></div>
            <p>${m}</p>
        `

        ech_month.querySelector('.pastille').addEventListener('click', () => {
            current_month = i
            setFormat()
        })
        
        ech_month.style.setProperty('--pos', (i + 1) / (ABREV_MONTHS.length + 1) * 100 + '%')
        chrono_line.parentElement.appendChild(ech_month)
    })
}

document.addEventListener('pointerdown', event => {
    if (event.target.closest('.line.editing')) return
    deactivateRows()
})

setFormat()

ps.forEach(p => {
    p.addEventListener('click', (e) => {
        format = p.textContent.toLowerCase()
        setFormat()
    })
})

/* -------------------------------------------------------------------------
 * Export du bilan complet au format XLSX
 * ---------------------------------------------------------------------- */

const downloadBtn = document.querySelector('.download-btn')
const sendBtn = document.querySelector('.send-btn')

/** Libellé de l'année universitaire, par exemple « 2026-2027 ». */
function academicYearLabel() {
    const start = academicStartYear()
    return `${start}-${start + 1}`
}

const MOIS_FR = [
    'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
    'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre',
]

/** Même règle que le back : jour >= 16 → mois courant, sinon mois précédent. */
function bilanMonth(date = new Date()) {
    const ref = date.getDate() >= 16
        ? date
        : new Date(date.getFullYear(), date.getMonth() - 1, 1)

    return { month: ref.getMonth() + 1, annee: ref.getFullYear() }
}

/** Libellé du mois du bilan, par exemple « Novembre 2026 ». */
function bilanMonthLabel(date = new Date()) {
    const { month, annee } = bilanMonth(date)
    return `${MOIS_FR[month - 1]} ${annee}`
}

/**
 * Récupère tous les vacataires et leurs lignes pour l'export.
 *
 * @returns {Promise<Array|null>} Vacataires normalisés, ou null en cas d'erreur.
 */
async function fetchAllVacataires() {
    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/bilanhoraire/exportall')
    )

    if (error) {
        console.warn("Erreur : " + errorMessage)
        return null
    }

    return normalizeVacataires(data)
}

/**
 * Propose le téléchargement d'un fichier binaire.
 *
 * @param {Uint8Array} bytes    Contenu du fichier.
 * @param {string}     filename Nom proposé au téléchargement.
 * @returns {void}
 */
function downloadBytes(bytes, filename) {
    const blob = new Blob([bytes], {
        type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    })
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

    for (let offset = 0; offset < bytes.length; offset += chunk) {
        binary += String.fromCharCode(...bytes.subarray(offset, offset + chunk))
    }

    return btoa(binary)
}

downloadBtn.addEventListener('pointerup', event => event.stopPropagation())

/* Génère le classeur complet et déclenche le téléchargement. */
downloadBtn.addEventListener('click', async () => {
    if (downloadBtn.disabled) return
    downloadBtn.disabled = true

    try {
        const vacataires = await fetchAllVacataires()

        if (!vacataires) {
            window.alert("Une erreur est survenue, le tableur n'a pas pu être généré.")
            return
        }

        if (!vacataires.some(vacataire => vacataire.lignes.length > 0)) {
            window.alert("Aucune heure à exporter.")
            return
        }

        const sheets = buildWorkbookSheets(vacataires)
        const bytes = buildXlsx(sheets)

        downloadBytes(bytes, `bilan_horaire_${academicYearLabel()}.xlsx`)
    } catch (error) {
        console.warn(error)
        window.alert("Une erreur est survenue, le tableur n'a pas pu être généré.")
    } finally {
        downloadBtn.disabled = false
    }
})

/* -------------------------------------------------------------------------
 * Envoi des bilans par mail
 *
 * Le front génère les classeurs et les transmet en base64 ; le back résout
 * les adresses (chef de département + PER_MAIL de chaque vacataire) et se
 * charge de l'envoi via SmtpClient.
 * ---------------------------------------------------------------------- */

sendBtn.addEventListener('pointerup', event => event.stopPropagation())

/* Prépare un classeur global et un classeur par vacataire, puis délègue
   l'envoi au back (résolution des adresses et SMTP). */
sendBtn.addEventListener('click', async () => {
    if (sendBtn.disabled) return

    const { month } = bilanMonth()

    if (month === 7 || month === 8) {
        window.alert("Aucun bilan horaire pour juillet et août.")
        return
    }

    const libelle = bilanMonthLabel()
    const vacataires = await fetchAllVacataires()

    if (!vacataires) {
        window.alert("Une erreur est survenue, les bilans n'ont pas pu être préparés.")
        return
    }

    const destinataires = vacataires.filter(vacataire => vacataire.lignes.length > 0)

    if (destinataires.length === 0) {
        window.alert("Aucune heure à envoyer.")
        return
    }

    if (destinataires.some(vacataire => !vacataire.id)) {
        window.alert("Impossible d'identifier un vacataire : envoi annulé.")
        return
    }

    const annee = academicYearLabel()
    const cible = destinataires.length > 1
        ? `${destinataires.length} vacataires`
        : "1 vacataire"

    if (!window.confirm(`Envoyer le bilan de ${libelle} (${annee}) au chef de département et à ${cible} ?`)) {
        return
    }

    sendBtn.disabled = true

    try {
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
            )
        )

        if (error) {
            window.alert(errorMessage || "L'envoi des bilans a échoué.")
            return
        }

        const envoyes = Number(data?.envoyes ?? 0)
        const echecs = Array.isArray(data?.echecs) ? data.echecs : []

        if (echecs.length > 0) {
            console.warn('Échecs d\'envoi :', echecs)

            const details = echecs.slice(0, 3)
                .map(echec => `${echec.id ?? '?'}${echec.motif ? ' — ' + echec.motif : ''}`)
                .join('\n')

            window.alert(
                `${envoyes} envoi(s) réussi(s), ${echecs.length} échec(s) :\n${details}`
                + (echecs.length > 3 ? '\n…' : '')
            )
            return
        }

        window.alert(`Les bilans de ${libelle} ont été envoyés au chef de département et à ${cible}.`)
    } catch (error) {
        console.warn(error)
        window.alert("L'envoi des bilans a échoué.")
    } finally {
        sendBtn.disabled = false
    }
})