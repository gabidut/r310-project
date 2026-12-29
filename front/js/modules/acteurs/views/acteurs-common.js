/**
 * Vues Acteurs — utilitaires JS partagés.
 *
 * Centralise les fonctions et composants identiques d'une vue à l'autre :
 * sélecteur flottant global, messages de retour, formatage des heures et des
 * écarts, téléchargement de fichiers et calculs d'année scolaire.
 *
 * Chaque vue conserve ses propres règles métier et importe uniquement ce dont
 * elle a besoin depuis ce module.
 */

/** Tolérance sur les comparaisons d'heures. */
export const EPSILON = 0.005

/**
 * Échappe les caractères HTML d'un texte avant insertion dans le DOM.
 *
 * @param {*} texte Valeur à échapper.
 * @returns {string} Texte échappé.
 */
export function escapeHtml(texte) {
    return String(texte ?? '').replace(/[&<>"']/g, caractere => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[caractere])
}

/**
 * Arrondit une valeur à deux décimales.
 *
 * @param {*} valeur Valeur numérique ou convertible.
 * @returns {number} Valeur arrondie.
 */
export function round2(valeur) {
    return Math.round((Number(valeur) + Number.EPSILON) * 100) / 100
}

/**
 * Formate un nombre d'heures sans zéro décimal inutile.
 *
 * @param {*} valeur Nombre d'heures.
 * @returns {string} Heures formatées (ex. « 12,5 »), ou chaîne vide si invalide.
 */
export function formatHeures(valeur) {
    const texte = String(valeur ?? '').trim().replace(',', '.')
    if (texte === '') return ''

    const nombre = Number(texte)
    if (!Number.isFinite(nombre)) return ''

    const arrondi = round2(nombre)
    if (Number.isInteger(arrondi)) return String(arrondi)

    return arrondi.toFixed(2).replace(/0$/, '').replace('.', ',')
}

/**
 * Formate un écart d'heures signé.
 *
 * @param {*} valeur Écart en heures.
 * @returns {string} Écart formaté (ex. « +2 h », « -1,5 h », « 0 h »).
 */
export function formatEcart(valeur) {
    const ecart = round2(Number(valeur) || 0)
    if (Math.abs(ecart) <= EPSILON) return '0 h'

    return `${ecart > 0 ? '+' : '-'}${formatHeures(Math.abs(ecart))} h`
}

/**
 * Classe CSS d'un écart d'heures.
 *
 * @param {number} ecart Écart en heures.
 * @returns {'ecart-zero'|'ecart-positif'|'ecart-negatif'}
 */
export function classeEcart(ecart) {
    if (Math.abs(ecart) <= EPSILON) return 'ecart-zero'

    return ecart > 0 ? 'ecart-positif' : 'ecart-negatif'
}

/**
 * Convertit une saisie d'heures en nombre valide (0 à 999,99, deux décimales).
 *
 * @param {*} value Valeur saisie.
 * @returns {number|null} Nombre d'heures, ou null si la saisie est invalide.
 */
export function parseHeures(value) {
    const texte = String(value ?? '').trim().replace(',', '.')
    if (texte === '') return 0
    if (!/^\d{1,3}(?:\.\d{1,2})?$/.test(texte)) return null

    const nombre = Number(texte)
    if (!Number.isFinite(nombre) || nombre < 0 || nombre > 999.99) return null

    return round2(nombre)
}

/**
 * Année de début de l'année scolaire courante (septembre à août).
 *
 * @param {Date} [date] Date de référence.
 * @returns {number} Année de début (ex. 2026 pour 2026-2027).
 */
export function academicStartYear(date = new Date()) {
    const mois = date.getMonth() + 1

    return mois >= 9 ? date.getFullYear() : date.getFullYear() - 1
}

/**
 * Extrait les identifiants de rôle d'un profil utilisateur.
 *
 * @param {object|null} user Profil renvoyé par l'API.
 * @returns {string[]} Identifiants de rôle sous forme de chaînes.
 */
export function roleIdsOf(user) {
    return (Array.isArray(user?.roles) ? user.roles : []).map(role => String(role?.ROL_ID ?? role?.id ?? role ?? ''))
}

/**
 * Clé d'une ressource de maquette (matière + semestre).
 *
 * @param {{matId: string|number, semId: string|number}} ressource Ressource.
 * @returns {string}
 */
export function cleRessource(ressource) {
    return `${ressource.matId}|${ressource.semId}`
}

/**
 * Télécharge des octets sous forme de fichier.
 *
 * @param {Uint8Array|ArrayBuffer} bytes Contenu du fichier.
 * @param {string} filename Nom du fichier téléchargé.
 * @returns {void}
 */
export function downloadBytes(bytes, filename) {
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

/**
 * Affiche un message de retour sous la barre d'outils.
 *
 * @param {HTMLElement} element Élément `.feedback` de la vue.
 * @param {string} message Texte du message.
 * @param {'info'|'success'|'error'} [type] Nature du message.
 * @returns {void}
 */
export function showFeedback(element, message, type = 'info') {
    if (!element) return
    element.textContent = message
    element.className = `feedback ${type}`
    element.hidden = false
}

/**
 * Masque le message de retour sous la barre d'outils.
 *
 * @param {HTMLElement} element Élément `.feedback` de la vue.
 * @returns {void}
 */
export function hideFeedback(element) {
    if (!element) return
    element.hidden = true
    element.textContent = ''
}

/**
 * Crée un champ de sélection `.select_pers`.
 *
 * @param {string} placeholder Texte affiché avant sélection.
 * @param {string} [extraClass] Classe supplémentaire éventuelle.
 * @returns {HTMLElement}
 */
export function creerSelecteurAncre(placeholder, extraClass = '') {
    const anchor = document.createElement('div')
    anchor.className = 'select_pers' + (extraClass ? ` ${extraClass}` : '')
    anchor.innerHTML = `<p class="select-label">${escapeHtml(placeholder)}</p><p class="picker-icon">&gt;</p>`

    return anchor
}

/**
 * Crée le contrôleur du sélecteur flottant global d'une vue.
 *
 * Le sélecteur est monté dans `document.body` avec la classe
 * `.selecter.global-selecter` ; il est positionné en `fixed` sous (ou au-dessus
 * de) son champ d'ancrage et se ferme au clic extérieur, au défilement, au
 * redimensionnement ou à la sélection d'un élément.
 *
 * @param {object} [hooks] Options de personnalisation.
 * @param {(item: *, element: HTMLElement) => void} [hooks.itemDecorator] Décore chaque item rendu.
 * @param {(items: Array<*>) => HTMLElement|null} [hooks.extraContent] Contenu ajouté en fin de liste.
 * @returns {{selecterEl: HTMLElement, openSelecter: Function, closeSelecter: Function, setSelecterLabel: Function, attachSelecter: Function}}
 */
export function createGlobalSelecter({ itemDecorator, extraContent } = {}) {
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

    /**
     * Met à jour le libellé visible d'un champ de sélection.
     *
     * @param {HTMLElement} anchor Champ de sélection.
     * @param {string} texte Nouveau libellé.
     * @returns {void}
     */
    function setSelecterLabel(anchor, texte) {
        const label = anchor?.querySelector('.select-label')
        if (label) label.textContent = texte
    }

    /**
     * Ouvre le sélecteur flottant sous (ou au-dessus de) son champ.
     *
     * @param {HTMLElement} anchor Champ de sélection.
     * @param {object} options Éléments, formatage et action de sélection.
     * @returns {void}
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
            if (typeof itemDecorator === 'function') itemDecorator(item, element)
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

        if (typeof extraContent === 'function') {
            const extra = extraContent(items)
            if (extra) selecterEl.appendChild(extra)
        }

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
     * @param {HTMLElement} anchor Champ de sélection.
     * @param {Function|object} getOptions Fonction renvoyant les options du sélecteur.
     * @returns {void}
     */
    function attachSelecter(anchor, getOptions) {
        if (!anchor) return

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

    // Fermeture au clic extérieur, au défilement et au redimensionnement.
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

    return { selecterEl, openSelecter, closeSelecter, setSelecterLabel, attachSelecter }
}
