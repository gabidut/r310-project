import apiHelper from "../../../../api/index.js"
import { guardViewAccess } from "../../access.js"
import { buildXlsx } from "../xlsx.js"
import { buildFichesServiceSheets, buildMaquetteSheets } from "../exportWorkbook.js"
import {
    EPSILON,
    escapeHtml,
    round2,
    formatHeures,
    formatEcart,
    classeEcart,
    cleRessource,
    downloadBytes,
    showFeedback as showFeedbackOn,
    hideFeedback as hideFeedbackOn,
    createGlobalSelecter,
} from "../acteurs-common.js"

await guardViewAccess(['101', '201', '301'])

/**
 * Vue « Heures effectuées par ressource ».
 *
 * Page de consultation en lecture seule : pour chaque ressource de la maquette
 * de l'année choisie (cible = adaptation locale), la ligne parente affiche le
 * total des heures, les heures couvertes (déclarations validées), l'écart et le
 * statut. Le déroulé détaille les intervenants par CM / TD / TP / Total. Les
 * heures en attente sont affichées à part ; les heures rejetées sont exclues.
 * Deux exports XLSX sont proposés au responsable des heures (rôle 201) :
 *   - « Générer les fiches de service » : une feuille par enseignant dans un
 *     même classeur, fidèle à la fiche de service historique ;
 *   - « Générer la maquette » : une feuille par année (1A / 2A / 3A) avec les
 *     trois volets Référentiel National / Adaptation locale / Réalisé.
 *
 * Accès : 101 et 201, en lecture seule.
 */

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
const exportFichesBtn = document.getElementById('btn-export-fiches')
const exportMaquetteBtn = document.getElementById('btn-export-maquette')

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

/** Libellé d'une année universitaire. */
function formatAnnee(valeur) {
    const annee = Number(valeur)
    const trouvee = annees.find(item => Number(item.value) === annee)
    if (trouvee) return trouvee.label

    return Number.isFinite(annee) ? `${annee}-${annee + 1}` : ''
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
    const exportsDesactives = occupe || !donnees || !peutGenererMaquette
    exportFichesBtn.disabled = exportsDesactives
    exportMaquetteBtn.disabled = exportsDesactives
    yearSelect.classList.toggle('disabled', occupe)
}

/* ---------- Sélecteur flottant ---------- */

const { closeSelecter, setSelecterLabel, attachSelecter } = createGlobalSelecter()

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

    if (intervenants.length === 0) return '<p class="deroule-vide">Aucun intervenant pour cette ressource.</p>'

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
    const sansIntervenant = nbIntervenants === 0
    const code = ressource.codePn ? `<span class="mat-code">${escapeHtml(ressource.codePn)}</span>` : ''
    const semestre = ressource.semestre ? `<span class="sem-chip">S${ressource.semestre}</span>` : ''
    const compteur = `<span class="intervenants-count${sansIntervenant ? ' intervenants-count-vide' : ''}" title="${sansIntervenant ? 'Aucun intervenant avec des heures validées' : 'Intervenants ayant des heures validées'}">${nbIntervenants} interv.</span>`

    return `
        <article class="ressource-card${ouvert ? ' ouvert' : ''}${sansIntervenant ? ' sans-intervenant' : ''}" data-key="${escapeHtml(cle)}">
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
    currentAnnee = valeurs.includes(anneeCourante) ? anneeCourante : (valeurs.length > 0 ? valeurs[valeurs.length - 1] : anneeCourante)

    if (annees.length === 0) annees = [{ value: currentAnnee, label: formatAnnee(currentAnnee) }]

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
    const exportsDesactives = occupe || !donnees || !peutGenererMaquette
    exportFichesBtn.hidden = !peutGenererMaquette
    exportMaquetteBtn.hidden = !peutGenererMaquette
    exportFichesBtn.disabled = exportsDesactives
    exportMaquetteBtn.disabled = exportsDesactives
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
    if (ok) hideFeedback()
}

/* ---------- Export XLSX ---------- */

/** Indique si l'export XLSX est autorisé et possible pour l'année affichée. */
function exportPossible() {
    if (occupe || !donnees) return false
    if (!peutGenererMaquette) {
        showFeedback('Seul le responsable des heures peut générer les exports.', 'error')
        return false
    }
    return true
}

/** Génère et télécharge les fiches de service XLSX de l'année courante. */
function genererFichesService() {
    if (!exportPossible()) return

    const ressources = niveaux.flatMap(niveau => Array.isArray(niveau.ressources) ? niveau.ressources : [])
    if (ressources.length === 0) {
        showFeedback('Aucune ressource à exporter pour cette année scolaire.', 'info')
        return
    }

    try {
        const bytes = buildXlsx(buildFichesServiceSheets(donnees))
        const label = `${currentAnnee}-${Number(currentAnnee) + 1}`
        const filename = `fiches_de_service_${label}.xlsx`
        downloadBytes(bytes, filename)
        showFeedback(`Fiches de service ${filename} téléchargées.`, 'success')
    } catch (error) {
        console.warn(error)
        showFeedback("Une erreur est survenue, les fiches de service n'ont pas pu être générées.", 'error')
    }
}

/** Génère et télécharge la maquette trois volets XLSX de l'année courante. */
function genererMaquette() {
    if (!exportPossible()) return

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

    exportFichesBtn.addEventListener('click', genererFichesService)
    exportMaquetteBtn.addEventListener('click', genererMaquette)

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
