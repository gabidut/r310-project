import apiHelper from "../../../../api/index.js"
import { guardViewAccess } from "../../access.js"
import { roleIdsOf } from "../acteurs-common.js"

await guardViewAccess(['101', '301', '305'])
const roleIds = roleIdsOf(apiHelper.getUser())
const lectureSeule = !roleIds.includes('305')

/**
 * Vue « Mails automatisés » du service des vacataires.
 *
 * Charge les deux gabarits exposés par le back, affiche le mail et ses pièces
 * jointes dans l'éditeur, permet de modifier le texte (gras, italique, listes,
 * alignements…), d'ajouter ou retirer des pièces jointes puis d'enregistrer ou
 * d'envoyer le mail à tous les vacataires.
 *
 * Les pièces jointes ajoutées restent locales tant que l'utilisateur n'a pas
 * cliqué sur « Enregistrer » : c'est cet appel qui téléverse les fichiers et
 * les associe au gabarit, dans une seule transaction côté back.
 *
 * Le back reste l'autorité : chaque route vérifie les rôles 101 / 305, filtre
 * le HTML enregistré et ignore les pièces jointes absentes du disque.
 *
 * @author  joang
 * @version 1.1
 */

const choiceContainer = document.querySelector('.mail-toolbar')
const choiceButtons = Array.from(document.querySelectorAll('.mail-toolbar .mode-btn'))
const mainContainer = document.querySelector('#main-container')

const editor = document.querySelector('.editor')
const formatSelect = editor.querySelector('.format-select')

const textZone = document.querySelector('.text')
const statusLine = document.querySelector('.status')

const pjContainer = document.querySelector('.pj-container')
const pjFile = document.querySelector('.pj-file')
const pjAddButton = document.querySelector('.pj-add')

const saveButton = document.querySelector('.save')
const sendButton = document.querySelector('.send')

const planningDate = document.querySelector('.planning-date')
const planningPeriodicite = document.querySelector('.planning-periodicite')
const planningActif = document.querySelector('.planning-actif')
const planningState = document.querySelector('.planning-state')
const planningSaveButton = document.querySelector('.planning-save')

/** Taille maximale d'une pièce jointe, alignée sur le back (10 Mo). */
const MAX_UPLOAD_BYTES = 10485760

/** Commandes dont l'état actif est reflété dans la barre d'outils. */
const STATEFUL_COMMANDS = [
    'bold', 'italic', 'underline', 'strikeThrough',
    'insertUnorderedList', 'insertOrderedList',
    'justifyLeft', 'justifyCenter', 'justifyRight',
]

/**
 * État de la vue.
 *
 * @type {{
 *   templates: Array<{id: string, libelle: string}>,
 *   currentId: string|null,
 *   piecesJointes: Array<{
 *     id: string|null,
 *     localId?: string,
 *     nom: string,
 *     taille: number,
 *     mime: string,
 *     fichier?: File,
 *     enAttente?: boolean
 *   }>,
 *   dirty: boolean,
 *   busy: boolean
 * }}
 */
const state = {
    templates: [],
    currentId: null,
    piecesJointes: [],
    dirty: false,
    busy: false,
}

/**
 * Affiche un message d'état sous l'éditeur.
 *
 * @param {string} message Texte à afficher.
 * @param {'ok'|'err'|'info'|'busy'|''} [kind] Style du message.
 * @returns {void}
 */
function setStatus(message, kind = '') {
    statusLine.textContent = message
    statusLine.className = 'status'
    if (kind) statusLine.classList.add(`is-${kind}`)
}

/**
 * Active ou désactive les actions pendant une requête.
 *
 * @param {boolean} busy True pour verrouiller les actions.
 * @returns {void}
 */
function setBusy(busy) {
    state.busy = busy
    saveButton.disabled = busy
    sendButton.disabled = busy
    pjAddButton.disabled = busy
    pjFile.disabled = busy
    planningSaveButton.disabled = busy || lectureSeule

    choiceButtons.forEach(button => { if (button.dataset.templateId) button.disabled = busy })
}

/**
 * Formate une taille de fichier en octets, Ko ou Mo.
 *
 * @param {number} bytes Taille en octets.
 * @returns {string} Taille lisible.
 */
function formatSize(bytes) {
    const taille = Number(bytes) || 0

    if (taille >= 1048576) return `${(taille / 1048576).toFixed(1).replace('.', ',')} Mo`
    if (taille >= 1024) return `${Math.round(taille / 1024)} Ko`

    return `${taille} o`
}

/**
 * Retrouve le libellé du gabarit courant.
 *
 * @returns {string} Libellé, ou chaîne vide.
 */
function currentLibelle() {
    const template = state.templates.find(item => item.id === state.currentId)

    return template?.libelle ?? ''
}

/**
 * Indique si la sélection courante se trouve dans l'éditeur.
 *
 * @returns {boolean}
 */
function selectionDansEditeur() {
    const selection = document.getSelection()

    if (!selection || selection.rangeCount === 0) return false

    const noeud = selection.anchorNode

    return Boolean(noeud && (textZone === noeud || textZone.contains(noeud)))
}

/**
 * Met à jour l'état visuel des boutons de la barre d'outils.
 *
 * @returns {void}
 */
function updateToolbarState() {
    const actif = selectionDansEditeur()

    editor.querySelectorAll('button[data-cmd]').forEach(button => {
        const commande = button.dataset.cmd

        if (!actif || !STATEFUL_COMMANDS.includes(commande)) {
            button.classList.remove('is-active')
            return
        }

        try {
            button.classList.toggle('is-active', document.queryCommandState(commande))
        } catch {
            button.classList.remove('is-active')
        }
    })
}

/**
 * Marque le contenu de l'éditeur comme modifié et non encore enregistré.
 *
 * @returns {void}
 */
function markDirty() {
    state.dirty = true
}

/**
 * Affiche la liste des pièces jointes du gabarit courant.
 *
 * Les pièces déjà enregistrées proposent un retrait appliqué au prochain
 * enregistrement ; celles ajoutées dans la session sont marquées comme en
 * attente et ne sont téléversées qu'au clic sur « Enregistrer ».
 *
 * @returns {void}
 */
function renderPiecesJointes() {
    pjContainer.innerHTML = ''

    if (state.piecesJointes.length === 0) {
        const vide = document.createElement('p')
        vide.className = 'pj-empty'
        vide.textContent = 'Aucune pièce jointe.'
        pjContainer.appendChild(vide)
        return
    }

    state.piecesJointes.forEach(piece => {
        const enAttente = Boolean(piece.enAttente)

        const ligne = document.createElement('div')
        ligne.className = enAttente ? 'pj-item is-pending' : 'pj-item'

        const icone = document.createElement('i')
        icone.className = enAttente ? 'bi bi-hourglass-split' : 'bi bi-paperclip'
        icone.setAttribute('aria-hidden', 'true')

        const nom = document.createElement('span')
        nom.className = 'pj-name'
        nom.textContent = piece.nom
        nom.title = enAttente ? `${piece.nom} (sera ajoutée à l’enregistrement)` : piece.nom

        const taille = document.createElement('span')
        taille.className = 'pj-size'
        taille.textContent = formatSize(piece.taille)

        ligne.append(icone, nom, taille)

        if (!lectureSeule) {
            const retirer = document.createElement('button')
            retirer.type = 'button'
            retirer.className = 'pj-remove'
            retirer.title = 'Retirer la pièce jointe'
            retirer.setAttribute('aria-label', `Retirer ${piece.nom}`)
            retirer.innerHTML = '<i class="bi bi-x-lg"></i>'
            retirer.addEventListener('click', () => retirerPiece(piece))
            ligne.appendChild(retirer)
        }

        pjContainer.appendChild(ligne)
    })
}

/**
 * Retire une pièce jointe de la sélection courante.
 *
 * @param {{id: string|null, localId?: string, nom: string, enAttente?: boolean}} piece Pièce jointe concernée.
 * @returns {void}
 */
function retirerPiece(piece) {
    const cle = piece.id ?? piece.localId

    state.piecesJointes = state.piecesJointes.filter(item => (item.id ?? item.localId) !== cle)
    renderPiecesJointes()
    markDirty()

    if (piece.enAttente) setStatus(`« ${piece.nom} » retirée.`, 'info')
    else setStatus(`« ${piece.nom} » sera retirée à l'enregistrement.`, 'info')
}

/**
 * Remplit l'éditeur avec un gabarit chargé.
 *
 * @param {{id: string, objet: string, corps: string, piecesJointes: Array}} template Gabarit reçu de l'API.
 * @returns {void}
 */
function applyTemplate(template) {
    state.currentId = String(template.id)
    state.piecesJointes = Array.isArray(template.piecesJointes) ? template.piecesJointes.slice() : []
    state.dirty = false

    mainContainer.hidden = false
    textZone.innerHTML = template.corps || ''
    formatSelect.value = 'p'
    textZone.scrollTop = 0
    renderPiecesJointes()
    updateToolbarState()
    loadPlanning(state.currentId)
}

/**
 * Formate une date-heure SQL (`AAAA-MM-JJ HH:MM`) pour un champ datetime-local.
 *
 * @param {string} valeur Date-heure reçue de l'API.
 * @returns {string} Valeur au format `AAAA-MM-JJTHH:MM`.
 */
function toDatetimeLocal(valeur) {
    return String(valeur || '').trim().replace(' ', 'T').slice(0, 16)
}

/**
 * Formate une date-heure `AAAA-MM-JJTHH:MM` pour l'affichage lisible.
 *
 * @param {string} valeur Date-heure du champ datetime-local.
 * @returns {string} Date lisible (`JJ/MM/AAAA HH:MM`), ou chaîne vide.
 */
function formatDatetimeLisible(valeur) {
    const [date, heure] = toDatetimeLocal(valeur).split('T')
    if (!date || !heure) return ''

    const [annee, mois, jour] = date.split('-')
    return `${jour}/${mois}/${annee} ${heure}`
}

/**
 * Affiche l'état lisible du planning courant.
 *
 * @param {{dateEnvoi: string, periodicite: string, actif: boolean}} planning Planning affiché.
 * @returns {void}
 */
function renderPlanningState(planning) {
    const periodicite = planning.periodicite === 'mensuelle' ? 'tous les mois' : 'tous les ans'
    const date = formatDatetimeLisible(planning.dateEnvoi)

    if (planning.actif) {
        planningState.textContent = date ? `Planification active (${periodicite}) — prochain envoi le ${date}.` : `Planification active (${periodicite}) — date à définir.`
        planningState.className = 'planning-state is-ok'
    } else {
        planningState.textContent = date ? `Planification désactivée (${periodicite}, date prévue le ${date}).` : 'Planification désactivée.'
        planningState.className = 'planning-state'
    }
}

/**
 * Charge le planning d'envoi d'un gabarit depuis l'API.
 *
 * @param {string} id Identifiant du gabarit.
 * @returns {Promise<void>}
 */
async function loadPlanning(id) {
    planningState.textContent = 'Chargement du planning…'
    planningState.className = 'planning-state'

    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/mailsautomatises/planning', { id }))

    if (state.currentId !== id) return

    if (error || !data?.planning) {
        planningState.textContent = errorMessage || 'Impossible de charger le planning.'
        planningState.className = 'planning-state is-err'
        return
    }

    const planning = data.planning
    planningDate.value = toDatetimeLocal(planning.dateEnvoi)
    planningPeriodicite.value = planning.periodicite === 'mensuelle' ? 'mensuelle' : 'annuelle'
    planningActif.checked = Boolean(planning.actif)
    renderPlanningState(planning)
}

/**
 * Enregistre le planning d'envoi du gabarit courant.
 *
 * @returns {Promise<void>}
 */
async function savePlanning() {
    if (lectureSeule || state.busy) return

    if (!state.currentId) {
        planningState.textContent = 'Sélectionnez d’abord un mail.'
        planningState.className = 'planning-state is-err'
        return
    }

    if (!planningDate.value) {
        planningState.textContent = 'Renseignez une date et une heure d’envoi.'
        planningState.className = 'planning-state is-err'
        planningDate.focus()
        return
    }

    setBusy(true)
    planningState.textContent = 'Enregistrement du planning…'
    planningState.className = 'planning-state'

    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/mailsautomatises/planning', {
            id: state.currentId,
            dateEnvoi: planningDate.value,
            periodicite: planningPeriodicite.value,
            actif: planningActif.checked,
        }))

    setBusy(false)

    if (error || !data?.planning) {
        planningState.textContent = errorMessage || 'Échec de l’enregistrement du planning.'
        planningState.className = 'planning-state is-err'
        return
    }

    planningDate.value = toDatetimeLocal(data.planning.dateEnvoi)
    planningPeriodicite.value = data.planning.periodicite === 'mensuelle' ? 'mensuelle' : 'annuelle'
    planningActif.checked = Boolean(data.planning.actif)
    renderPlanningState(data.planning)
    planningState.textContent = 'Planning enregistré. ' + planningState.textContent
    planningState.className = 'planning-state is-ok'
}

/**
 * Charge un gabarit et ses pièces jointes depuis l'API.
 *
 * @param {string} id Identifiant du gabarit.
 * @returns {Promise<void>}
 */
async function loadTemplate(id) {
    if (state.busy) return

    setBusy(true)
    setStatus('Chargement du mail…', 'busy')

    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/mailsautomatises/get', { id }))

    setBusy(false)

    if (error || !data) {
        setStatus(errorMessage || 'Impossible de charger ce mail.', 'err')
        return
    }

    applyTemplate(data)
    setStatus('')
}

/**
 * Bascule la sélection d'un gabarit (toggle) et charge son contenu.
 *
 * Aucun bouton n'est actif au départ : un premier clic ouvre l'éditeur, un
 * second clic sur le même bouton referme l'éditeur sans perdre le travail en
 * cours (il est réaffiché au clic suivant). Passer à un autre mail demande
 * confirmation si le texte courant n'a pas été enregistré.
 *
 * @param {HTMLButtonElement} button Bouton cliqué.
 * @returns {Promise<void>}
 */
async function selectTemplate(button) {
    if (state.busy) return

    const id = button.dataset.templateId
    if (!id) return

    if (button.classList.contains('active')) {
        button.classList.remove('active')
        button.setAttribute('aria-selected', 'false')
        mainContainer.hidden = true
        setStatus('')
        return
    }

    if (state.dirty && !window.confirm('Des modifications ne sont pas enregistrées. Continuer sans enregistrer ?')) return

    choiceButtons.forEach(item => {
        const actif = item === button
        item.classList.toggle('active', actif)
        item.setAttribute('aria-selected', actif ? 'true' : 'false')
    })

    mainContainer.hidden = false

    if (state.currentId === id) {
        setStatus('')
        return
    }

    await loadTemplate(id)
}

/**
 * Charge la liste des gabarits sans en sélectionner aucun.
 *
 * L'éditeur reste masqué tant que l'utilisateur n'a pas cliqué sur un bouton.
 *
 * @returns {Promise<void>}
 */
async function loadTemplates() {
    setBusy(true)
    setStatus('Chargement des mails…', 'busy')

    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.get('acteurs/mailsautomatises/templates'))

    setBusy(false)

    if (error || !data || !Array.isArray(data.templates)) {
        mainContainer.hidden = false
        setStatus(errorMessage || 'Impossible de charger la liste des mails.', 'err')
        return
    }

    state.templates = data.templates

    if (state.templates.length === 0) {
        mainContainer.hidden = false
        setStatus('Aucun mail automatisé n’est configuré pour ce service.', 'err')
        return
    }

    choiceContainer.hidden = state.templates.length === 0

    choiceButtons.forEach((button, index) => {
        const template = state.templates[index]

        if (!template) {
            button.hidden = true
            delete button.dataset.templateId
            return
        }

        button.hidden = false
        button.dataset.templateId = template.id
        button.textContent = template.libelle
        button.classList.remove('active')
        button.setAttribute('aria-selected', 'false')
    })

    mainContainer.hidden = true
    setStatus('')
}

/**
 * Enregistre le texte et les pièces jointes du gabarit courant.
 *
 * Les pièces ajoutées localement sont envoyées dans le même formulaire : le
 * back les téléverse, les insère en base et associe le tout en une seule
 * transaction. Rien n'est donc enregistré avant ce clic.
 *
 * @returns {Promise<void>}
 */
async function save() {
    if (lectureSeule || state.busy) return

    if (!state.currentId) {
        setStatus('Sélectionnez d’abord un mail.', 'err')
        return
    }

    const formulaire = new FormData()
    formulaire.append('id', state.currentId)
    formulaire.append('corps', textZone.innerHTML)
    formulaire.append('piecesJointesModifiees', '1')

    state.piecesJointes.forEach(piece => {
        if (piece.enAttente && piece.fichier) formulaire.append('fichiers[]', piece.fichier, piece.nom)
        else if (piece.id) formulaire.append('piecesJointes[]', piece.id)
    })

    setBusy(true)
    setStatus('Enregistrement…', 'busy')

    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post('acteurs/mailsautomatises/save', formulaire, { timeout: 120000 }))

    setBusy(false)

    if (error || !data) {
        setStatus(errorMessage || 'Échec de l’enregistrement.', 'err')
        return
    }

    state.currentId = String(data.id)
    state.piecesJointes = Array.isArray(data.piecesJointes) ? data.piecesJointes : []
    state.dirty = false

    renderPiecesJointes()
    setStatus('Modifications enregistrées.', 'ok')
}

/**
 * Ajoute un fichier à la liste locale des pièces jointes en attente.
 *
 * Aucun appel réseau n'est effectué ici : le fichier est conservé en mémoire
 * et ne sera téléversé qu'au prochain enregistrement.
 *
 * @param {File} file Fichier sélectionné.
 * @returns {void}
 */
function addPendingPiece(file) {
    if (lectureSeule || state.busy || !state.currentId) return

    if (file.size <= 0) {
        setStatus('Le fichier est vide.', 'err')
        return
    }

    if (file.size > MAX_UPLOAD_BYTES) {
        setStatus('Fichier trop volumineux (10 Mo maximum).', 'err')
        return
    }

    state.piecesJointes.push({
        id: null,
        localId: `local-${Date.now()}-${Math.random().toString(16).slice(2)}`,
        nom: file.name,
        taille: file.size,
        mime: file.type || 'application/octet-stream',
        fichier: file,
        enAttente: true,
    })

    renderPiecesJointes()
    markDirty()
    setStatus(`« ${file.name} » sera ajoutée à l’enregistrement.`, 'info')
}

/**
 * Envoie le mail courant (texte affiché) à tous les vacataires.
 *
 * @returns {Promise<void>}
 */
async function send() {
    if (lectureSeule || state.busy) return

    if (!state.currentId) {
        setStatus('Sélectionnez d’abord un mail.', 'err')
        return
    }

    if (textZone.textContent.trim() === '') {
        setStatus('Le mail est vide : ajoutez du texte avant de l’envoyer.', 'err')
        textZone.focus()
        return
    }

    if (state.piecesJointes.some(piece => piece.enAttente)) {
        setStatus('Des pièces jointes ne sont pas encore enregistrées : cliquez sur « Enregistrer » avant l’envoi.', 'err')
        return
    }

    const libelle = currentLibelle()
    const cible = state.currentId === '5' ? 'aux vacataires de l’année universitaire en cours' : 'à tous les vacataires'
    if (!window.confirm(`Envoyer « ${libelle} » ${cible} ?`)) return

    setBusy(true)
    setStatus('Envoi en cours…', 'busy')

    const { data, error, errorMessage } = await apiHelper.safe(() =>
        apiHelper.post(
            'acteurs/mailsautomatises/send',
            { id: state.currentId, corps: textZone.innerHTML },
            { timeout: 120000 }
        ))

    setBusy(false)

    if (error || !data) {
        setStatus(errorMessage || 'L’envoi a échoué.', 'err')
        return
    }

    const parties = [`Mail envoyé à ${data.envoyes} vacataire(s).`]

    if (Array.isArray(data.echecs) && data.echecs.length > 0) parties.push(`${data.echecs.length} échec(s).`)
    if (Array.isArray(data.ignorees) && data.ignorees.length > 0) parties.push(`Pièces jointes ignorées (fichier absent) : ${data.ignorees.join(', ')}.`)

    setStatus(parties.join(' '), Array.isArray(data.echecs) && data.echecs.length > 0 ? 'err' : 'ok')
}

/* --- Écouteurs ---------------------------------------------------------- */

choiceButtons.forEach(button => {
    button.addEventListener('click', () => { if (button.dataset.templateId) selectTemplate(button) })
})

editor.addEventListener('mousedown', event => {
    if (lectureSeule) return
    const button = event.target.closest('button[data-cmd]')
    if (!button) return

    event.preventDefault()

    if (state.busy) return

    textZone.focus()
    document.execCommand(button.dataset.cmd, false, null)
    updateToolbarState()
    markDirty()
})

formatSelect.addEventListener('change', () => {
    if (lectureSeule || state.busy) return

    textZone.focus()
    document.execCommand('formatBlock', false, formatSelect.value)
    markDirty()
})

textZone.addEventListener('input', markDirty)

document.addEventListener('selectionchange', updateToolbarState)

pjAddButton.addEventListener('click', () => {
    if (lectureSeule || state.busy) return

    if (!state.currentId) {
        setStatus('Sélectionnez d’abord un mail.', 'err')
        return
    }

    pjFile.click()
})

pjFile.addEventListener('change', () => {
    if (lectureSeule) return
    const file = pjFile.files?.[0]
    pjFile.value = ''

    if (file) addPendingPiece(file)
})

saveButton.addEventListener('click', save)
sendButton.addEventListener('click', send)
planningSaveButton.addEventListener('click', savePlanning)

if (lectureSeule) {
    textZone.setAttribute('contenteditable', 'false')
    textZone.classList.add('read-only')
    editor.querySelectorAll('button, select').forEach(el => { el.disabled = true })
    pjAddButton.hidden = true
    saveButton.hidden = true
    sendButton.hidden = true
    planningDate.disabled = true
    planningPeriodicite.disabled = true
    planningActif.disabled = true
    planningSaveButton.hidden = true
}

await loadTemplates()
