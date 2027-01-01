import apiHelper from "../../../../api/index.js"
import { guardViewAccess } from "../../access.js"
import { academicStartYear, roleIdsOf, createGlobalSelecter } from "../acteurs-common.js"

await guardViewAccess(['101', '301', '305', '503'])

/**
 * Vue « Dossiers et paiements des enseignants vacataires ».
 *
 * Charge, pour le vacataire sélectionné, ses paiements mensuels et les
 * contrôles booléens de son dossier administratif, puis affiche le mois
 * courant et l'échéancier de l'année scolaire choisie.
 *
 * Un compte possédant uniquement le rôle vacataire (503) consulte
 * automatiquement son propre dossier. Les rôles de gestion (101 et 305)
 * conservent le sélecteur de vacataire.
 *
 * @author  joang
 * @version 1.2
 */

const { setSelecterLabel, attachSelecter } = createGlobalSelecter()

const select_pers = document.querySelector('.select_pers')
const select_annee = document.querySelector('.select_annee')

const main_container = document.querySelector('#main-container')
const content = document.querySelector('.content')
const dossier = document.querySelector('.dossier')
const dossier_container = dossier.querySelector('div')
const dossier_feedback = document.querySelector('.dossier-feedback')
const paiement = document.querySelector('.paiement')

const taux_bloc = document.querySelector('.taux')
const form_taux = document.getElementById('form-taux')
const input_taux = document.getElementById('input-taux')
const btn_taux = document.getElementById('btn-taux')
const taux_feedback = document.querySelector('.taux-feedback')

const form_paiement = document.getElementById('form-paiement')
const paiement_estimation = document.getElementById('paiement-estimation')
const input_montant = document.getElementById('input-montant-paiement')
const select_statut = document.getElementById('select-statut-paiement')
const input_date = document.getElementById('input-date-paiement')
const date_champ = document.getElementById('date-paiement-champ')
const btn_paiement = document.getElementById('btn-paiement')
const paiement_feedback = document.querySelector('.paiement-feedback')

const month_p = document.querySelector('.month')
const paie = document.querySelector('h3')
const status = document.querySelector('.status')

const chrono_line = document.querySelector('.chrono-line')

const MONTHS = ['Septembre', 'Octobre', 'Novembre', 'Décembre', 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin']
const ABREV_MONTHS = ['Sept.', 'Oct.', 'Nov.', 'Déc.', 'Janv.', 'Fév.', 'Mars', 'Avril', 'Mai', 'Juin']

const STATUTS_PAIEMENT = ['Prevu', 'En attente', 'Paye']

let current_month = 0
let current_vac = null
let is_user_vac = false
let can_validate_paiement = false
let can_edit_taux = false

let datas = { paie: [], dossier: [], tauxHoraire: null, heuresValidees: {} }
let selected_year = null
let envoi_taux = false
let envoi_paiement = false

/**
 * Indique si un profil possède au moins un rôle de gestion de la page.
 *
 * @param {string[]} roles Identifiants de rôle de l'utilisateur.
 * @returns {boolean}
 */
function isManager(roles) {
    return roles.some(role => ['101', '301', '305'].includes(role))
}

/**
 * Renvoie l'année de début de l'année scolaire d'une date de paiement.
 *
 * Une année scolaire commence en septembre : janvier à août appartiennent
 * à l'année scolaire ouverte l'année civile précédente.
 *
 * @param {string} value Date SQL (ex. « 2026-09-01 »).
 * @returns {number|null} Année de début, ou null si la date est invalide.
 */
function academicYearStartFromDate(value) {
    const [annee, mois] = String(value ?? '').slice(0, 10).split('-').map(Number)

    if (!Number.isInteger(annee) || !Number.isInteger(mois)) return null

    return mois >= 9 ? annee : annee - 1
}

/**
 * Charge les paiements et le dossier du vacataire courant.
 *
 * La réponse de l'API est un objet `{ paie, dossier }` et non un tableau :
 * on vérifie donc simplement qu'une donnée exploitable a été reçue.
 *
 * @returns {Promise<boolean>} True si les données ont été chargées.
 */
async function loadDatas() {
    if (!current_vac?.id) return false

    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.get("acteurs/dossierspaiements/getfromvac", { id: current_vac.id }))

    if (error || !data || typeof data !== 'object') {
        if (error) console.warn("Erreur : " + errorMessage)
        datas = { paie: [], dossier: [], tauxHoraire: null, heuresValidees: {} }
        return false
    }

    datas = {
        paie: Array.isArray(data.paie) ? data.paie : [],
        dossier: Array.isArray(data.dossier) ? data.dossier : [],
        tauxHoraire: data.tauxHoraire !== null && data.tauxHoraire !== undefined && data.tauxHoraire !== '' ? Number(data.tauxHoraire) : null,
        heuresValidees: data.heuresValidees && typeof data.heuresValidees === 'object' && !Array.isArray(data.heuresValidees) ? data.heuresValidees : {},
    }

    return true
}

/**
 * Renseigne le sélecteur d'année scolaire à partir des paiements reçus.
 *
 * L'année courante est toujours proposée. Par défaut, on retient l'année
 * courante si elle contient des paiements, sinon l'année la plus récente
 * qui en contient.
 *
 * @returns {void}
 */
function setAnnees() {
    const anneesPaiements = [...new Set(
        datas.paie
            .map(p => academicYearStartFromDate(p.PAI_MOIS))
            .filter(annee => annee !== null)
    )].sort((a, b) => b - a)

    const anneeCourante = academicStartYear()
    const annees = [...new Set([...anneesPaiements, anneeCourante])].sort((a, b) => b - a)

    selected_year = anneesPaiements.includes(anneeCourante) ? anneeCourante : (anneesPaiements[0] ?? anneeCourante)

    select_annee.innerHTML = ''

    annees.forEach(annee => {
        const option = document.createElement('option')
        option.value = String(annee)
        option.textContent = `${annee}-${annee + 1}`
        select_annee.appendChild(option)
    })

    select_annee.value = String(selected_year)
}

/**
 * Retrouve le paiement correspondant à un mois de l'échéancier.
 *
 * L'échéancier couvre septembre à juin. Les quatre premiers mois appartiennent
 * à l'année de début, les six suivants à l'année suivante.
 *
 * @param {number} annee Année de début de l'année scolaire.
 * @param {number} index Index du mois dans l'échéancier (0 = septembre).
 * @returns {object|null} Paiement trouvé, ou null.
 */
function cleMois(annee, index) {
    const mois = index < 4 ? 9 + index : index - 3
    const anneeEffective = index < 4 ? annee : annee + 1
    const mm = String(mois).padStart(2, '0')

    return {
        moisApi: `${anneeEffective}-${mm}`,
        dateSql: `${anneeEffective}-${mm}-01`,
    }
}

/**
 * Retrouve le paiement correspondant à un mois de l'échéancier.
 *
 * @param {number} annee Année de début de l'année scolaire.
 * @param {number} index Index du mois dans l'échéancier (0 = septembre).
 * @returns {object|null} Paiement trouvé, ou null.
 */
function paiementDuMois(annee, index) {
    const { dateSql } = cleMois(annee, index)

    return datas.paie.find(p => String(p.PAI_MOIS ?? '').slice(0, 10) === dateSql) ?? null
}

/** Formate un nombre d'heures pour l'affichage (2 décimales max, virgule). */
function formatHeures(valeur) {
    const nombre = Number(valeur)
    if (!Number.isFinite(nombre)) return '0'

    return String(Number(nombre.toFixed(2))).replace('.', ',')
}

/**
 * Calcule le montant suggéré pour un mois : heures validées × taux horaire.
 *
 * @param {number} annee Année de début de l'année scolaire.
 * @param {number} index Index du mois dans l'échéancier (0 = septembre).
 * @returns {number|null} Montant arrondi au centime, ou null si incomplet.
 */
function suggestionMontant(annee, index) {
    const { moisApi } = cleMois(annee, index)
    const heures = Number(datas.heuresValidees?.[moisApi] ?? 0)

    if (!Number.isFinite(heures) || heures <= 0) return null
    if (datas.tauxHoraire === null || !Number.isFinite(datas.tauxHoraire)) return null

    return Math.round(heures * datas.tauxHoraire * 100) / 100
}

/** Affiche ou masque le message de retour du formulaire de paiement. */
function showPaiementFeedback(message, type = '') {
    if (!message) {
        paiement_feedback.hidden = true
        paiement_feedback.textContent = ''
        paiement_feedback.className = 'paiement-feedback'
        return
    }

    paiement_feedback.textContent = message
    paiement_feedback.className = `paiement-feedback ${type}`.trim()
    paiement_feedback.hidden = false
}

/** Affiche le champ date uniquement lorsque le statut vaut « Paye ». */
function toggleDatePaiement() {
    const paye = select_statut.value === 'Paye'
    date_champ.hidden = !paye
    input_date.disabled = !paye
    input_date.classList.remove('invalid')
}

/**
 * Renseigne le formulaire de validation mensuelle (réservé au 305).
 *
 * Le montant est prérempli avec le montant déjà enregistré pour le mois, ou
 * à défaut avec la suggestion heures validées × taux horaire (modifiable).
 *
 * @param {object|null} paiementMois Paiement existant pour le mois affiché.
 */
function setPaiementForm(paiementMois) {
    // Un paiement déjà payé est figé : plus de formulaire de validation.
    if (!can_validate_paiement || paiementMois?.PAI_STATUT === 'Paye') {
        form_paiement.hidden = true
        return
    }

    form_paiement.hidden = false

    const { moisApi } = cleMois(selected_year, current_month)
    const heures = Number(datas.heuresValidees?.[moisApi] ?? 0)
    const suggestion = suggestionMontant(selected_year, current_month)

    if (Number.isFinite(heures) && heures > 0 && suggestion !== null) {
        paiement_estimation.textContent = `Estimation : ${formatHeures(heures)} h validées × ${formatTaux(datas.tauxHoraire)} €/h = ${formatTaux(suggestion)} € (ajustable)`
        paiement_estimation.hidden = false
    } else if (Number.isFinite(heures) && heures > 0) {
        paiement_estimation.textContent = `Heures validées : ${formatHeures(heures)} h (taux horaire non renseigné, montant à saisir)`
        paiement_estimation.hidden = false
    } else {
        paiement_estimation.textContent = "Aucune heure validée pour ce mois : saisissez le montant."
        paiement_estimation.hidden = false
    }

    input_montant.value = paiementMois ? formatTaux(paiementMois.PAI_MONTANT) : (suggestion !== null ? formatTaux(suggestion) : '')
    input_montant.classList.remove('invalid')

    const statutExistant = String(paiementMois?.PAI_STATUT ?? '').trim()
    select_statut.value = STATUTS_PAIEMENT.includes(statutExistant) ? statutExistant : 'Prevu'

    input_date.value = paiementMois?.PAI_DATE_PAIEMENT ? String(paiementMois.PAI_DATE_PAIEMENT).slice(0, 10) : ''

    toggleDatePaiement()
    showPaiementFeedback('')
}

/** Affiche le mois courant, le montant, le statut et le dossier du vacataire. */
function setMonth() {
    if (selected_year === null) selected_year = academicStartYear()

    const paiementMois = paiementDuMois(selected_year, current_month)

    month_p.textContent = MONTHS[current_month]

    if (paiementMois) {
        paie.textContent = `${paiementMois.PAI_MONTANT ?? 0}€`

        const statut = String(paiementMois.PAI_STATUT ?? '').trim()
        status.className = "status " + statut.toLowerCase().replace(/\s+/g, '-')
        status.textContent = "Statut : " + (statut || 'Inconnu')
    } else {
        paie.textContent = "—"
        status.className = "status aucun"
        status.textContent = "Aucun paiement"
    }

    main_container.classList.add("has-content")
    content.style.display = "flex"
    dossier.style.display = "flex"
    taux_bloc.style.display = "flex"
    paiement.style.display = "flex"

    setDossier()
    setTaux()
    setPaiementForm(paiementMois)
    setEcheancier()
}

/** Affiche ou masque le message de retour du bloc dossier. */
function showDossierFeedback(message, type = '') {
    if (!message) {
        dossier_feedback.hidden = true
        dossier_feedback.textContent = ''
        dossier_feedback.className = 'dossier-feedback'
        return
    }

    dossier_feedback.textContent = message
    dossier_feedback.className = `dossier-feedback ${type}`.trim()
    dossier_feedback.hidden = false
}

/**
 * Enregistre l'état d'un contrôle du dossier (réservé au vacataire 503).
 *
 * En cas d'erreur, la case reprend son état précédent.
 *
 * @param {object} etape Contrôle du dossier (CHE_ID, CHE_STATUT...).
 * @param {HTMLInputElement} input Case à cocher modifiée.
 */
async function saveDossierControle(etape, input) {
    if (!is_user_vac || !current_vac?.id) return

    const statut = input.checked ? 1 : 0
    input.disabled = true
    showDossierFeedback('')

    const { data, error, errorMessage, status } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/dossierspaiements/dossier', {
            id: current_vac.id,
            cheId: etape.CHE_ID,
            statut,
        }))

    if (status === 401) {
        window.location.assign('/login')
        return
    }

    input.disabled = false

    if (error || !data) {
        input.checked = statut !== 1
        showDossierFeedback(errorMessage || "Impossible d'enregistrer le dossier.", 'error')
        return
    }

    etape.CHE_STATUT = statut
    showDossierFeedback(data.message || 'Dossier mis à jour.', 'success')
}

/**
 * Construit la liste des contrôles du dossier à partir des données reçues.
 *
 * Chaque contrôle est rendu sous forme de case à cocher : cochée lorsque
 * CHE_STATUT vaut 1. Seul le vacataire (503) peut les modifier ; les rôles
 * 305 et 101 les consultent en lecture seule (désactivées).
 */
function setDossier() {
    dossier_container.innerHTML = ""
    showDossierFeedback('')
    let i = 0

    datas.dossier.forEach(etape => {
        const line = document.createElement('div')
        line.className = "line"
        const coche = Number(etape['CHE_STATUT']) === 1
        line.innerHTML = `
            <input type="checkbox" name="step${i}" id="step${i}" ${coche ? 'checked' : ''}${is_user_vac ? '' : ' disabled'}>
            <p>${etape['CHE_LIBELLE']}</p>
        `
        if (is_user_vac) {
            const input = line.querySelector('input')
            input.addEventListener('change', () => saveDossierControle(etape, input))
        }
        dossier_container.appendChild(line)
        i++
    })
}

/** Formate un taux horaire pour le champ de saisie (virgule décimale). */
function formatTaux(valeur) {
    if (valeur === null || valeur === undefined || valeur === '') return ''
    const nombre = Number(valeur)
    if (!Number.isFinite(nombre)) return ''

    return nombre.toFixed(2).replace('.', ',')
}

/** Affiche ou masque le message de retour du bloc taux horaire. */
function showTauxFeedback(message, type = '') {
    if (!message) {
        taux_feedback.hidden = true
        taux_feedback.textContent = ''
        taux_feedback.className = 'taux-feedback'
        return
    }

    taux_feedback.textContent = message
    taux_feedback.className = `taux-feedback ${type}`.trim()
    taux_feedback.hidden = false
}

/** Préremplit le bloc taux horaire depuis les données du vacataire. */
function setTaux() {
    input_taux.value = formatTaux(datas.tauxHoraire)
    input_taux.classList.remove('invalid')
    input_taux.disabled = !can_edit_taux
    btn_taux.hidden = !can_edit_taux
    taux_bloc.classList.toggle('read-only', !can_edit_taux)
    showTauxFeedback('')
}

/** Place les dix mois de l'année scolaire sur la frise chronologique. */
function setEcheancier() {
    Array.from(chrono_line.parentNode.children).forEach(child => {
        if (child !== chrono_line) chrono_line.parentNode.removeChild(child)
    })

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
            setMonth()
        })

        ech_month.style.setProperty('--pos', (i + 1) / (ABREV_MONTHS.length + 1) * 100 + '%')
        chrono_line.parentElement.appendChild(ech_month)
    })
}

select_annee.addEventListener('change', () => {
    selected_year = Number(select_annee.value)
    setMonth()
})

input_taux.addEventListener('input', () => {
    input_taux.classList.remove('invalid')
})

form_taux.addEventListener('submit', async event => {
    event.preventDefault()
    if (envoi_taux || is_user_vac || !can_edit_taux || !current_vac?.id) return

    const brut = input_taux.value.trim()
    if (brut !== '' && !/^\d{1,5}([.,]\d{1,2})?$/.test(brut)) {
        input_taux.classList.add('invalid')
        showTauxFeedback("Taux horaire invalide : nombre positif avec au plus 2 décimales attendu.", 'error')
        return
    }

    envoi_taux = true
    btn_taux.disabled = true
    showTauxFeedback('')

    const { data, error, errorMessage, status } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/dossierspaiements/taux-horaire', { id: current_vac.id, taux: brut })
    )

    envoi_taux = false
    btn_taux.disabled = false

    if (status === 401) {
        window.location.assign('/login')
        return
    }

    if (error || !data) {
        showTauxFeedback(errorMessage || "Impossible d'enregistrer le taux horaire.", 'error')
        return
    }

    datas.tauxHoraire = data.tauxHoraire !== null && data.tauxHoraire !== undefined ? Number(data.tauxHoraire) : null
    input_taux.value = formatTaux(datas.tauxHoraire)
    showTauxFeedback(data.message || 'Taux horaire enregistré.', 'success')

    // La suggestion et le préremplissage dépendent du taux : on rafraîchit le formulaire.
    if (can_validate_paiement && selected_year !== null) {
        const paiementMois = paiementDuMois(selected_year, current_month)
        setPaiementForm(paiementMois)
        showTauxFeedback(data.message || 'Taux horaire enregistré.', 'success')
    }
})

select_statut.addEventListener('change', toggleDatePaiement)

input_montant.addEventListener('input', () => {
    input_montant.classList.remove('invalid')
})

input_date.addEventListener('input', () => {
    input_date.classList.remove('invalid')
})

form_paiement.addEventListener('submit', async event => {
    event.preventDefault()
    if (!can_validate_paiement || envoi_paiement || !current_vac?.id || selected_year === null) return

    const montantBrut = input_montant.value.trim()
    const montantNombre = Number(montantBrut.replace(',', '.'))
    if (!/^\d{1,8}([.,]\d{1,2})?$/.test(montantBrut) || !Number.isFinite(montantNombre) || montantNombre <= 0) {
        input_montant.classList.add('invalid')
        showPaiementFeedback("Montant invalide : nombre positif avec au plus 2 décimales attendu.", 'error')
        return
    }

    const statut = select_statut.value
    if (!STATUTS_PAIEMENT.includes(statut)) {
        showPaiementFeedback("Statut invalide.", 'error')
        return
    }

    const date = input_date.value.trim()
    if (statut === 'Paye' && !/^\d{4}-\d{2}-\d{2}$/.test(date)) {
        input_date.classList.add('invalid')
        showPaiementFeedback("Date de paiement requise lorsque le statut vaut Payé.", 'error')
        return
    }

    const { moisApi, dateSql } = cleMois(selected_year, current_month)

    envoi_paiement = true
    btn_paiement.disabled = true
    showPaiementFeedback('')

    const { data, error, errorMessage, status } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/dossierspaiements/paiement', {
            id: current_vac.id,
            mois: moisApi,
            montant: montantBrut,
            statut,
            datePaiement: statut === 'Paye' ? date : '',
        }))

    envoi_paiement = false
    btn_paiement.disabled = false

    if (status === 401) {
        window.location.assign('/login')
        return
    }

    if (error || !data) {
        showPaiementFeedback(errorMessage || "Impossible d'enregistrer le paiement.", 'error')
        return
    }

    if (data.paiement) {
        datas.paie = datas.paie.filter(p => String(p.PAI_MOIS ?? '').slice(0, 10) !== dateSql)
        datas.paie.push(data.paiement)
    }

    setMonth()
    showPaiementFeedback(data.message || 'Paiement enregistré.', 'success')
})

const currentUser = apiHelper.auth.getUser() ?? await apiHelper.auth.me()
const currentRoles = roleIdsOf(currentUser)

// Un compte cumulant un rôle de gestion conserve le sélecteur de vacataire,
// même s'il possède aussi le rôle vacataire (503).
is_user_vac = currentRoles.includes('503') && !isManager(currentRoles)
can_validate_paiement = currentRoles.includes('305')
can_edit_taux = currentRoles.includes('101') || currentRoles.includes('305')

// Chef de département (301) et vacataire (503) : taux horaire en lecture seule.
if (!can_edit_taux) {
    input_taux.disabled = true
    btn_taux.hidden = true
    taux_bloc.classList.add('read-only')
}

if (is_user_vac) {
    const currentUserId = currentUser.id ?? currentUser.PER_ID
    const currentUserNom = currentUser.nom ?? currentUser.PER_NOM ?? ''
    const currentUserPrenom = currentUser.prenom ?? currentUser.PER_PRENOM ?? ''

    select_pers.style.display = "none"
    current_vac = {
        id: currentUserId,
        nom: currentUserNom,
        prenom: currentUserPrenom,
    }

    setSelecterLabel(select_pers, `${currentUserPrenom} ${currentUserNom}`.trim())

    const loaded = await loadDatas()
    if (loaded) {
        setAnnees()
        setMonth()
    }
} else {
    const { data: vacs, error: vacsError, errorMessage: vacsErrorMessage } = await apiHelper.safe(() =>
        apiHelper.get("acteurs/bilanhoraire/getall"))

    if (vacsError) console.warn("Erreur : " + vacsErrorMessage)

    attachSelecter(select_pers, () => ({
        items: Array.isArray(vacs) ? vacs : [],
        formatLabel: vac => `${vac.prenom ?? ''} ${vac.nom ?? ''}`.trim(),
        valueOf: vac => vac.id,
        selectedValue: current_vac?.id,
        onSelect: async vac => {
            current_vac = vac
            datas = { paie: [], dossier: [], tauxHoraire: null, heuresValidees: {} }
            current_month = 0

            const loaded = await loadDatas()
            if (loaded) {
                setAnnees()
                setMonth()
            }
        },
    }))
}
