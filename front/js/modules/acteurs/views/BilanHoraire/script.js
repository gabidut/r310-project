import apiHelper from "../../../../api/index.js"
import { buildXlsx } from "./xlsx.js"
import { buildWorkbookSheets, normalizeVacataires } from "./exportWorkbook.js"

const BilanContainer = document.querySelector('#Bilan-container')

const select_pers = document.querySelector('.select_pers')
const selecter = document.querySelector('.selecter')

const temp_text = document.querySelector('.temporal-text')
const year = (new Date()).getFullYear()

function academicStartYear() {
    return (new Date()).getMonth() + 1 > 7 ? year : year - 1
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

/*
const { datas: vacs } = await apiHelper.safe(() => {
    apiHelper.get("acteurs/bilanhoraire/getall")
})*/

const vacs = [{ nom: 'abc', prenom: "def" }]

vacs.forEach(vac => {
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

function openSelecter() {
    selecter.style.display = opened ? "none" : "block"
    if (!opened) {
        selecter.style.left = select_pers.offsetLeft + "px"
        selecter.style.top = select_pers.offsetTop + select_pers.offsetHeight + "px"
    }
}

function setFormat() {
    if (format === 'annuel') {
        ps[0].style.backgroundColor = '#00000050'
        ps[1].style.backgroundColor = '#00000000'
        temp_text.textContent = 'Année ' + ((new Date().getMonth() + 1 > 7) ? year : year - 1) + '/' + ((new Date().getMonth() + 1 > 7) ? year + 1 : year)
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

async function loadDatas() {
    if (!current_vac) return

    const { data, error } = await apiHelper.safe(() =>
        apiHelper.get("acteurs/bilanhoraire/getfromvac", { id: current_vac.id })
    )

    if (!error && Array.isArray(data)) datas = data
}

function renderTable() {
    if (format === 'annuel') renderAnnualTable(datas)
    else renderMonthlyTable(datas)
}

const NATURES = ['CM', 'TD', 'TP']

function normalizeNature(value) {
    const nature = String(value ?? '').trim().toUpperCase()
    return NATURES.includes(nature) ? nature : null
}

async function addLine(resource, type) {
    let code = String(resource ?? '').trim()
    let nature = normalizeNature(type)

    if (!nature && normalizeNature(code)) {
        nature = normalizeNature(code)
        code = String(type ?? '').trim()
    }

    if (code === '' || !nature) {
        window.alert("Le code de ressource ou la nature de cours est invalide.")
        return false
    }

    if (!current_vac) {
        window.alert("Sélectionnez d'abord un vacataire.")
        return false
    }

    const row = {
        ressource: code,
        nature: nature,
        semestre: 'S' + (current_month < 4 ? 1 : 2),
        ponderees: 0,
        hetd: 0,
        total: 0,
        paiements: [],
    }

    const { error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/bilanhoraire/addline', { resource: code, type: nature, id: current_vac.id })
    )

    if (error) {
        console.warn("Erreur : " + errorMessage)
        window.alert("Une erreur est survenue, la ligne n'a pas été ajoutée.")
        return false
    }

    datas.push(row)
    renderTable()

    return true
}

function monthKey(index) {
    const start = academicStartYear()
    const month = index < 4 ? 9 + index : index - 3
    const monthYear = index < 4 ? start : start + 1
    return `${monthYear}-${String(month).padStart(2, '0')}`
}

function parseHours(text) {
    const raw = String(text ?? '').replace(/\s+/g, '').replace(',', '.')
    if (raw === '') return 0
    if (!/^\d+(\.\d+)?$/.test(raw)) return null
    return Number(raw)
}

async function persistHours(ressource, nature, month, value) {
    if (!current_vac) return false

    const { error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/bilanhoraire/updatehours', {
            id: current_vac.id,
            resource: ressource,
            type: nature,
            month,
            periode: monthKey(month),
            value,
        })
    )

    if (error) {
        console.warn("Erreur : " + errorMessage)
        return false
    }

    return true
}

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

            const { ressource, nature, month } = identify(cell)
            const saved = await persistHours(ressource, nature, month, value)

            if (!saved) {
                cell.textContent = before
                window.alert("Une erreur est survenue, la modification n'a pas été enregistrée.")
                return
            }

            commit(cell, value)
        })
    })
}

async function deleteRow(request, remove) {
    const label = request.resource ?? 'cette ligne'

    if (!window.confirm(`Supprimer la ligne « ${label} » ?`)) return

    if (!current_vac) {
        window.alert("Sélectionnez d'abord un vacataire.")
        return
    }

    const { error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/bilanhoraire/deleteline', {
            id: current_vac.id,
            resource: request.resource,
            type: request.type,
        })
    )

    if (error) {
        console.warn("Erreur : " + errorMessage)
        window.alert("Une erreur est survenue, la ligne n'a pas été supprimée.")
        return
    }

    remove()
    renderTable()
}

function setMonthlyExpanded(line, expanded) {
    line.dataset.expanded = expanded ? 'true' : 'false'

    const toggle = line.querySelector('.toggle')
    if (toggle) {
        toggle.innerHTML = expanded
            ? '<i class="bi bi-dash-lg"></i>'
            : '<i class="bi bi-plus-lg"></i>'
    }
}

function ensureEntry(ressource, nature) {
    let entry = datas.find(data =>
        data.ressource === ressource && String(data.nature ?? '').toUpperCase() === nature
    )

    if (!entry) {
        entry = {
            ressource,
            nature,
            semestre: 'S' + (current_month < 4 ? 1 : 2),
            ponderees: 0,
            hetd: 0,
            total: 0,
            paiements: Array(10).fill(0),
        }
        datas.push(entry)
    }

    if (!Array.isArray(entry.paiements)) entry.paiements = []
    while (entry.paiements.length < 10) entry.paiements.push(0)

    return entry
}

function removeEntries(predicate) {
    for (let i = datas.length - 1; i >= 0; i--) {
        if (predicate(datas[i])) datas.splice(i, 1)
    }
}

function updateMonthlyTotal(line) {
    const totalCell = line.querySelector('[data-label="TOTAL"]')
    if (!totalCell) return

    const total = NATURES.reduce((sum, nature) => {
        const cell = line.querySelector(`[data-label="${nature}"]`)
        return sum + (Number(cell?.textContent) || 0)
    }, 0)

    totalCell.textContent = total
}

function renderAnnualTable(datas) {
    array.classList.remove('view-monthly')
    array.innerHTML = `
        <div class="line legend">
            <p>Semestre</p>
            <p>Matière / Ressource / SAE</p>
            <p>Nature du cours</p>
            <p>Heures non pondérées</p>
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

    const resourceInp = add_line.querySelector('.resource')
    const typeInp = add_line.querySelector('.type')

    add_line.querySelector('button').addEventListener('click', async () => {
        const added = await addLine(resourceInp.value, typeInp.value)
        if (added) {
            resourceInp.value = ''
            typeInp.value = ''
        }
    })

    datas.forEach(data => {
        const line = document.createElement('div')
        line.className = 'line'
        line.innerHTML = `
            <p class="suppr">X</p>
            <p>${data.semestre}</p>
            <p>${data.ressource}</p>
            <p>${data.nature}</p>
            <p>${data.ponderees}</p>
            <p>${data.hetd}</p>
            <div></div>
            <p>${data.total}</p>
        `

        const paiement = line.querySelector('div')
        data.paiements.forEach((paie, monthIdx) => {
            const p = document.createElement('p')
            p.textContent = paie
            p.dataset.month = monthIdx
            paiement.appendChild(p)
        })

        enableCellEditing(line, paiement.querySelectorAll('p'), {
            identify: cell => ({
                ressource: data.ressource,
                nature: data.nature,
                month: Number(cell.dataset.month),
            }),
            commit: (cell, value) => {
                data.paiements[Number(cell.dataset.month)] = value
            },
        })

        line.querySelector('.suppr').addEventListener('click', event => {
            event.stopPropagation()
            deleteRow({ resource: data.ressource, type: data.nature }, () => {
                removeEntries(entry => entry === data)
            })
        })

        array.insertBefore(line, add_line)
    })
}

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

    const resourceInp = add_line.querySelector('.resource')
    const typeInp = add_line.querySelector('.type')

    add_line.querySelector('button').addEventListener('click', async () => {
        const added = await addLine(resourceInp.value, typeInp.value)
        if (added) {
            resourceInp.value = ''
            typeInp.value = ''
        }
    })

    getMonthlyRows(datas).forEach(row => {
        const line = document.createElement('div')
        line.className = 'line monthly'
        line.dataset.expanded = 'false'
        line.innerHTML = `
            <p class="suppr">X</p>
            <p class="ressource">${row.ressource}</p>
            <p data-label="CM">${row.CM}</p>
            <p data-label="TD">${row.TD}</p>
            <p data-label="TP">${row.TP}</p>
            <p data-label="TOTAL">${row.TOTAL}</p>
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

        enableCellEditing(line, hourCells, {
            identify: cell => ({
                ressource: row.ressource,
                nature: cell.dataset.label,
                month: current_month,
            }),
            commit: (cell, value) => {
                ensureEntry(row.ressource, cell.dataset.label).paiements[current_month] = value
                updateMonthlyTotal(line)
            },

            onActivate: () => setMonthlyExpanded(line, true),
        })

        line.querySelector('.suppr').addEventListener('click', event => {
            event.stopPropagation()
            deleteRow({ resource: row.ressource }, () => {
                removeEntries(entry => entry.ressource === row.ressource)
            })
        })

        array.insertBefore(line, add_line)
    })
}

function getMonthlyRows(datas) {
    const rows = new Map()

    datas.forEach(data => {
        const key = data.ressource ?? '—'

        if (!rows.has(key)) {
            rows.set(key, { ressource: key, CM: 0, TD: 0, TP: 0, TOTAL: 0 })
        }

        const row = rows.get(key)
        const nature = String(data.nature ?? '').toUpperCase()
        const value = Number(data.paiements?.[current_month] ?? 0)

        if (nature === 'CM' || nature === 'TD' || nature === 'TP') {
            row[nature] += value
        }
        row.TOTAL += value
    })

    return Array.from(rows.values())
}

function clearEcheancier() {
    Array.from(chrono_line.parentNode.children).forEach(child => {
        if (child !== chrono_line) chrono_line.parentNode.removeChild(child)
    })

    chrono_line.style.display = "none"
}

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

function academicYearLabel() {
    const start = academicStartYear()
    return `${start}-${start + 1}`
}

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

sendBtn.addEventListener('click', async () => {
    if (sendBtn.disabled) return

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

    if (!window.confirm(`Envoyer le bilan ${annee} au chef de département et à ${cible} ?`)) {
        return
    }

    sendBtn.disabled = true

    try {
        const complet = bytesToBase64(buildXlsx(buildWorkbookSheets(vacataires)))
        const parts = destinataires.map(vacataire => ({
            id: vacataire.id,
            fichier: bytesToBase64(buildXlsx(buildWorkbookSheets([vacataire]))),
        }))

        const { error, errorMessage } = await apiHelper.safe(() =>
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

        window.alert(`Les bilans ont été envoyés au chef de département et à ${cible}.`)
    } catch (error) {
        console.warn(error)
        window.alert("L'envoi des bilans a échoué.")
    } finally {
        sendBtn.disabled = false
    }
})