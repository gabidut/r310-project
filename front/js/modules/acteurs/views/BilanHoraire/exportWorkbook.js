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

function text(value) {
    if (value === null || value === undefined) return ''
    return String(value)
}

function number(value) {
    const result = Number(value)
    return Number.isFinite(result) ? result : 0
}

function nature(value) {
    const normalized = text(value).trim().toUpperCase()
    return NATURES.includes(normalized) ? normalized : ''
}

/** Le back renvoie le numéro de semestre : 1 à 6. */
function semestre(value) {
    const num = Number(String(value ?? '').trim())
    return Number.isInteger(num) && num >= 1 && num <= 6 ? num : text(value)
}

function payments(value) {
    if (Array.isArray(value)) {
        return MONTHS.map((_, index) => number(value[index]))
    }

    if (value && typeof value === 'object') {
        return MONTHS.map((_, index) => number(value[index]))
    }

    return MONTHS.map(() => 0)
}

function normalizeLine(line) {
    return {
        ressource: text(line.ressource ?? line.RESSOURCE ?? line.matiere ?? line.MATIERE),
        nature: nature(line.nature ?? line.NATURE),
        semestre: semestre(line.semestre ?? line.SEMESTRE),
        hetd: number(line.hetd ?? line.HETD ?? line.total_hetd ?? line.TOTAL_HETD),
        total: number(line.total ?? line.TOTAL),
        paiements: payments(line.paiements ?? line.PAIEMENTS),
    }
}

function normalizeVacataire(vacataire) {
    const lines = vacataire.lignes ?? vacataire.LIGNES ?? vacataire.enseignements ?? []

    return {
        id: text(vacataire.id ?? vacataire.ID ?? vacataire.perId ?? vacataire.PER_ID),
        nom: text(vacataire.nom ?? vacataire.NOM ?? vacataire.Nom),
        prenom: text(vacataire.prenom ?? vacataire.PRENOM ?? vacataire.Prenom),
        lignes: (Array.isArray(lines) ? lines : []).map(normalizeLine),
    }
}

export function normalizeVacataires(data) {
    const list = Array.isArray(data)
        ? data
        : Array.isArray(data?.vacataires)
            ? data.vacataires
            : Array.isArray(data?.data)
                ? data.data
                : []

    return list.map(normalizeVacataire)
}

function compare(left, right) {
    return String(left).localeCompare(String(right), 'fr', { sensitivity: 'base' })
}

function sortVacataires(vacataires) {
    return [...vacataires].sort((left, right) =>
        compare(left.nom, right.nom) || compare(left.prenom, right.prenom)
    )
}

function sortLines(lines) {
    return [...lines].sort((left, right) =>
        compare(left.semestre, right.semestre)
        || compare(left.ressource, right.ressource)
        || compare(left.nature, right.nature)
    )
}

function monthlyRows(lines, monthIndex) {
    const rows = new Map()

    for (const line of lines) {
        const key = line.ressource || '—'

        if (!rows.has(key)) {
            rows.set(key, { ressource: key, CM: 0, TD: 0, TP: 0 })
        }

        const row = rows.get(key)
        const value = line.paiements[monthIndex] ?? 0

        if (NATURES.includes(line.nature)) row[line.nature] += value
    }

    return Array.from(rows.values())
        .map(row => ({ ...row, TOTAL: row.CM + row.TD + row.TP }))
        .sort((left, right) => compare(left.ressource, right.ressource))
}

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

export function buildWorkbookSheets(vacataires) {
    return [
        ...buildAnnualSheets(vacataires),
        ...buildMonthlySheets(vacataires),
    ]
}
