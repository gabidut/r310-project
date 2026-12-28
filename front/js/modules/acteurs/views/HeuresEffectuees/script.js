import apiHelper from "../../../../api/index.js"
import { guardViewAccess } from "../../access.js"
import { buildXlsx } from "../xlsx.js"
import { buildMaquetteSheets } from "../exportWorkbook.js"

await guardViewAccess(['101', '201'])

/**
 * Vue « Heures effectuées par ressource ».
 *
 * Page de consultation en lecture seule : pour chaque ressource de la maquette
 * de l'année choisie (cible = adaptation locale), la ligne parente affiche le
 * total des heures, les heures couvertes (déclarations validées), l'écart et le
 * statut. Le déroulé détaille les intervenants par CM / TD / TP / Total. Les
 * heures en attente sont affichées à part ; les heures rejetées sont exclues.
 * Le bouton « Générer la maquette » produit un classeur XLSX (synthèse,
 * récapitulatif des enseignants et une feuille par enseignant) ; il n'est
 * proposé qu'au responsable des heures (rôle 201).
 *
 * Accès : 101 et 201, en lecture seule.
 */

/** Tolérance sur les comparaisons d'heures. */
const EPSILON = 0.005

/** Libellés des statuts de couverture. */
const STATUTS = {
    couvert: 'Couvert',
    non_couvert: 'Non couvert',
    depassement: 'Dépassement',
}

/* ---------- Références DOM ---------- */

const arrayEl = document.querySelector('.array')
const feedbackEl = document.querySelector('.feedback')
const yearSelect = document.getElementById('year-select')
const exportBtn = document.getElementById('btn-export')

/* ---------- État de la page ---------- */

let annees = []
let currentAnnee = null
let niveaux = []
let donnees = null
let expanded = new Set()
let deroulesOuverts = new Set()
let occupe = false
let peutGenererMaquette = false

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

/** Clé d'identité d'une ressource. */
function cleRessource(ressource) {
    return `${ressource.matId}|${ressource.semId}`
}

/* ---------- Messages et état occupé ---------- */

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
    exportBtn.disabled = occupe || !donnees || !peutGenererMaquette
    yearSelect.classList.toggle('disabled', occupe)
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

/* ---------- Rendu ---------- */

/** Rendu d'une ligne d'intervenant du déroulé. */
function renderIntervenant(intervenant) {
    const nom = `${intervenant.prenom ? `${intervenant.prenom} ` : ''}${String(intervenant.nom ?? '').toUpperCase()}`.trim()

    return `
        <tr>
            <td class="col-intervenant">${escapeHtml(nom)}</td>
            <td>${escapeHtml(formatHeures(intervenant.CM))}</td>
            <td>${escapeHtml(formatHeures(intervenant.TD))}</td>
            <td>${escapeHtml(formatHeures(intervenant.TP))}</td>
            <td class="col-total">${escapeHtml(formatHeures(intervenant.total))}</td>
        </tr>
    `
}

/** Intervenants ayant des heures validées (les heures en attente sont à part). */
function intervenantsValides(ressource) {
    const intervenants = Array.isArray(ressource.intervenants) ? ressource.intervenants : []

    return intervenants.filter(intervenant => Number(intervenant.total) > EPSILON)
}

/** Rendu du déroulé des intervenants d'une ressource. */
function renderDeroule(ressource) {
    const intervenants = intervenantsValides(ressource)

    if (intervenants.length === 0) {
        return '<p class="deroule-vide">Aucun intervenant pour cette ressource.</p>'
    }

    const realise = ressource.realise ?? {}

    return `
        <table class="deroule-table">
            <thead>
                <tr>
                    <th class="col-intervenant">Intervenant</th>
                    <th>CM</th>
                    <th>TD</th>
                    <th>TP</th>
                    <th class="col-total">Total</th>
                </tr>
            </thead>
            <tbody>
                ${intervenants.map(renderIntervenant).join('')}
            </tbody>
            <tfoot>
                <tr>
                    <td class="col-intervenant">Total</td>
                    <td>${escapeHtml(formatHeures(realise.CM))}</td>
                    <td>${escapeHtml(formatHeures(realise.TD))}</td>
                    <td>${escapeHtml(formatHeures(realise.TP))}</td>
                    <td class="col-total">${escapeHtml(formatHeures(realise.total))}</td>
                </tr>
            </tfoot>
        </table>
    `
}

/** Rendu d'une carte ressource (ligne parente + déroulé). */
function renderRessource(ressource) {
    const cle = cleRessource(ressource)
    const ouvert = deroulesOuverts.has(cle)
    const cible = Number(ressource.cible?.total) || 0
    const realise = Number(ressource.realise?.total) || 0
    const ecart = round2(Number(ressource.ecart) || 0)
    const statut = String(ressource.statut || 'non_couvert')
    const statutLabel = STATUTS[statut] ?? statut

    const attente = ressource.attente ?? {}
    const attenteTotal = Number(attente.total) || 0
    const attenteLigne = attenteTotal > EPSILON
        ? `<div class="attente-ligne">
                <span class="attente-titre">En attente</span>
                <span class="attente-total">${escapeHtml(formatHeures(attenteTotal))} h</span>
                <span>(CM ${escapeHtml(formatHeures(attente.CM))} h · TD ${escapeHtml(formatHeures(attente.TD))} h · TP ${escapeHtml(formatHeures(attente.TP))} h)</span>
                <span>— non comptées dans les heures couvertes</span>
            </div>`
        : ''

    const nbIntervenants = intervenantsValides(ressource).length
    const code = ressource.codePn ? `<span class="mat-code">${escapeHtml(ressource.codePn)}</span>` : ''
    const semestre = ressource.semestre ? `<span class="sem-chip">S${ressource.semestre}</span>` : ''
    const compteur = `<span class="intervenants-count" title="Intervenants ayant des heures validées">${nbIntervenants} interv.</span>`

    return `
        <article class="ressource-card${ouvert ? ' ouvert' : ''}" data-key="${escapeHtml(cle)}">
            <button type="button" class="ressource-head" data-action="toggle-deroule" data-key="${escapeHtml(cle)}" aria-expanded="${ouvert}">
                <span class="chevron"><i class="bi bi-chevron-right"></i></span>
                <span class="ressource-titre">
                    ${code}
                    <span class="ressource-nom" title="${escapeHtml(ressource.nom)}">${escapeHtml(ressource.nom)}</span>
                </span>
                <span class="ressource-meta">
                    ${semestre}
                    ${compteur}
                </span>
                <span class="ressource-metriques">
                    <span class="metrique metrique-cible">
                        <span class="metrique-label">Total prévu</span>
                        <span class="metrique-valeur">${escapeHtml(formatHeures(cible))} h</span>
                    </span>
                    <span class="metrique metrique-couvert">
                        <span class="metrique-label">Heures couvertes</span>
                        <span class="metrique-valeur">${escapeHtml(formatHeures(realise))} h</span>
                    </span>
                    <span class="metrique metrique-ecart">
                        <span class="metrique-label">Écart</span>
                        <span class="metrique-valeur ${classeEcart(ecart)}">${escapeHtml(formatEcart(ecart))}</span>
                    </span>
                    <span class="metrique metrique-statut">
                        <span class="metrique-label">Statut</span>
                        <span class="badge-statut badge-${escapeHtml(statut)}">${escapeHtml(statutLabel)}</span>
                    </span>
                </span>
            </button>

            ${attenteLigne}

            <div class="deroule"${ouvert ? '' : ' hidden'}>
                ${renderDeroule(ressource)}
            </div>
        </article>
    `
}

/** Rendu d'un accordéon de niveau. */
function renderNiveau(niveau) {
    const ouvert = expanded.has(niveau.niveau)
    const ressources = Array.isArray(niveau.ressources) ? niveau.ressources : []
    const contenu = ressources.length === 0
        ? '<p class="niveau-vide">Aucune ressource pour ce niveau.</p>'
        : ressources.map(renderRessource).join('')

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

/** Rendu complet de la page. */
function render() {
    closeSelecter()

    if (!donnees || niveaux.length === 0) {
        arrayEl.innerHTML = '<p class="array-empty">Aucune ressource n\'est définie pour cette année scolaire.</p>'
        return
    }

    arrayEl.innerHTML = niveaux.map(renderNiveau).join('')
}

/* ---------- Chargement ---------- */

/** Charge la configuration (années scolaires et année courante). */
async function chargerConfiguration() {
    const { data, error, errorMessage, status } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/heureseffectuees/configuration'))

    if (error || !data) {
        if (status === 401) {
            window.location.assign('/login')
            return false
        }

        arrayEl.innerHTML = '<p class="array-empty">La page est momentanément indisponible.</p>'
        showFeedback(errorMessage || 'Impossible de charger la configuration de la page.', 'error')
        return false
    }

    annees = (Array.isArray(data.annees) ? data.annees : []).map(item => ({
        value: Number(item.value),
        label: String(item.label || `${item.value}-${Number(item.value) + 1}`),
    }))

    peutGenererMaquette = Boolean(data.peutGenererMaquette)

    const anneeCourante = Number(data.anneeCourante)
    const valeurs = annees.map(item => item.value)
    currentAnnee = valeurs.includes(anneeCourante)
        ? anneeCourante
        : (valeurs.length > 0 ? valeurs[valeurs.length - 1] : anneeCourante)

    if (annees.length === 0) {
        annees = [{ value: currentAnnee, label: formatAnnee(currentAnnee) }]
    }

    setSelecterLabel(yearSelect, formatAnnee(currentAnnee))
    return true
}

/** Charge et affiche les heures effectuées d'une année scolaire. */
async function chargerDonnees(annee) {
    const { data, error, errorMessage, status } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/heureseffectuees/donnees', { annee }))

    if (error || !data) {
        if (status === 401) {
            window.location.assign('/login')
            return false
        }

        donnees = null
        niveaux = []
        updateToolbar()
        arrayEl.innerHTML = '<p class="array-empty">Impossible de charger les heures effectuées de cette année.</p>'
        showFeedback(errorMessage || 'Impossible de charger les heures effectuées.', 'error')
        return false
    }

    donnees = data
    peutGenererMaquette = Boolean(data.peutGenererMaquette)
    niveaux = (Array.isArray(data.niveaux) ? data.niveaux : []).map(niveau => ({
        niveau: Number(niveau.niveau) || 0,
        libelle: String(niveau.libelle || ''),
        ressources: Array.isArray(niveau.ressources) ? niveau.ressources : [],
    }))

    expanded = new Set()
    deroulesOuverts = new Set()

    updateToolbar()
    render()
    return true
}

/** Met à jour la barre d'outils selon l'état. */
function updateToolbar() {
    exportBtn.hidden = !peutGenererMaquette
    exportBtn.disabled = occupe || !donnees || !peutGenererMaquette
    yearSelect.classList.toggle('disabled', occupe)
    if (currentAnnee !== null) setSelecterLabel(yearSelect, formatAnnee(currentAnnee))
}

/* ---------- Changement d'année ---------- */

/** Charge l'année sélectionnée. */
async function changerAnnee(annee) {
    if (occupe || Number(annee) === Number(currentAnnee)) return

    currentAnnee = Number(annee)
    updateToolbar()
    hideFeedback()

    setOccupe(true)
    showFeedback(`Chargement des heures effectuées de l'année ${formatAnnee(currentAnnee)}…`, 'info')
    const ok = await chargerDonnees(currentAnnee)
    setOccupe(false)
    if (ok) {
        hideFeedback()
    }
}

/* ---------- Export XLSX ---------- */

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

/** Génère et télécharge la maquette XLSX de l'année courante. */
function genererMaquette() {
    if (occupe || !donnees) return
    if (!peutGenererMaquette) {
        showFeedback('Seul le responsable des heures peut générer la maquette.', 'error')
        return
    }

    const ressources = niveaux.flatMap(niveau => Array.isArray(niveau.ressources) ? niveau.ressources : [])
    if (ressources.length === 0) {
        showFeedback('Aucune ressource à exporter pour cette année scolaire.', 'info')
        return
    }

    try {
        const bytes = buildXlsx(buildMaquetteSheets(donnees))
        const label = `${currentAnnee}-${Number(currentAnnee) + 1}`
        const filename = `maquette_heures_effectuees_${label}.xlsx`
        downloadBytes(bytes, filename)
        showFeedback(`Maquette ${filename} téléchargée.`, 'success')
    } catch (error) {
        console.warn(error)
        showFeedback("Une erreur est survenue, la maquette n'a pas pu être générée.", 'error')
    }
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

    exportBtn.addEventListener('click', genererMaquette)

    arrayEl.addEventListener('click', event => {
        const cible = event.target.closest('[data-action]')
        if (!cible || occupe) return

        if (cible.dataset.action === 'toggle-niveau') {
            const niveau = Number(cible.dataset.niveau)
            if (expanded.has(niveau)) expanded.delete(niveau)
            else expanded.add(niveau)
            render()
            return
        }

        if (cible.dataset.action === 'toggle-deroule') {
            const cle = cible.dataset.key
            if (deroulesOuverts.has(cle)) deroulesOuverts.delete(cle)
            else deroulesOuverts.add(cle)

            const carte = cible.closest('.ressource-card')
            if (!carte) return

            const ouvert = deroulesOuverts.has(cle)
            carte.classList.toggle('ouvert', ouvert)
            cible.setAttribute('aria-expanded', ouvert ? 'true' : 'false')
            const deroule = carte.querySelector('.deroule')
            if (deroule) deroule.hidden = !ouvert
        }
    })

    arrayEl.addEventListener('keydown', event => {
        const cible = event.target.closest('[data-action="toggle-niveau"]')
        if (!cible) return
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault()
            cible.click()
        }
    })
}

/* ---------- Initialisation ---------- */

/** Charge la configuration puis les heures effectuées de l'année courante. */
async function init() {
    if (!await chargerConfiguration()) return

    bindEvents()
    updateToolbar()

    setOccupe(true)
    showFeedback(`Chargement des heures effectuées de l'année ${formatAnnee(currentAnnee)}…`, 'info')
    const ok = await chargerDonnees(currentAnnee)
    setOccupe(false)
    if (ok) hideFeedback()
}

await init()
