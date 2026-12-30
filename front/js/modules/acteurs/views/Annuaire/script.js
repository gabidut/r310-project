import apiHelper from "../../../../api/index.js"
import {
    escapeHtml,
    showFeedback as showFeedbackOn,
    hideFeedback as hideFeedbackOn,
} from "../acteurs-common.js"

/**
 * Vue « Annuaire des personnels et des ressources ».
 *
 * Page publique : les visiteurs non connectés consultent les personnels dont
 * le rôle est public (sans bascule ni ressources). Les utilisateurs connectés
 * disposent d'une bascule Personnels / Ressources ; chaque ressource affiche
 * son responsable et ses intervenants.
 */

/* ---------- Références DOM ---------- */

const arrayEl = document.querySelector('.array')
const feedbackEl = document.querySelector('.feedback')
const toggleEl = document.getElementById('view-toggle')
const guestNoteEl = document.getElementById('guest-note')
const organigrammeLink = document.getElementById('organigramme-link')

/* ---------- État de la page ---------- */

let connecte = false
let vue = 'personnels'
let personnels = []
let ressources = []
let occupe = false

/* ---------- Messages ---------- */

/** Affiche un message sous la barre d'outils. */
function showFeedback(message, type = 'info') {
    showFeedbackOn(feedbackEl, message, type)
}

/** Masque le message de retour. */
function hideFeedback() {
    hideFeedbackOn(feedbackEl)
}

/** Active ou désactive l'affichage pendant un chargement. */
function setOccupe(valeur) {
    occupe = Boolean(valeur)
    arrayEl.classList.toggle('busy', occupe)
}

/* ---------- Utilitaires ---------- */

/** Nom complet affiché : « Prénom NOM ». */
function nomComplet(personne) {
    const prenom = String(personne?.prenom ?? '').trim()
    const nom = String(personne?.nom ?? '').trim().toUpperCase()

    return [prenom, nom].filter(Boolean).join(' ')
}

/** Coordonnées (mail et téléphone) d'une personne. */
function renderContacts(personne) {
    const liens = []
    const mail = String(personne?.mail ?? '').trim()
    const telephone = String(personne?.telephone ?? '').trim()

    if (mail) liens.push(`<a class="contact-link" href="mailto:${escapeHtml(mail)}"><i class="bi bi-envelope"></i><span>${escapeHtml(mail)}</span></a>`)

    if (telephone) {
        const tel = telephone.replace(/[^\d+]/g, '')
        liens.push(`<a class="contact-link" href="tel:${escapeHtml(tel)}"><i class="bi bi-telephone"></i><span>${escapeHtml(telephone)}</span></a>`)
    }

    return liens.length > 0 ? `<div class="personne-contact">${liens.join('')}</div>` : ''
}

/* ---------- Rendu ---------- */

/** Rendu de la liste des personnels, regroupés par rôle. */
function renderPersonnels() {
    if (personnels.length === 0) return '<p class="array-empty">Aucun personnel à afficher.</p>'

    return personnels.map(groupe => {
        const personnes = Array.isArray(groupe.personnes) ? groupe.personnes : []
        const compteur = `${personnes.length} personne${personnes.length > 1 ? 's' : ''}`

        return `
            <section class="annuaire-role">
                <header class="annuaire-role-head">
                    <h2 class="annuaire-role-titre">${escapeHtml(groupe.roleLibelle)}</h2>
                    <span class="niveau-count">${escapeHtml(compteur)}</span>
                </header>
                <ul class="annuaire-personnes">
                    ${personnes.map(personne => `
                        <li class="annuaire-personne">
                            <span class="personne-identite">${escapeHtml(nomComplet(personne))}</span>
                            ${renderContacts(personne)}
                        </li>
                    `).join('')}
                </ul>
            </section>
        `
    }).join('')
}

/** Rendu de la liste des ressources avec responsable et intervenants. */
function renderRessources() {
    if (ressources.length === 0) return '<p class="array-empty">Aucune ressource à afficher.</p>'

    return ressources.map(ressource => {
        const code = ressource.codePn ? `<span class="mat-code">${escapeHtml(ressource.codePn)}</span>` : ''
        const semestre = ressource.semestre ? `<span class="sem-chip">S${escapeHtml(ressource.semestre)}</span>` : ''

        const responsable = ressource.responsable
            ? `<div class="annuaire-responsable">
                    <span class="personne-identite">${escapeHtml(nomComplet(ressource.responsable))}</span>
                    ${renderContacts(ressource.responsable)}
                </div>`
            : '<p class="annuaire-vide">Responsable non renseigné.</p>'

        const intervenants = Array.isArray(ressource.intervenants) ? ressource.intervenants : []
        const listeIntervenants = intervenants.length === 0
            ? '<p class="annuaire-vide">Aucun intervenant renseigné.</p>'
            : `<ul class="annuaire-intervenants">
                    ${intervenants.map(intervenant => `
                        <li class="annuaire-intervenant">
                            <span class="intervenant-nom">${escapeHtml(nomComplet(intervenant))}</span>
                            ${renderContacts(intervenant)}
                        </li>
                    `).join('')}
                </ul>`

        return `
            <article class="annuaire-ressource">
                <header class="annuaire-ressource-head">
                    ${code}
                    <h2 class="annuaire-ressource-nom">${escapeHtml(ressource.nom)}</h2>
                    ${semestre}
                </header>
                <div class="annuaire-ressource-body">
                    <section class="annuaire-bloc">
                        <span class="annuaire-bloc-label">Responsable de la ressource</span>
                        ${responsable}
                    </section>
                    <section class="annuaire-bloc">
                        <span class="annuaire-bloc-label">Intervenants</span>
                        ${listeIntervenants}
                    </section>
                </div>
            </article>
        `
    }).join('')
}

/** Met à jour la bascule selon la session et la vue courante. */
function updateToggle() {
    toggleEl.hidden = !connecte
    guestNoteEl.hidden = connecte

    if (!connecte) vue = 'personnels'

    organigrammeLink.hidden = vue === 'ressources'

    toggleEl.querySelectorAll('[data-vue]').forEach(btn => {
        const active = btn.dataset.vue === vue
        btn.classList.toggle('active', active)
        btn.setAttribute('aria-selected', active ? 'true' : 'false')
    })
}

/** Rendu complet de la vue active. */
function render() {
    arrayEl.innerHTML = vue === 'ressources' && connecte ? renderRessources() : renderPersonnels()
}

/* ---------- Chargement ---------- */

/** Charge les données de l'annuaire selon la session. */
async function chargerDonnees() {
    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/annuaire/donnees'))

    if (error || !data) {
        connecte = false
        personnels = []
        ressources = []
        updateToggle()
        arrayEl.innerHTML = '<p class="array-empty">L\'annuaire est momentanément indisponible.</p>'
        showFeedback(errorMessage || "Impossible de charger l'annuaire.", 'error')
        return false
    }

    connecte = Boolean(data.connecte)
    personnels = Array.isArray(data.personnels) ? data.personnels : []
    ressources = Array.isArray(data.ressources) ? data.ressources : []
    vue = 'personnels'

    updateToggle()
    render()
    return true
}

/* ---------- Événements ---------- */

/** Branche les événements de la page. */
function bindEvents() {
    toggleEl.addEventListener('click', event => {
        const btn = event.target.closest('[data-vue]')
        if (!btn || !connecte || occupe) return

        const nouvelleVue = btn.dataset.vue
        if (nouvelleVue !== 'personnels' && nouvelleVue !== 'ressources') return
        if (nouvelleVue === vue) return

        vue = nouvelleVue
        hideFeedback()
        updateToggle()
        render()
    })
}

/* ---------- Initialisation ---------- */

/** Initialise la page. */
async function init() {
    bindEvents()
    setOccupe(true)
    await chargerDonnees()
    setOccupe(false)
}

await init()
