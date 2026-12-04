const body = document.body

const rolesListContainer = document.querySelector('#Roles-container div.array')

const userInput = document.querySelector('#Asign-container input')
const addUserBtn = document.querySelector('#Asign-container button')
const usersListContainer = document.querySelector('#Asign-container div.array')
const selecter = document.querySelector('#Asign-container div.selecter')

async function addUser(name) {
    const { prenom, nom } = name.split(' ', 1)
    const { ok, error } = await window.apiHelper.safe(() => 
        window.apiHelper.post("acteurs/rolesperms/add/user", { prenom, nom }))
    if (!ok) {
        if (!error) console.log("Problème d'insertion du nouvel utilisateur")
        else console.error(`Error : ${error.message}`)
    }
}

userInput.addEventListener('keydown', (e) => {
    e.preventDefault()
    if (e.key === 'Enter') addUser(userInput.textContent)
})

addUserBtn.addEventListener('click', (e) => {
    e.preventDefault()
    addUser(userInput.textContent)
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

const { data: roles_that_exist } = await window.apiHelper.safe(() => 
    window.apiHelper.get("acteurs/rolesperms/roles")) ?? []

roles_that_exist.forEach(role => {
    const r = document.createElement('div')
    r.classList.add('role', slugify(role.libelle))
    r.innerHTML = `<p>${role.libelle}</p>`
    rolesListContainer.appendChild(r)
})

sortRoles(rolesListContainer.children[0])

const { data: datas } = await window.apiHelper.safe(() =>
    window.apiHelper.get("acteurs/rolesperms/lines")) ?? []

function createArray() {
    datas.forEach(data => {
        const line = document.createElement('div')
        line.className = 'line'
        line.setAttribute('dataId', data.id)

        line.innerHTML = `
            <div>
                <i class="bi bi-trash"></i>
                <p class="name">${data.prenom} ${data.nom.toUpperCase()}</p>
            </div>
            
            <div class="roles-asigned">
                <i class="bi bi-plus-lg"></i>
            </div>
        `

        const trashBtn = line.querySelector('.bi-trash')
        trashBtn.addEventListener('click', async (e) => {
            if (window.confirm(`Êtes-vous sûr de vouloir supprimer l'utilisateur <strong>${data.prenom} ${data.nom.toUpperCase()}</strong> ?`)) {
                const { ok, error } = await window.apiHelper.safe(() => 
                    window.apiHelper.post("acteurs/rolesperms/remove/user", { id: line.getAttribute('dataId') }))
                if (!ok) {
                    if (!error) console.log("Problème de suppression de l'utilisateur")
                    else console.error(`Error : ${error.message}`)
                }
            }
        })

        const addRoleBtn = line.querySelector('.bi-plus-lg')
        addRoleBtn.setAttribute('toggle', false)
        addRoleBtn.addEventListener('click', async (e) => {
            if (!addRoleBtn.getAttribute('toggle')){
                const { data: rolesNotAsigned } = await window.apiHelper.safe(() =>
                    window.apiHelper.get("acteurs/rolesperms/get/notasigned", { id: line.getAttribute('dataId') })) ?? []

                rolesNotAsigned.forEach(role => {
                    const r = document.createElement('div')
                    r.classList.add('role', slugify(role.libelle))
                    r.innerHTML = `<p>${role.libelle}</p>`
                    r.style.cursor = "pointer"

                    r.addEventListener('click', async (e) => {
                        const { ok, error } = await window.apiHelper.safe(() => 
                            window.apiHelper.post("acteurs/rolesperms/add/role", { pers_id: line.getAttribute('dataId'), role_id: role.id }))
                        if (!ok) {
                            if (!error) console.log("Problème d'asignation du rôle")
                            else console.error(`Error : ${error.message}`)
                        }
                    })

                    selecter.appendChild(r)
                })

                addRoleBtn.style.transform = "rotate(45deg)"

                usersListContainer.appendChild(selecter)
                if (addRoleBtn.offsetLeft + selecter.offsetWidth > body.offsetLeft + body.offsetWidth) selecter.style.left = addRoleBtn.offsetLeft + addRoleBtn.offsetWidth - selecter.offsetWidth + "px"
                else selecter.style.left = addRoleBtn.offsetLeft + "px"
                if (addRoleBtn.offsetTop + addRoleBtn.offsetHeight + selecter.offsetHeight > body.offsetTop + body.offsetHeight) selecter.style.top = addRoleBtn.offsetTop - selecter.offsetHeight + "px"
                else selecter.style.top = addRoleBtn.offsetTop + addRoleBtn.offsetHeight + "px"
                if (selecter.offsetLeft < body.offsetLeft) selecter.style.left = body.offsetLeft + "px"
                if (selecter.offsetTop < body.offsetTop) selecter.style.top = body.offsetTop + "px"

                addRoleBtn.setAttribute('toggle', true)
            }
            else {
                addRoleBtn.style.transform = "none"

                usersListContainer.removeChild(selecter)
                addRoleBtn.setAttribute('toggle', false)
            }            
        })

        const rolesContainer = line.querySelector('.roles-asigned')
        
        data.roles.forEach(role => {
            const r = document.createElement('div')
            r.classList.add('role', slugify(role.libelle))
            r.innerHTML = `
                <p>${role.libelle}</p>
                <p class="remove-role">X</p>
            `

            const removeBtn = r.querySelector('.remove-role')
            removeBtn.addEventListener('click', async (e) => {
                if (removeBtn.style.opacity != 0) {
                    const { ok, error } = await window.apiHelper.safe(() => 
                        window.apiHelper.post("acteurs/rolesperms/remove/role", { pers_id: line.getAttribute('dataId'), role_id: role.id }))
                    if (!ok) {
                        if (!error) console.log("Problème de désasignation du rôle")
                        else console.error(`Error : ${error.message}`)
                    }
                }
            })

            rolesContainer.prepend(r)
        })

        sortRoles(rolesContainer)

        line.appendChild(rolesContainer)
        usersListContainer.appendChild(line)
    });
}