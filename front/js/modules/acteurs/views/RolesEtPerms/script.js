import apiHelper from "../../../../api/index.js"

const body = document.body

const rolesListContainer = document.querySelector('#Roles-container div.array')

const userInput = document.querySelector('#Assign-container input')
const addUserBtn = document.querySelector('#Assign-container button')
const usersListContainer = document.querySelector('#Assign-container div.array')

async function addUser(name) {
    const { prenom, nom } = name.split(' ', 1)
    const { ok, error } = await apiHelper.safe(() => 
        apiHelper.post("acteurs/rolesperms/add/user", { prenom, nom }))
    if (!ok) {
        if (!error) console.log("Problème d'insertion du nouvel utilisateur")
        else console.error(`Error : ${error.message}`)
    }
}

userInput.addEventListener('keydown', (e) => {
    e.preventDefault()
    if (e.key === 'Enter') addUser(userInput.value)
})

addUserBtn.addEventListener('click', (e) => {
    e.preventDefault()
    addUser(userInput.value)
})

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

const slugify = (s) => s.normalize('NFD')
                        .replace(/[\u0300-\u036f]/g, '')
                        .toLowerCase()
                        .replace(/[^a-z0-9]+/g, '-')
                        .replace(/^-|-$/g, '')

const { data: roles_that_exist = [] } = await apiHelper.safe(() => 
    apiHelper.get("acteurs/rolesperms/roles"))

roles_that_exist.forEach(role => {
    const r = document.createElement('div')
    r.classList.add('role', slugify(role.libelle))
    r.innerHTML = `<p>${role.libelle}</p>`
    rolesListContainer.children[0].appendChild(r)
})

sortRoles(rolesListContainer.children[0])

function createAssignRole(role) {
    const r = document.createElement('div')
    r.classList.add('role', slugify(role.libelle))
    r.dataset.roleId = role.id
    r.innerHTML = `
        <p>${role.libelle}</p>
        <p class="remove-role">X</p>
    `
    return r
}

const { data: datas = [] } = await apiHelper.safe(() =>
    apiHelper.get("acteurs/rolesperms/lines"))

function createArray() {
    const selecter = document.querySelector('#Assign-container div.selecter')

    datas.forEach(data => {
        const line = document.createElement('div')
        line.className = 'line'
        line.setAttribute('dataId', data.id)

        line.innerHTML = `
            <div>
                <i class="bi bi-trash"></i>
                <p class="name">${data.prenom} ${data.nom.toUpperCase()}</p>
            </div>
            
            <div class="roles-assigned">
                <i class="bi bi-plus-lg"></i>
            </div>
        `

        const trashBtn = line.querySelector('.bi-trash')
        trashBtn.addEventListener('click', async (e) => {
            if (window.confirm(`Êtes-vous sûr de vouloir supprimer l'utilisateur ${data.prenom} ${data.nom.toUpperCase()} ?`)) {
                const { ok, error } = await apiHelper.safe(() => 
                    apiHelper.post("acteurs/rolesperms/remove/user", { id: line.getAttribute('dataId') }))
                if (!ok) {
                    if (!error) console.log("Problème de suppression de l'utilisateur")
                    else console.error(`Error : ${error.message}`)
                }
            }
        })

        const rolesContainer = line.querySelector('.roles-assigned')

        const addRoleBtn = line.querySelector('.bi-plus-lg')
        addRoleBtn.dataset.toggle = "false"

        addRoleBtn.addEventListener('click', async (e) => {
            if (addRoleBtn.dataset.toggle !== 'true'){
                const { data: rolesNotAssigned = [] } = await apiHelper.safe(() =>
                    apiHelper.get("acteurs/rolesperms/get/notassigned", { id: line.getAttribute('dataId') }))
                
                selecter.innerHTML = ''

                rolesNotAssigned.forEach(role => {
                    const r = document.createElement('div')
                    r.classList.add('role', slugify(role.libelle))
                    r.innerHTML = `<p>${role.libelle}</p>`
                    r.style.cursor = "pointer"

                    r.addEventListener('click', async (e) => {
                        const { ok, error } = await apiHelper.safe(() => 
                            apiHelper.post("acteurs/rolesperms/add/role", { pers_id: line.getAttribute('dataId'), role_id: role.id }))
                        if (!ok) {
                            if (!error) console.log("Problème d'assignation du rôle")
                            else console.error(`Error : ${error.message}`)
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
            }
            else {
                closeSelecter()
            }            
        })

        function closeSelecter() {
            addRoleBtn.style.transform = "rotate(0)"
            selecter.style.display = "none"
            addRoleBtn.dataset.toggle = "false"
        }

        document.addEventListener('click', (e) => {
            if (!selecter.contains(e.target)) closeSelecter()
        })

        rolesContainer.addEventListener('click', async (e) => {
            const removeBtn = e.target.closest('.remove-role')
            if (!removeBtn) return

            const r = removeBtn.closest('.role')

            const { ok, error } = await apiHelper.safe(() =>
                apiHelper.post("acteurs/rolesperms/remove/role", { pers_id: line.getAttribute('dataId'), role_id: r.dataset.roleId }))

            if (!ok) {
                console.error(error ? `Error : ${error.message}` : "Problème de désassignation du rôle")
                return
            }

            r.remove()
        })
        
        data.roles.forEach(role => rolesContainer.prepend(createAssignRole(role)))
        sortRoles(rolesContainer)

        line.appendChild(rolesContainer)
        usersListContainer.appendChild(line)
    })
}

createArray()