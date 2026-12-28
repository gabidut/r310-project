import apiHelper from "../../../../api/index.js"

/**
 * Contrôle d'accès de la page : seuls les enseignants responsables d'au moins
 * une ressource (identifiant présent dans TD_MATIERE) peuvent l'utiliser,
 * ainsi que l'administrateur (101) en lecture seule. Le back renvoie 403 pour
 * les autres ; on affiche alors un message de refus.
 */
const { data: reponseRessources, error: ressourcesError, status: ressourcesStatus } = await apiHelper.safe(() =>
    apiHelper.get("acteurs/demandeenseignant/ressources"))

const ressources = Array.isArray(reponseRessources?.ressources) ? reponseRessources.ressources : null

if (ressourcesError || !ressources || ressources.length === 0) {
    if (ressourcesStatus === 401) window.location.assign('/login')
    else {
        const titre = ressourcesStatus === 403 ? "Accès refusé" : "Accès indisponible"
        const texte = ressourcesStatus === 403 ? "Cette page est réservée aux enseignants responsables d'une ressource." : "Impossible de vérifier vos droits d'accès. Réessayez dans un instant."

        document.body.innerHTML = `
            <div style="max-width: 640px; margin: 64px auto; padding: 0 20px; text-align: center;">
                <h1 style="font-size: 24px; font-weight: 700; color: var(--color-primary, #1E5250); margin: 0 0 12px;">${titre}</h1>
                <p style="font-size: 15px; color: #6B7280; margin: 0 0 24px;">${texte}</p>
                <a href="/" data-link class="btn btn-primary btn-md">Retour à l'accueil</a>
            </div>
        `
    }

    await new Promise(() => {})
}

// Administrateur (101) : accès restreint en lecture seule, envoi impossible.
const lectureSeule = Boolean(reponseRessources?.lectureSeule)

const want_ens = document.querySelector('#want_tit')
const want_vac = document.querySelector('#want_vac')
const want_new = document.querySelector('#want_new')

const is_ens = document.querySelector('.is_ens')
const is_vac = document.querySelector('.is_vac')
const is_new = document.querySelector('.is_new')

const ens_select_pers = is_ens.querySelector('.select_pers')
const ens_selecter = is_ens.querySelector('.selecter')

const vac_select_pers = is_vac.querySelector('.select_pers')
const vac_selecter = is_vac.querySelector('.selecter')

const res_select_pers = document.querySelector('.res-concerned .select_pers')
const res_selecter = document.querySelector('.res-concerned .selecter')

const motif = document.querySelector('#motif')

const boutonEnvoyer = document.querySelector('body > button.btn')

const new_nom = document.querySelector('#new_nom')
const new_prenom = document.querySelector('#new_prenom')
const new_mail = document.querySelector('#new_mail')
const new_tel = document.querySelector('#new_tel')
const champsNouveau = [new_nom, new_prenom, new_mail, new_tel]

// Administrateur (101) : bouton d'envoi grisé et message explicatif.
if (lectureSeule && boutonEnvoyer) {
    boutonEnvoyer.disabled = true
    boutonEnvoyer.setAttribute('aria-disabled', 'true')
    boutonEnvoyer.title = "Accès administrateur en lecture seule : l'envoi est réservé au responsable de la ressource."

    const message = document.createElement('p')
    message.className = 'lecture-seule'
    message.textContent = "Accès administrateur en lecture seule : l'envoi de la demande est réservé au responsable de la ressource."
    boutonEnvoyer.before(message)
}

const PLACEHOLDER_ENS = "Sélectionnez un enseignant"
const PLACEHOLDER_VAC = "Sélectionnez un vacataire"

want_ens.checked = true
want_vac.checked = false
want_new.checked = false

let current_needed = "ens"
let current_pers = null
let current_ressource = null

want_ens.addEventListener('click', () => {
    if (want_ens.checked) {
        is_ens.style.display = "block"
        is_vac.style.display = "none"
        is_new.style.display = "none"
        current_needed = "ens"
    }
})

want_vac.addEventListener('click', () => {
    if (want_vac.checked) {
        is_vac.style.display = "block"
        is_ens.style.display = "none"
        is_new.style.display = "none"
        current_needed = "vac"
    }
})

want_new.addEventListener('click', () => {
    if (want_new.checked) {
        is_new.style.display = "grid"
        is_ens.style.display = "none"
        is_vac.style.display = "none"
        current_needed = "new"
    }
})

// Reflet visuel du type sélectionné dans les boutons du sélecteur segmenté.
;[want_ens, want_vac, want_new].forEach(radio => {
    radio.addEventListener('change', () => {
        ;[want_ens, want_vac, want_new].forEach(item => {
            const bouton = item.closest('.mode-btn')
            if (bouton) bouton.classList.toggle('active', item.checked)
        })
    })
})

// Changement de type d'enseignant : la personne sélectionnée précédemment ne
// doit pas être conservée pour le nouveau type.
want_ens.addEventListener('change', () => {
    if (!want_ens.checked) return
    current_pers = null
    setSelecterLabel(ens_select_pers, PLACEHOLDER_ENS)
})

want_vac.addEventListener('change', () => {
    if (!want_vac.checked) return
    current_pers = null
    setSelecterLabel(vac_select_pers, PLACEHOLDER_VAC)
})

want_new.addEventListener('change', () => {
    if (!want_new.checked) return
    current_pers = null
})

/**
 * Met à jour le libellé d'un sélecteur sans écraser l'icône du chevron.
 *
 * @param {HTMLElement} select_pers Champ de sélection.
 * @param {string}      text        Nouveau libellé.
 * @returns {void}
 */
function setSelecterLabel(select_pers, text) {
    const label = select_pers.querySelector('p:not(.picker-icon)')
    if (label) label.textContent = text
}

/**
 * Prépare un sélecteur : un clic sur le champ ouvre ou referme la liste, un
 * clic sur un élément le sélectionne et referme la liste, et un clic en
 * dehors referme la liste.
 *
 * @param {HTMLElement}   select_pers Champ affichant l'élément sélectionné.
 * @param {HTMLElement}   selecter    Liste déroulante des éléments.
 * @param {Array<object>} datas       Éléments proposés.
 * @param {object}        [options]   Options d'affichage et de sélection.
 * @param {(d: object) => string} [options.formatLabel] Texte affiché pour un élément.
 * @param {(d: object) => void}   [options.onSelect]    Appelé quand un élément est choisi.
 * @returns {void}
 */
function prepareSelecter(select_pers, selecter, datas, options = {}){
    const {
        formatLabel = d => d.prenom + ' ' + d.nom.toUpperCase(),
        onSelect = d => { current_pers = d },
    } = options
    const items = Array.isArray(datas) ? datas : []

    let opened = false

    /** Ouvre la liste sous le champ de sélection. */
    function openSelecter() {
        opened = true
        selecter.style.display = "block"
        selecter.style.left = select_pers.offsetLeft + "px"
        selecter.style.top = select_pers.offsetTop + select_pers.offsetHeight + "px"
    }

    /** Ferme la liste. */
    function closeSelecter() {
        opened = false
        selecter.style.display = "none"
    }

    select_pers.addEventListener('click', () => {
        if (items.length === 0) return
        if (opened) closeSelecter()
        else openSelecter()
    })

    document.addEventListener('click', event => {
        if (!opened) return
        if (select_pers.contains(event.target) || selecter.contains(event.target)) return
        closeSelecter()
    })

    items.forEach(d => {
        const p = document.createElement('p')
        p.textContent = formatLabel(d)

        p.addEventListener('click', () => {
            onSelect(d)
            setSelecterLabel(select_pers, p.textContent)
            closeSelecter()
        })

        selecter.appendChild(p)
    })
}

/**
 * Initialise le sélecteur de ressource : la première ressource est
 * sélectionnée par défaut ; si l'utilisateur n'en a qu'une seule, le
 * sélecteur est désactivé.
 *
 * @param {Array<{id: string, nom: string}>} items Ressources de l'utilisateur.
 * @returns {void}
 */
function initResourceSelecter(items) {
    const premiere = items[0]
    current_ressource = premiere
    setSelecterLabel(res_select_pers, premiere.nom)

    if (items.length === 1) {
        res_select_pers.classList.add('disabled')
        res_select_pers.setAttribute('aria-disabled', 'true')
        return
    }

    prepareSelecter(res_select_pers, res_selecter, items, {
        formatLabel: d => d.nom,
        onSelect: d => { current_ressource = d },
    })
}

initResourceSelecter(ressources)

const { data: vacs, error: vacsError, errorMessage: vacsErrorMessage } = await apiHelper.safe(() =>
    apiHelper.get("acteurs/demandeenseignant/vacataires"))

if (vacsError) console.warn("Erreur : " + vacsErrorMessage)

prepareSelecter(vac_select_pers, vac_selecter, vacs)

const { data: ens, error: ensError, errorMessage: ensErrorMessage } = await apiHelper.safe(() =>
    apiHelper.get("acteurs/demandeenseignant/getallens"))

if (ensError) console.warn("Erreur : " + ensErrorMessage)

prepareSelecter(ens_select_pers, ens_selecter, ens)

/**
 * Ajuste la hauteur du textarea « Motif de la demande » à son contenu : il
 * démarre à sa taille minimale, grandit au fur et à mesure de la saisie
 * jusqu'à la marge du bouton « Envoyer », puis passe en défilement interne.
 *
 * @returns {void}
 */
function autoResizeMotif() {
    if (!motif || !boutonEnvoyer) return

    // Repart de la hauteur naturelle pour mesurer l'espace restant sous le champ.
    motif.style.height = 'auto'
    motif.style.overflowY = 'hidden'

    const style = getComputedStyle(motif)
    const bordures = parseFloat(style.borderTopWidth) + parseFloat(style.borderBottomWidth)
    const rect = motif.getBoundingClientRect()
    const rectBouton = boutonEnvoyer.getBoundingClientRect()
    const margeBouton = parseFloat(getComputedStyle(boutonEnvoyer).marginBottom) || 0

    // Espace occupé sous le textarea (paddings, marges, bouton et sa marge basse).
    const reserve = rectBouton.bottom + margeBouton - rect.bottom
    const maxHeight = Math.max(0, window.innerHeight - rect.top - reserve)
    const contenu = motif.scrollHeight + bordures

    if (contenu > maxHeight) {
        motif.style.height = maxHeight + 'px'
        motif.style.overflowY = 'auto'
    } else motif.style.height = contenu + 'px'
}

if (motif) {
    motif.addEventListener('input', autoResizeMotif)
    window.addEventListener('resize', autoResizeMotif)
    document.querySelectorAll('input[name="choice"]').forEach(radio => radio.addEventListener('click', autoResizeMotif))
}

/**
 * Échappe les caractères HTML d'un texte avant insertion dans une popup.
 *
 * @param {string} texte Texte brut.
 * @returns {string} Texte échappé.
 */
function escapeHtml(texte) {
    return String(texte).replace(/[&<>"']/g, caractere => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caractere])
}

/**
 * Vide les champs saisis et réinitialise les sélections de personne.
 *
 * @returns {void}
 */
function reinitialiserSaisie() {
    champsNouveau.forEach(champ => { if (champ) champ.value = "" })
    if (motif) {
        motif.value = ""
        autoResizeMotif()
    }
    current_pers = null
    setSelecterLabel(ens_select_pers, PLACEHOLDER_ENS)
    setSelecterLabel(vac_select_pers, PLACEHOLDER_VAC)
}

/**
 * Vérifie que tous les champs nécessaires sont renseignés et construit les
 * données à envoyer à l'API. Affiche une alerte et place le focus sur le champ
 * fautif en cas d'oubli.
 *
 * @returns {{ok: true, payload: object, resumeHtml: string}|{ok: false}}
 */
function validerDemande() {
    const erreur = (message, champ = null) => {
        window.alert(message)
        if (champ && typeof champ.focus === 'function') champ.focus()
        return { ok: false }
    }

    const typeApi = current_needed === "ens" ? "titulaire" : current_needed === "vac" ? "vacataire" : "nouveau"

    const payload = { type: typeApi }
    let enseignantResume = ""

    if (typeApi === "titulaire" || typeApi === "vacataire") {
        if (!current_pers || !current_pers.id) return erreur(typeApi === "titulaire" ? "Veuillez sélectionner un enseignant titulaire." : "Veuillez sélectionner un enseignant vacataire.")
        payload.enseignantId = current_pers.id
        enseignantResume = `${current_pers.prenom} ${String(current_pers.nom).toUpperCase()}`
    } else {
        const nom = new_nom.value.trim()
        const prenom = new_prenom.value.trim()
        const mail = new_mail.value.trim()
        const telephone = new_tel.value.trim()

        if (nom === "") return erreur("Veuillez renseigner le nom du nouvel enseignant vacataire.", new_nom)
        if (prenom === "") return erreur("Veuillez renseigner le prénom du nouvel enseignant vacataire.", new_prenom)
        if (mail === "") return erreur("Veuillez renseigner l'adresse e-mail du nouvel enseignant vacataire.", new_mail)
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mail)) return erreur("L'adresse e-mail du nouvel enseignant vacataire n'est pas valide.", new_mail)
        if (telephone === "") return erreur("Veuillez renseigner le numéro de téléphone du nouvel enseignant vacataire.", new_tel)

        payload.nom = nom
        payload.prenom = prenom
        payload.mail = mail
        payload.telephone = telephone
        enseignantResume = `${prenom} ${nom.toUpperCase()}`
    }

    if (!current_ressource || !current_ressource.id) return erreur("Veuillez sélectionner une ressource.")
    payload.ressourceId = current_ressource.id

    const motifTexte = motif ? motif.value.trim() : ""
    if (motifTexte === "") return erreur("Veuillez renseigner le motif de la demande.", motif)
    payload.motif = motifTexte

    const libellesType = {
        titulaire: "Enseignant titulaire",
        vacataire: "Enseignant vacataire existant",
        nouveau: "Nouvel enseignant vacataire",
    }

    let lignes = [
        `<p><strong>Type de demande :</strong> ${libellesType[typeApi]}</p>`,
        `<p><strong>Enseignant :</strong> ${escapeHtml(enseignantResume)}</p>`,
    ]
    if (typeApi === "nouveau") {
        lignes.push(`<p><strong>E-mail :</strong> ${escapeHtml(payload.mail)}</p>`)
        lignes.push(`<p><strong>Téléphone :</strong> ${escapeHtml(payload.telephone)}</p>`)
    }
    lignes.push(`<p><strong>Ressource concernée :</strong> ${escapeHtml(current_ressource.nom)}</p>`)
    lignes.push(`<p><strong>Motif de la demande :</strong><br>${escapeHtml(motifTexte).replace(/\r?\n/g, '<br>')}</p>`)

    return { ok: true, payload, resumeHtml: lignes.join('') }
}

/**
 * Affiche une popup de succès après l'envoi de la demande.
 *
 * @param {string[]} [destinataires] Adresses e-mail des destinataires.
 * @returns {void}
 */
function ouvrirPopupSucces(destinataires) {
    document.querySelector('.modal-overlay')?.remove()

    const liste = Array.isArray(destinataires) && destinataires.length > 0 ? `<p class="modal-details">E-mail envoyé à : ${destinataires.map(escapeHtml).join(', ')}</p>` : ""

    const overlay = document.createElement('div')
    overlay.className = 'modal-overlay'
    overlay.innerHTML = `
        <div class="modal-demande" role="dialog" aria-modal="true" aria-labelledby="demande-titre">
            <h2 id="demande-titre">Demande envoyée</h2>
            <div class="modal-resume">
                <p>Votre demande a bien été envoyée au responsable concerné.</p>
                ${liste}
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-primary btn-sm" data-action="fermer">Fermer</button>
            </div>
        </div>
    `

    const fermerBtn = overlay.querySelector('[data-action="fermer"]')
    const onKeydown = event => { if (event.key === 'Escape') close() }
    function close() {
        document.removeEventListener('keydown', onKeydown)
        overlay.remove()
    }

    fermerBtn.addEventListener('click', close)
    overlay.addEventListener('click', event => { if (event.target === overlay) close() })
    document.addEventListener('keydown', onKeydown)
    document.body.appendChild(overlay)
    fermerBtn.focus()
}

/**
 * Affiche la popup de confirmation puis envoie la demande à l'API.
 *
 * @param {object} payload   Données validées à transmettre.
 * @param {string} resumeHtml Résumé HTML de la demande.
 * @returns {void}
 */
function ouvrirPopupConfirmation(payload, resumeHtml) {
    document.querySelector('.modal-overlay')?.remove()

    const overlay = document.createElement('div')
    overlay.className = 'modal-overlay'
    overlay.innerHTML = `
        <div class="modal-demande" role="dialog" aria-modal="true" aria-labelledby="demande-titre">
            <h2 id="demande-titre">Confirmer l'envoi de la demande</h2>
            <div class="modal-resume">${resumeHtml}</div>
            <p class="modal-error" hidden></p>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary btn-sm" data-action="annuler">Annuler</button>
                <button type="button" class="btn btn-primary btn-sm" data-action="confirmer">Confirmer et envoyer</button>
            </div>
        </div>
    `

    const errorP = overlay.querySelector('.modal-error')
    const annulerBtn = overlay.querySelector('[data-action="annuler"]')
    const confirmerBtn = overlay.querySelector('[data-action="confirmer"]')

    const onKeydown = event => { if (event.key === 'Escape' && !confirmerBtn.disabled) close() }

    function close() {
        document.removeEventListener('keydown', onKeydown)
        overlay.remove()
    }

    annulerBtn.addEventListener('click', close)
    overlay.addEventListener('click', event => { if (event.target === overlay && !confirmerBtn.disabled) close() })
    document.addEventListener('keydown', onKeydown)

    confirmerBtn.addEventListener('click', async () => {
        confirmerBtn.disabled = true
        annulerBtn.disabled = true
        errorP.hidden = true

        const { data, error, errorMessage } = await apiHelper.safe(() =>
            apiHelper.post('acteurs/demandeenseignant/envoyer', payload))

        if (error) {
            confirmerBtn.disabled = false
            annulerBtn.disabled = false
            errorP.textContent = errorMessage || "La demande n'a pas pu être envoyée."
            errorP.hidden = false
            return
        }

        close()
        reinitialiserSaisie()
        ouvrirPopupSucces(data?.destinataires)
    })

    document.body.appendChild(overlay)
    annulerBtn.focus()
}

if (boutonEnvoyer) {
    boutonEnvoyer.addEventListener('click', () => {
        if (lectureSeule) return
        const resultat = validerDemande()
        if (!resultat.ok) return
        ouvrirPopupConfirmation(resultat.payload, resultat.resumeHtml)
    })
}

// Page (re)chargée : tous les champs repartent vides.
is_ens.style.display = "block"
is_vac.style.display = "none"
is_new.style.display = "none"
current_needed = "ens"
reinitialiserSaisie()
