import apiHelper from "../../api/index.js"

/**
 * Contrôle d'accès côté vue pour le module Acteurs.
 *
 * Le back reste l'autorité : chaque route protégée refuse la requête avec un
 * 401 (session absente) ou un 403 (rôle absent). Ce garde évite simplement
 * d'afficher une page vide ou une erreur brute à un utilisateur non autorisé.
 *
 * À appeler en haut du script de vue, avant toute requête de données :
 *
 *     import { guardViewAccess } from "../../access.js"
 *     await guardViewAccess(['101'])
 */

/** Interrompt l'exécution du module appelant sans lever d'erreur. */
function halt() {
    return new Promise(() => {})
}

/** Élément racine dans lequel le message de refus est affiché. */
function container() {
    return document.getElementById('app') ?? document.body
}

/**
 * Affiche un message plein écran avec un lien de retour à l'accueil.
 *
 * @param {string} titre Titre du message (ex. « Accès refusé »).
 * @param {string} texte Explication affichée sous le titre.
 * @returns {void}
 */
function renderMessage(titre, texte) {
    container().innerHTML = `
        <div style="max-width: 640px; margin: 64px auto; padding: 0 20px; text-align: center;">
            <h1 style="font-size: 24px; font-weight: 700; color: var(--color-primary, #1E5250); margin: 0 0 12px;">
                ${titre}
            </h1>
            <p style="font-size: 15px; color: #6B7280; margin: 0 0 24px;">${texte}</p>
            <a href="/" data-link class="btn btn-primary btn-md">Retour à l'accueil</a>
        </div>
    `
}

/**
 * Redirige vers la page de connexion.
 *
 * Utilise le routeur applicatif lorsqu'il est disponible, sinon retombe sur
 * une navigation classique.
 *
 * @returns {Promise<void>}
 */
async function redirectToLogin() {
    if (typeof window.router?.navigateTo === 'function') {
        await window.router.navigateTo('/login')
        return
    }

    window.location.assign('/login')
}

/**
 * Vérifie que l'utilisateur connecté possède au moins un des rôles autorisés.
 * Redirige vers la connexion s'il n'y a pas de session, affiche un refus sinon.
 *
 * @param {string[]} roleIds Identifiants des rôles autorisés (ex. ['101']).
 * @returns {Promise<void>} Ne se résout jamais en cas de refus : la vue est gelée.
 */
export async function guardViewAccess(roleIds) {
    const autorises = (Array.isArray(roleIds) ? roleIds : []).map(String)

    let user = null
    try {
        user = await apiHelper.auth.me()
    } catch (error) {
        if (error?.status === 401) {
            await redirectToLogin()
        } else {
            console.error('[acteurs] Vérification des droits impossible :', error)
            renderMessage(
                'Accès indisponible',
                "Impossible de vérifier vos droits d'accès. Réessayez dans un instant."
            )
        }

        return halt()
    }

    if (!user) {
        await redirectToLogin()
        return halt()
    }

    const rolesUtilisateur = (Array.isArray(user.roles) ? user.roles : [])
        .map(role => String(role?.ROL_ID ?? role?.id ?? role ?? ''))

    if (!rolesUtilisateur.some(role => autorises.includes(role))) {
        renderMessage(
            'Accès refusé',
            "Vous n'avez pas les droits nécessaires pour consulter cette page."
        )

        return halt()
    }
}
