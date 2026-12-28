/*
 * Mise en forme des données du bilan horaire pour l'export XLSX.
 *
 * Données attendues depuis `GET acteurs/bilanhoraire/exportall` :
 *
 *   [
 *     {
 *       id: 'PER_VAC_01',
 *       nom: 'Martin',
 *       prenom: 'Paul',
 *       lignes: [
 *         {
 *           ressource: 'R3.10',
 *           nature: 'CM',            // CM | TD | TP
 *           semestre: 1,             // numéro du back (1 à 6)
 *           hetd: 10,                // TOTAL HETD
 *           total: 10,               // heures brutes (somme des 10 mois)
 *           paiements: [0, 2, 0, 0, 0, 0, 0, 0, 0, 0] // sept. -> juin
 *         }
 *       ]
 *     }
 *   ]
 *
 * Un objet `{ vacataires: [...] }` est aussi accepté, ainsi que les clés
 * en majuscules (`NOM`, `PRENOM`, `LIGNES`) au cas où la requête SQL les
 * renverrait telles quelles.
 */

export const MONTHS = [
    'Septembre', 'Octobre', 'Novembre', 'Décembre', 'Janvier',
    'Février', 'Mars', 'Avril', 'Mai', 'Juin',
]

const MONTH_HEADERS = ['Sept.', 'Oct.', 'Nov.', 'Déc.', 'Janv.', 'Fév.', 'Mars', 'Avril', 'Mai', 'Juin']
const NATURES = ['CM', 'TD', 'TP']

/** Convertit une valeur en texte (chaîne vide si absente). */
function text(value) {
    if (value === null || value === undefined) return ''
    return String(value)
}

/** Convertit une valeur en nombre fini (0 par défaut). */
function number(value) {
    const result = Number(value)
    return Number.isFinite(result) ? result : 0
}

/** Normalise une nature de cours (CM, TD, TP) ; chaîne vide si inconnue. */
function nature(value) {
    const normalized = text(value).trim().toUpperCase()
    return NATURES.includes(normalized) ? normalized : ''
}

/** Le back renvoie le numéro de semestre : 1 à 6. */
function semestre(value) {
    const num = Number(String(value ?? '').trim())
    return Number.isInteger(num) && num >= 1 && num <= 6 ? num : text(value)
}

/** Normalise le détail mensuel en dix nombres (septembre à juin). */
function payments(value) {
    if (Array.isArray(value)) return MONTHS.map((_, index) => number(value[index]))
    if (value && typeof value === 'object') return MONTHS.map((_, index) => number(value[index]))

    return MONTHS.map(() => 0)
}

/** Normalise une ligne d'enseignement (clés en minuscules ou majuscules). */
function normalizeLine(line) {
    const rawNature = text(line.nature ?? line.NATURE).trim().toUpperCase()
    const estStage = Boolean(line.estStage ?? line.EST_STAGE)
    const ressource = text(line.ressource ?? line.RESSOURCE ?? line.matiere ?? line.MATIERE)
    const ressourceNom = text(line.ressourceNom ?? line.RESSOURCE_NOM)

    return {
        ressource: estStage ? (ressourceNom || rawNature) : ressource,
        nature: estStage ? rawNature : nature(rawNature),
        estStage,
        semestre: semestre(line.semestre ?? line.SEMESTRE),
        hetd: number(line.hetd ?? line.HETD ?? line.total_hetd ?? line.TOTAL_HETD),
        total: number(line.total ?? line.TOTAL),
        paiements: payments(line.paiements ?? line.PAIEMENTS),
    }
}

/** Normalise un vacataire et ses lignes. */
function normalizeVacataire(vacataire) {
    const lines = vacataire.lignes ?? vacataire.LIGNES ?? vacataire.enseignements ?? []

    return {
        id: text(vacataire.id ?? vacataire.ID ?? vacataire.perId ?? vacataire.PER_ID),
        nom: text(vacataire.nom ?? vacataire.NOM ?? vacataire.Nom),
        prenom: text(vacataire.prenom ?? vacataire.PRENOM ?? vacataire.Prenom),
        lignes: (Array.isArray(lines) ? lines : []).map(normalizeLine),
    }
}

/**
 * Normalise la réponse de l'API en tableau de vacataires.
 *
 * Accepte un tableau direct ou un objet `{ vacataires }` / `{ data }`.
 *
 * @param {Array|object} data Réponse brute de `exportall`.
 * @returns {Array} Vacataires normalisés.
 */
export function normalizeVacataires(data) {
    const list = Array.isArray(data) ? data : Array.isArray(data?.vacataires) ? data.vacataires : Array.isArray(data?.data) ? data.data : []

    return list.map(normalizeVacataire)
}

/** Compare deux valeurs en français, sans tenir compte de la casse. */
function compare(left, right) {
    return String(left).localeCompare(String(right), 'fr', { sensitivity: 'base' })
}

/** Trie les vacataires par nom puis par prénom. */
function sortVacataires(vacataires) {
    return [...vacataires].sort((left, right) => compare(left.nom, right.nom) || compare(left.prenom, right.prenom))
}

/** Trie les lignes par semestre, ressource puis nature. */
function sortLines(lines) {
    return [...lines].sort((left, right) => compare(left.semestre, right.semestre) || compare(left.ressource, right.ressource) || compare(left.nature, right.nature))
}

/** Agrège les heures d'un mois par ressource (CM / TD / TP, stages et total). */
function monthlyRows(lines, monthIndex) {
    const rows = new Map()

    for (const line of lines) {
        const key = line.ressource || '—'
        if (!rows.has(key)) rows.set(key, { ressource: key, CM: 0, TD: 0, TP: 0, TOTAL: 0 })

        const row = rows.get(key)
        const value = line.paiements[monthIndex] ?? 0

        row.TOTAL += value
        if (NATURES.includes(line.nature)) row[line.nature] += value
    }

    return Array.from(rows.values()).sort((left, right) => compare(left.ressource, right.ressource))
}

/**
 * Construit la feuille « Annuel » (une ligne par enseignement).
 *
 * @param {Array} vacataires Vacataires normalisés.
 * @returns {Array} Feuilles prêtes pour buildXlsx.
 */
export function buildAnnualSheets(vacataires) {
    const rows = []

    for (const vacataire of sortVacataires(vacataires)) {
        for (const line of sortLines(vacataire.lignes)) {
            rows.push([
                vacataire.nom,
                vacataire.prenom,
                line.semestre,
                line.ressource,
                line.nature,
                line.hetd,
                ...line.paiements,
                line.total,
            ])
        }
    }

    return [{
        name: 'Annuel',
        columns: [
            { header: 'Nom', width: 20 },
            { header: 'Prénom', width: 20 },
            { header: 'Semestre', width: 10 },
            { header: 'Matière / Ressource / SAE', width: 28 },
            { header: 'Nature du cours', width: 16 },
            { header: 'TOTAL HETD', width: 12 },
            ...MONTH_HEADERS.map(header => ({ header, width: 9 })),
            { header: 'TOTAL', width: 10 },
        ],
        rows,
    }]
}

/**
 * Construit une feuille par mois (septembre à juin).
 *
 * @param {Array} vacataires Vacataires normalisés.
 * @returns {Array} Feuilles mensuelles prêtes pour buildXlsx.
 */
export function buildMonthlySheets(vacataires) {
    const sorted = sortVacataires(vacataires)

    return MONTHS.map((month, monthIndex) => {
        const rows = []

        for (const vacataire of sorted) {
            for (const row of monthlyRows(vacataire.lignes, monthIndex)) {
                rows.push([
                    vacataire.nom,
                    vacataire.prenom,
                    row.ressource,
                    row.CM,
                    row.TD,
                    row.TP,
                    row.TOTAL,
                ])
            }
        }

        return {
            name: month,
            columns: [
                { header: 'Nom', width: 20 },
                { header: 'Prénom', width: 20 },
                { header: 'Ressource', width: 28 },
                { header: 'CM', width: 10 },
                { header: 'TD', width: 10 },
                { header: 'TP', width: 10 },
                { header: 'TOTAL', width: 10 },
            ],
            rows,
        }
    })
}

/**
 * Assemble toutes les feuilles du classeur d'export.
 *
 * @param {Array} vacataires Vacataires normalisés.
 * @returns {Array} Feuille annuelle suivie des feuilles mensuelles.
 */
export function buildWorkbookSheets(vacataires) {
    return [
        ...buildAnnualSheets(vacataires),
        ...buildMonthlySheets(vacataires),
    ]
}

/* ---------------------------------------------------------------------- */
/* Export « Heures effectuées par ressource » (maquette)                   */
/* ---------------------------------------------------------------------- */

const STATUT_LABELS = {
    couvert: 'Couvert',
    non_couvert: 'Non couvert',
    depassement: 'Dépassement',
}

/** Arrondit une valeur au centième. */
function round2(value) {
    return Math.round((number(value) + Number.EPSILON) * 100) / 100
}

/** Libellé d'un statut de couverture. */
function statutLabel(statut) {
    return STATUT_LABELS[String(statut ?? '')] ?? text(statut)
}

/** Aplatit les niveaux d'une réponse `donnees` en liste de ressources triées. */
function extraireRessources(donnees) {
    const niveaux = Array.isArray(donnees?.niveaux) ? donnees.niveaux : []
    const ressources = []

    for (const niveau of niveaux) {
        for (const ressource of (Array.isArray(niveau.ressources) ? niveau.ressources : [])) {
            ressources.push({ ...ressource, niveauLibelle: text(niveau.libelle) })
        }
    }

    return ressources.sort((left, right) => {
        return number(left.niveau) - number(right.niveau)
            || number(left.semestre) - number(right.semestre)
            || compare(left.codePn, right.codePn)
            || compare(left.nom, right.nom)
    })
}

/** Libellé court du semestre (« S1 », ...). */
function semestreCourt(ressource) {
    return ressource.semestre ? `S${ressource.semestre}` : ''
}

/**
 * Construit les feuilles de l'export « Heures effectuées par ressource » :
 * une feuille de synthèse, un récapitulatif des enseignants et une feuille par
 * enseignant intervenant.
 *
 * @param {object} donnees Réponse de `acteurs/heureseffectuees/donnees`.
 * @returns {Array} Feuilles prêtes pour buildXlsx.
 */
export function buildMaquetteSheets(donnees) {
    const ressources = extraireRessources(donnees)

    const syntheseRows = ressources.map(ressource => [
        ressource.niveauLibelle,
        semestreCourt(ressource),
        text(ressource.codePn),
        text(ressource.nom),
        number(ressource.cible?.CM),
        number(ressource.cible?.TD),
        number(ressource.cible?.TP),
        number(ressource.cible?.total),
        number(ressource.realise?.CM),
        number(ressource.realise?.TD),
        number(ressource.realise?.TP),
        number(ressource.realise?.total),
        number(ressource.attente?.total),
        number(ressource.ecart),
        statutLabel(ressource.statut),
    ])

    const sheets = [{
        name: 'Synthèse',
        columns: [
            { header: 'Niveau', width: 14 },
            { header: 'Semestre', width: 10 },
            { header: 'Code PN', width: 12 },
            { header: 'Ressource', width: 28 },
            { header: 'CM cible', width: 10 },
            { header: 'TD cible', width: 10 },
            { header: 'TP cible', width: 10 },
            { header: 'Total cible', width: 12 },
            { header: 'CM réalisé', width: 11 },
            { header: 'TD réalisé', width: 11 },
            { header: 'TP réalisé', width: 11 },
            { header: 'Total réalisé', width: 13 },
            { header: 'En attente', width: 11 },
            { header: 'Écart', width: 10 },
            { header: 'Statut', width: 14 },
        ],
        rows: syntheseRows,
    }]

    const enseignants = new Map()

    for (const ressource of ressources) {
        for (const intervenant of (Array.isArray(ressource.intervenants) ? ressource.intervenants : [])) {
            const perId = text(intervenant.perId) || `${text(intervenant.nom)}|${text(intervenant.prenom)}`
            if (!enseignants.has(perId)) {
                enseignants.set(perId, {
                    perId,
                    nom: text(intervenant.nom),
                    prenom: text(intervenant.prenom),
                    CM: 0,
                    TD: 0,
                    TP: 0,
                    total: 0,
                    enAttente: 0,
                    ressources: new Set(),
                    lignes: [],
                })
            }

            const enseignant = enseignants.get(perId)
            enseignant.CM += number(intervenant.CM)
            enseignant.TD += number(intervenant.TD)
            enseignant.TP += number(intervenant.TP)
            enseignant.total += number(intervenant.total)
            enseignant.enAttente += number(intervenant.enAttente)
            enseignant.ressources.add(text(ressource.nom))
            enseignant.lignes.push({
                niveau: text(ressource.niveauLibelle),
                semestre: semestreCourt(ressource),
                codePn: text(ressource.codePn),
                ressource: text(ressource.nom),
                CM: number(intervenant.CM),
                TD: number(intervenant.TD),
                TP: number(intervenant.TP),
                total: number(intervenant.total),
                enAttente: number(intervenant.enAttente),
            })
        }
    }

    const listeEnseignants = Array.from(enseignants.values()).sort((left, right) => {
        return compare(left.nom, right.nom) || compare(left.prenom, right.prenom)
    })

    sheets.push({
        name: 'Enseignants',
        columns: [
            { header: 'Nom', width: 20 },
            { header: 'Prénom', width: 20 },
            { header: 'Ressources', width: 12 },
            { header: 'CM', width: 10 },
            { header: 'TD', width: 10 },
            { header: 'TP', width: 10 },
            { header: 'Total validé', width: 13 },
            { header: 'En attente', width: 11 },
        ],
        rows: listeEnseignants.map(enseignant => [
            enseignant.nom,
            enseignant.prenom,
            enseignant.ressources.size,
            round2(enseignant.CM),
            round2(enseignant.TD),
            round2(enseignant.TP),
            round2(enseignant.total),
            round2(enseignant.enAttente),
        ]),
    })

    for (const enseignant of listeEnseignants) {
        const lignes = [...enseignant.lignes].sort((left, right) => {
            return compare(left.semestre, right.semestre) || compare(left.codePn, right.codePn) || compare(left.ressource, right.ressource)
        })

        const rows = lignes.map(ligne => [
            ligne.niveau,
            ligne.semestre,
            ligne.codePn,
            ligne.ressource,
            ligne.CM,
            ligne.TD,
            ligne.TP,
            ligne.total,
            ligne.enAttente,
        ])

        rows.push([
            '', '', '', 'Total',
            round2(lignes.reduce((somme, ligne) => somme + ligne.CM, 0)),
            round2(lignes.reduce((somme, ligne) => somme + ligne.TD, 0)),
            round2(lignes.reduce((somme, ligne) => somme + ligne.TP, 0)),
            round2(lignes.reduce((somme, ligne) => somme + ligne.total, 0)),
            round2(lignes.reduce((somme, ligne) => somme + ligne.enAttente, 0)),
        ])

        sheets.push({
            name: `${enseignant.nom} ${enseignant.prenom}`.trim(),
            columns: [
                { header: 'Niveau', width: 14 },
                { header: 'Semestre', width: 10 },
                { header: 'Code PN', width: 12 },
                { header: 'Ressource', width: 28 },
                { header: 'CM', width: 10 },
                { header: 'TD', width: 10 },
                { header: 'TP', width: 10 },
                { header: 'Total', width: 10 },
                { header: 'En attente', width: 11 },
            ],
            rows,
        })
    }

    return sheets
}
