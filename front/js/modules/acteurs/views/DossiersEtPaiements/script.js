import apiHelper from "../../../../api/index.js"
import { guardViewAccess } from "../../access.js"

await guardViewAccess(['101', '305', '503'])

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

const select_pers = document.querySelector('.select_pers')
const selecter = document.querySelector('.selecter')
const select_annee = document.querySelector('.select_annee')

const dossier = document.querySelector('.dossier')
const dossier_container = dossier.querySelector('div')
const paiement = document.querySelector('.paiement')

const month_p = document.querySelector('.month')
const paie = document.querySelector('h3')
const status = document.querySelector('.status')

const chrono_line = document.querySelector('.chrono-line')

const MONTHS = ['Septembre', 'Octobre', 'Novembre', 'Décembre', 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin']
const ABREV_MONTHS = ['Sept.', 'Oct.', 'Nov.', 'Déc.', 'Janv.', 'Fév.', 'Mars', 'Avril', 'Mai', 'Juin']

let current_month = 0
let current_vac = null
let is_user_vac = false

let click = false
let opened = false

let datas = { paie: [], dossier: [] }
let selected_year = null

/**
 * Extrait les identifiants de rôle d'un profil utilisateur.
 *
 * @param {object|null} user Profil renvoyé par /auth/me.
 * @returns {string[]} Identifiants de rôle sous forme de chaînes.
 */
function userRoles(user) {
    return (Array.isArray(user?.roles) ? user.roles : [])
        .map(role => String(role?.ROL_ID ?? role?.id ?? role ?? ''))
}

/**
 * Indique si un profil possède au moins un rôle de gestion de la page.
 *
 * @param {string[]} roles Identifiants de rôle de l'utilisateur.
 * @returns {boolean}
 */
function isManager(roles) {
    return roles.some(role => ['101', '305'].includes(role))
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
 * Renvoie l'année de début de l'année scolaire courante.
 *
 * @returns {number} Année de début (ex. 2026 pour 2026-2027).
 */
function currentAcademicYearStart() {
    const now = new Date()
    const mois = now.getMonth() + 1

    return mois >= 9 ? now.getFullYear() : now.getFullYear() - 1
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
        apiHelper.get("acteurs/dossierspaiements/getfromvac", { id: current_vac.id })
    )

    if (error || !data || typeof data !== 'object') {
        if (error) console.warn("Erreur : " + errorMessage)
        datas = { paie: [], dossier: [] }
        return false
    }

    datas = {
        paie: Array.isArray(data.paie) ? data.paie : [],
        dossier: Array.isArray(data.dossier) ? data.dossier : [],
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

    const anneeCourante = currentAcademicYearStart()
    const annees = [...new Set([...anneesPaiements, anneeCourante])].sort((a, b) => b - a)

    selected_year = anneesPaiements.includes(anneeCourante)
        ? anneeCourante
        : (anneesPaiements[0] ?? anneeCourante)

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
function paiementDuMois(annee, index) {
    const mois = index < 4 ? 9 + index : index - 3
    const anneeEffective = index < 4 ? annee : annee + 1
    const cle = `${anneeEffective}-${String(mois).padStart(2, '0')}-01`

    return datas.paie.find(p => String(p.PAI_MOIS ?? '').slice(0, 10) === cle) ?? null
}

/** Affiche le mois courant, le montant, le statut et le dossier du vacataire. */
function setMonth() {
    if (selected_year === null) selected_year = currentAcademicYearStart()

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

    dossier.style.display = "flex"
    paiement.style.display = "flex"

    setDossier()
    setEcheancier()
}

/**
 * Construit la liste des contrôles du dossier à partir des données reçues.
 *
 * Chaque contrôle est rendu sous forme de case à cocher : cochée lorsque
 * CHE_STATUT vaut 1, désactivée pour un utilisateur non vacataire.
 */
function setDossier() {
    dossier_container.innerHTML = ""
    let i = 0

    datas.dossier.forEach(etape => {
        const line = document.createElement('div')
        line.className = "line"
        line.innerHTML = `
            <input type="checkbox" name="step${i}" id="step${i}" ${Number(etape['CHE_STATUT']) === 1 ? 'checked' : ''}${is_user_vac ? '' : ' disabled'}>
            <p>${etape['CHE_LIBELLE']}</p>
        `
        dossier_container.appendChild(line)
        i++
    })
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

const currentUser = apiHelper.auth.getUser() ?? await apiHelper.auth.me()
const currentRoles = userRoles(currentUser)

// Un compte cumulant un rôle de gestion conserve le sélecteur de vacataire,
// même s'il possède aussi le rôle vacataire (503).
is_user_vac = currentRoles.includes('503') && !isManager(currentRoles)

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

    const label = select_pers.querySelector('p:not(.picker-icon)')
    if (label) label.textContent = `${currentUserPrenom} ${currentUserNom}`.trim()

    const loaded = await loadDatas()
    if (loaded) {
        setAnnees()
        setMonth()
    }
} else {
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
            datas = { paie: [], dossier: [] }
            current_month = 0

            const loaded = await loadDatas()
            if (loaded) {
                setAnnees()
                setMonth()
            }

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
}
