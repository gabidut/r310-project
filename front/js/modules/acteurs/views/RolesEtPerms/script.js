import apiHelper from "../../../../api/index.js"
import { guardViewAccess } from "../../access.js"

await guardViewAccess(['101'])

/**
 * Vue « Rôles et permissions ».
 *
 * Affiche les rôles existants, la liste des utilisateurs avec leurs rôles et
 * le formulaire de création. Permet d'assigner ou de retirer un rôle et de
 * supprimer un utilisateur. Accès réservé au rôle administrateur (101).
 */

const body = document.body

const rolesListContainer = document.querySelector('#Roles-container div.array')

const createUserForm = document.querySelector('#create-user')
const roleSelect = createUserForm.querySelector('select[name="role"]')
const createUserBtn = createUserForm.querySelector('button[type="submit"]')

const usersListContainer = document.querySelector('#Assign-container div.array')

/** Échappe les caractères HTML avant insertion dans le DOM. */
function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
}

/** Transforme un libellé en nom de classe CSS (minuscules, sans accents). */
const slugify = (s) => String(s ?? '').normalize('NFD')
                        .replace(/[\u0300-\u036f]/g, '')
                        .toLowerCase()
                        .replace(/[^a-z0-9]+/g, '-')
                        .replace(/^-|-$/g, '')

/**
 * Trie les blocs `.role` d'un conteneur par libellé (ordre alphabétique français).
 *
 * @param {Element} parent Conteneur des rôles.
 * @returns {void}
 */
function sortRoles(parent) {
    const roles = Array.from(parent.querySelectorAll('.role'))
    roles.sort((a, b) => {
        const libA = a.querySelector('p:not([class])').textContent
        const libB = b.querySelector('p:not([class])').textContent

        return libA.localeCompare(libB, 'fr', { sensitivity: 'base' })
    })

    const addRoleBtn = parent.querySelector('.bi-plus-lg')
    if (addRoleBtn) addRoleBtn.before(...roles)
    else parent.append(...roles)
}

const { data: rolesData = [] } = await apiHelper.safe(() =>
    apiHelper.get("acteurs/rolesperms/roles"))

const roles_that_exist = Array.isArray(rolesData) ? rolesData : []

roles_that_exist.forEach(role => {
    const r = document.createElement('div')
    r.classList.add('role', slugify(role.libelle))
    r.innerHTML = `<p>${escapeHtml(role.libelle)}</p>`
    rolesListContainer.children[0].appendChild(r)

    const option = document.createElement('option')
    option.value = role.id
    option.textContent = role.libelle
    roleSelect.appendChild(option)
})

sortRoles(rolesListContainer.children[0])

const defaultRoleId = roles_that_exist.find(role => String(role.id) === '601')
    ? '601'
    : roles_that_exist.find(role => /^étudiant$/i.test(String(role.libelle ?? '').trim()))?.id
        ?? roles_that_exist[0]?.id
        ?? ''

if (defaultRoleId !== '') roleSelect.value = defaultRoleId

/**
 * Construit le bloc d'un rôle assigné (libellé + bouton de retrait).
 *
 * @param {{id: string|number, libelle: string}} role Rôle à afficher.
 * @returns {HTMLDivElement}
 */
function createAssignRole(role) {
    const r = document.createElement('div')
    r.classList.add('role', slugify(role.libelle))
    r.dataset.roleId = role.id
    r.innerHTML = `
        <p>${escapeHtml(role.libelle)}</p>
        <p class="remove-role">X</p>
    `
    return r
}

const selecter = document.querySelector('#Assign-container div.selecter')

/**
 * Construit la ligne d'un utilisateur et câble ses actions.
 *
 * La ligne affiche le nom complet, ses rôles et un bouton d'ajout de rôle.
 * Elle gère la suppression de l'utilisateur, l'ouverture du sélecteur de rôles
 * disponibles, l'assignation et le retrait de rôle.
 *
 * @param {{id: string, nom: string, prenom: string, roles?: Array}} data Utilisateur.
 * @returns {HTMLDivElement}
 */
function createUserLine(data) {
    const line = document.createElement('div')
    line.className = 'line'
    line.dataset.id = data.id
    line.dataset.nom = String(data.nom ?? '').trim()
    line.dataset.prenom = String(data.prenom ?? '').trim()

    line.innerHTML = `
        <div>
            <i class="bi bi-trash"></i>
            <p class="name">${escapeHtml(data.prenom)} ${escapeHtml(String(data.nom ?? '').toUpperCase())}</p>
        </div>

        <div class="roles-assigned">
            <i class="bi bi-plus-lg"></i>
        </div>
    `

    const trashBtn = line.querySelector('.bi-trash')
    trashBtn.addEventListener('click', async () => {
        const nomComplet = `${data.prenom} ${String(data.nom ?? '').toUpperCase()}`

        if (!window.confirm(`Êtes-vous sûr de vouloir supprimer l'utilisateur ${nomComplet} ?`)) return

        trashBtn.style.pointerEvents = 'none'

        const { error, errorMessage } = await apiHelper.safe(() =>
            apiHelper.post("acteurs/rolesperms/remove/user", { id: data.id }))

        if (error) {
            trashBtn.style.pointerEvents = ''
            window.alert(errorMessage || "La suppression de l'utilisateur a échoué.")
            return
        }

        line.remove()
    })

    const rolesContainer = line.querySelector('.roles-assigned')
    const addRoleBtn = line.querySelector('.bi-plus-lg')
    addRoleBtn.dataset.toggle = "false"

    function closeSelecter() {
        addRoleBtn.style.transform = "rotate(0)"
        selecter.style.display = "none"
        addRoleBtn.dataset.toggle = "false"
    }

    addRoleBtn.addEventListener('click', async () => {
        if (addRoleBtn.dataset.toggle === 'true') {
            closeSelecter()
            return
        }

        const { data: rolesNotAssigned = [] } = await apiHelper.safe(() =>
            apiHelper.get("acteurs/rolesperms/get/notassigned", { id: data.id }))

        selecter.innerHTML = ''

        ;(Array.isArray(rolesNotAssigned) ? rolesNotAssigned : []).forEach(role => {
            const r = document.createElement('div')
            r.classList.add('role', slugify(role.libelle))
            r.innerHTML = `<p>${escapeHtml(role.libelle)}</p>`
            r.style.cursor = "pointer"

            r.addEventListener('click', async () => {
                const { error, errorMessage } = await apiHelper.safe(() =>
                    apiHelper.post("acteurs/rolesperms/add/role", { pers_id: data.id, role_id: role.id }))

                if (error) {
                    window.alert(errorMessage || "L'assignation du rôle a échoué.")
                    return
                }

                rolesContainer.appendChild(createAssignRole(role))
                selecter.removeChild(r)
                sortRoles(rolesContainer)
            })

            selecter.appendChild(r)
        })

        sortRoles(selecter)

        addRoleBtn.style.transform = "rotate(45deg)"
        selecter.style.display = "grid"

        if (addRoleBtn.offsetLeft + selecter.offsetWidth > body.offsetLeft + body.offsetWidth) selecter.style.left = addRoleBtn.offsetLeft + addRoleBtn.offsetWidth - selecter.offsetWidth + "px"
        else selecter.style.left = addRoleBtn.offsetLeft + "px"
        if (addRoleBtn.offsetTop + addRoleBtn.offsetHeight + selecter.offsetHeight > body.offsetTop + body.offsetHeight) selecter.style.top = addRoleBtn.offsetTop - selecter.offsetHeight + "px"
        else selecter.style.top = addRoleBtn.offsetTop + addRoleBtn.offsetHeight + "px"
        if (selecter.offsetLeft < body.offsetLeft) selecter.style.left = body.offsetLeft + "px"
        if (selecter.offsetTop < body.offsetTop) selecter.style.top = body.offsetTop + "px"

        addRoleBtn.dataset.toggle = "true"
    })

    document.addEventListener('click', (e) => {
        if (!selecter.contains(e.target)) closeSelecter()
    })

    rolesContainer.addEventListener('click', async (e) => {
        const removeBtn = e.target.closest('.remove-role')
        if (!removeBtn) return

        const r = removeBtn.closest('.role')

        const { error, errorMessage } = await apiHelper.safe(() =>
            apiHelper.post("acteurs/rolesperms/remove/role", { pers_id: data.id, role_id: r.dataset.roleId }))

        if (error) {
            window.alert(errorMessage || "La désassignation du rôle a échoué.")
            return
        }

        r.remove()
    })

    ;(Array.isArray(data.roles) ? data.roles : []).forEach(role => {
        rolesContainer.prepend(createAssignRole(role))
    })
    sortRoles(rolesContainer)

    return line
}

const { data: datasData = [] } = await apiHelper.safe(() =>
    apiHelper.get("acteurs/rolesperms/lines"))

/** Trie les lignes utilisateurs par nom puis par prénom. */
function sortUserLines(container) {
    const lignes = Array.from(container.querySelectorAll(':scope > .line[data-id]'))

    lignes.sort((a, b) => {
        const nom = String(a.dataset.nom).localeCompare(String(b.dataset.nom), 'fr', { sensitivity: 'base' })
        if (nom !== 0) return nom

        return String(a.dataset.prenom).localeCompare(String(b.dataset.prenom), 'fr', { sensitivity: 'base' })
    })

    lignes.forEach(ligne => container.appendChild(ligne))
}

;(Array.isArray(datasData) ? datasData : []).forEach(data => {
    usersListContainer.appendChild(createUserLine(data))
})

sortUserLines(usersListContainer)

/* Création d'un utilisateur : validation locale, appel API puis insertion
   triée de la ligne renvoyée (surlignage temporaire). */
createUserForm.addEventListener('submit', async (event) => {
    event.preventDefault()
    if (createUserBtn.disabled) return

    const form = new FormData(createUserForm)

    const payload = {
        prenom: String(form.get('prenom') ?? '').trim(),
        nom: String(form.get('nom') ?? '').trim(),
        ville: String(form.get('ville') ?? '').trim(),
        date: String(form.get('date') ?? '').trim(),
        mail: String(form.get('mail') ?? '').trim(),
        telephone: String(form.get('telephone') ?? '').trim(),
        password: String(form.get('password') ?? ''),
        role: String(form.get('role') ?? '').trim(),
    }

    if (!/^\d{10}$/.test(payload.telephone) && payload.telephone !== '') {
        window.alert("Le téléphone doit contenir 10 chiffres.")
        return
    }

    createUserBtn.disabled = true

    try {
        const { data: created, error, errorMessage } = await apiHelper.safe(() =>
            apiHelper.post("acteurs/rolesperms/add/user", payload))

        if (error) {
            window.alert(errorMessage || "La création de l'utilisateur a échoué.")
            return
        }

        if (!created || !created.id) {
            window.alert("Le serveur n'a pas renvoyé l'utilisateur créé.")
            return
        }

        const line = createUserLine(created)
        usersListContainer.appendChild(line)
        sortUserLines(usersListContainer)

        createUserForm.reset()
        if (defaultRoleId !== '') roleSelect.value = defaultRoleId

        line.classList.add('just-added')
        window.setTimeout(() => line.classList.remove('just-added'), 2000)
    } finally {
        createUserBtn.disabled = false
    }
})
