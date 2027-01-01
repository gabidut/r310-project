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
/* Styles communs des exports « Acteurs » (aucun surlignage de couleur)     */
/* ---------------------------------------------------------------------- */

const THIN = { l: true, r: true, t: true, b: true }

const STYLE_TITLE = { font: { bold: true, size: 14, name: 'Cambria' }, align: { horizontal: 'center', vertical: 'center' } }
const STYLE_BOLD = { font: { bold: true, size: 10, name: 'Arial' } }
const STYLE_BOLD_LEFT = { font: { bold: true, size: 10, name: 'Arial' }, align: { horizontal: 'left', vertical: 'center' } }
const STYLE_HEADER = {
    font: { bold: true, size: 10, name: 'Arial' },
    border: THIN,
    align: { horizontal: 'center', vertical: 'center', wrapText: true },
}
const STYLE_HEADER_BLOCK = {
    font: { bold: true, size: 10, name: 'Arial' },
    border: THIN,
    align: { horizontal: 'center', vertical: 'center', wrapText: true },
}
const STYLE_TEXT = {
    font: { size: 10, name: 'Arial' },
    border: THIN,
    align: { horizontal: 'left', vertical: 'center' },
}
const STYLE_TEXT_WRAP = {
    font: { size: 10, name: 'Arial' },
    border: THIN,
    align: { horizontal: 'left', vertical: 'center', wrapText: true },
}
const STYLE_CENTER = {
    font: { size: 10, name: 'Arial' },
    border: THIN,
    align: { horizontal: 'center', vertical: 'center' },
}
const STYLE_TOTAL_LABEL = {
    font: { bold: true, size: 10, name: 'Arial' },
    border: THIN,
    align: { horizontal: 'right', vertical: 'center' },
}
const STYLE_TOTAL = {
    font: { bold: true, size: 10, name: 'Arial' },
    border: THIN,
    align: { horizontal: 'center', vertical: 'center' },
}
const STYLE_EMPTY_BORDERED = {
    font: { size: 10, name: 'Arial' },
    border: THIN,
}

/** Construit une cellule stylée (valeur vide autorisée pour conserver la bordure). */
function styled(value, style) {
    return { v: value, s: style }
}

/** Arrondit une valeur au centième. */
function round2(value) {
    return Math.round((number(value) + Number.EPSILON) * 100) / 100
}

/** Formate une valeur numérique pour une cellule (vide si zéro/nulle). */
function hoursCell(value, style) {
    const rounded = round2(value)
    return styled(rounded === 0 ? '' : rounded, style)
}

/** Somme les valeurs d'une liste de lignes pour une clé de bloc (pn/cible/realise). */
function sommeBloc(ressources, bloc, colonne) {
    return round2(ressources.reduce((somme, ressource) => somme + number(ressource?.[bloc]?.[colonne]), 0))
}

/** Aplatit les niveaux d'une réponse `donnees` en liste de ressources triées. */
function extraireRessources(donnees) {
    const niveaux = Array.isArray(donnees?.niveaux) ? donnees.niveaux : []
    const ressources = []

    for (const niveau of niveaux) for (const ressource of (Array.isArray(niveau.ressources) ? niveau.ressources : [])) ressources.push({ ...ressource, niveauLibelle: text(niveau.libelle) })

    return ressources.sort((left, right) => {
        return number(left.niveau) - number(right.niveau) || number(left.semestre) - number(right.semestre) || compare(left.codePn, right.codePn) || compare(left.nom, right.nom)
    })
}

/** Normalise un texte pour la détection (majuscules, sans accents). */
function normaliserTexte(valeur) {
    return text(valeur).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().trim()
}

/**
 * Statut spécial d'une ressource dans les tableurs. Une SAÉ ou un portfolio
 * reste une ressource comme les autres (déclarée et affectée en CM/TD/TP) ;
 * on le reconnaît à son code PN ou à son intitulé pour l'extraire dans les
 * exports (colonne « Heures Encadrement SAE, PortFolio » de la fiche de
 * service, bloc dédié de la maquette).
 *
 * @param {object} ressource Ressource aplatie de `donnees`.
 * @returns {'SAE'|'PORTFOLIO'|null}
 */
function statutTableurRessource(ressource) {
    const code = normaliserTexte(ressource?.codePn)
    const nom = normaliserTexte(ressource?.nom)

    if (code === 'PORTFOLIO' || nom.includes('PORTFOLIO')) return 'PORTFOLIO'
    if (/^SAE/.test(code) || /^SAE(?:\s|[._-]|\d)/.test(nom) || nom.startsWith('SITUATION D')) return 'SAE'

    return null
}

/* ---------------------------------------------------------------------- */
/* Export « Fiches de service »                                            */
/* ---------------------------------------------------------------------- */

const FICHE_LAST_COL = 11 // A..L (0-based)
const FICHE_COL_WIDTHS = [3, 11, 30, 48, 8, 8, 8, 14, 14, 10, 10, 22]

/**
 * Regroupe les lignes validées par enseignant.
 *
 * @param {Array} ressources Ressources aplaties de `donnees`.
 * @returns {Array} Enseignants triés, avec leurs lignes par semestre.
 */
function collecterFiches(ressources) {
    const enseignants = new Map()

    for (const ressource of ressources) {
        for (const intervenant of (Array.isArray(ressource.intervenants) ? ressource.intervenants : [])) {
            const total = number(intervenant.total)
            if (total <= 0) continue

            const perId = text(intervenant.perId) || `${text(intervenant.nom)}|${text(intervenant.prenom)}`
            if (!enseignants.has(perId)) {
                enseignants.set(perId, {
                    perId,
                    nom: text(intervenant.nom),
                    prenom: text(intervenant.prenom),
                    lignes: [],
                })
            }

            const statut = statutTableurRessource(ressource)
            const heuresRessource = number(intervenant.CM) + number(intervenant.TD) + number(intervenant.TP)

            enseignants.get(perId).lignes.push({
                semestre: number(ressource.semestre) || null,
                codePn: text(ressource.codePn),
                nom: text(ressource.nom),
                statut,
                /* SAÉ / Portfolio : leurs heures sont extraites dans la colonne
                   « Heures Encadrement SAE, PortFolio » plutôt que dans CM/TD/TP. */
                CM: statut ? 0 : number(intervenant.CM),
                TD: statut ? 0 : number(intervenant.TD),
                TP: statut ? 0 : number(intervenant.TP),
                stage2A: number(intervenant.stage2A),
                stage3A: number(intervenant.stage3A),
                visite: number(intervenant.visite),
                livret: number(intervenant.livret),
                encadrement: number(intervenant.encadrement) + (statut ? heuresRessource : 0),
            })
        }
    }

    return Array.from(enseignants.values()).sort((left, right) => {
        return compare(left.nom, right.nom) || compare(left.prenom, right.prenom)
    })
}

/**
 * Construit la feuille « fiche de service » d'un enseignant, fidèle à la
 * maquette historique : titre, section PEDAGOGIE, tableau par semestre et
 * totaux, puis sections REFERENTIEL et IC. Aucun surlignage n'est appliqué et
 * les libellés sont orthographiés correctement.
 *
 * @param {{nom: string, prenom: string, lignes: Array}} enseignant Enseignant.
 * @returns {object} Feuille prête pour buildXlsx.
 */
function buildFicheEnseignant(enseignant) {
    const rows = []
    const merges = []

    /** Ajoute une ligne et renvoie son numéro Excel (1-based). */
    const pushRow = (cells, height = null) => {
        rows.push(height ? { cells, height } : cells)
        return rows.length
    }

    const title = `${enseignant.nom.toLocaleUpperCase('fr-FR')} ${enseignant.prenom}`.trim()
    const titleCells = new Array(FICHE_LAST_COL + 1).fill(null)
    titleCells[1] = styled(title, STYLE_TITLE)
    pushRow(titleCells, 22)
    merges.push('B1:L1')

    pushRow([])

    const pedagogieCells = new Array(FICHE_LAST_COL + 1).fill(null)
    pedagogieCells[1] = styled('PEDAGOGIE', STYLE_BOLD)
    pedagogieCells[9] = styled('Heures suivi Alternance', {
        font: { size: 10, name: 'Arial', italic: true },
        align: { horizontal: 'center', vertical: 'center' },
    })
    pushRow(pedagogieCells)
    merges.push('J3:K3')

    const headers = [
        null,
        'Semestre',
        'Module',
        'Intitulé',
        'CM',
        'TD',
        'TP',
        'Heures stage 2A',
        'Heures stages 3A',
        'Visite',
        'Livret',
        'Heures Encadrement SAE, PortFolio',
    ]
    pushRow(headers.map(header => (header === null ? null : styled(header, STYLE_HEADER))), 44)

    const firstDataRow = rows.length + 1
    let lastDataRow = firstDataRow - 1

    /* Regroupement par semestre (ordre croissant), un semestre par bloc. */
    const groupes = new Map()
    for (const ligne of enseignant.lignes) {
        const cle = ligne.semestre ?? 'autre'
        if (!groupes.has(cle)) groupes.set(cle, [])
        groupes.get(cle).push(ligne)
    }
    const cles = Array.from(groupes.keys()).sort((left, right) => {
        if (typeof left === 'number' && typeof right === 'number') return left - right
        if (typeof left === 'number') return -1
        if (typeof right === 'number') return 1
        return compare(left, right)
    })

    cles.forEach((cle, groupeIndex) => {
        const lignes = [...groupes.get(cle)].sort((left, right) => compare(left.codePn, right.codePn) || compare(left.nom, right.nom))
        const startRow = rows.length + 1 + (groupeIndex > 0 ? 1 : 0)

        if (groupeIndex > 0) pushRow([])

        lignes.forEach((ligne, index) => {
            const cells = new Array(FICHE_LAST_COL + 1).fill(null)
            cells[1] = styled(index === 0 ? (ligne.semestre ?? '') : '', STYLE_CENTER)
            cells[2] = styled(ligne.codePn, STYLE_CENTER)
            cells[3] = styled(ligne.nom, STYLE_TEXT)
            cells[4] = hoursCell(ligne.CM, STYLE_CENTER)
            cells[5] = hoursCell(ligne.TD, STYLE_CENTER)
            cells[6] = hoursCell(ligne.TP, STYLE_CENTER)
            cells[7] = hoursCell(ligne.stage2A, STYLE_CENTER)
            cells[8] = hoursCell(ligne.stage3A, STYLE_CENTER)
            cells[9] = hoursCell(ligne.visite, STYLE_CENTER)
            cells[10] = hoursCell(ligne.livret, STYLE_CENTER)
            cells[11] = hoursCell(ligne.encadrement, STYLE_CENTER)
            pushRow(cells)
        })

        const endRow = rows.length
        if (endRow > startRow) merges.push(`B${startRow}:B${endRow}`)
        lastDataRow = endRow
    })

    if (lastDataRow < firstDataRow) lastDataRow = firstDataRow - 1

    /* Ligne de totaux : formules SUM sur les colonnes E à L. */
    const totalCells = new Array(FICHE_LAST_COL + 1).fill(null)
    totalCells[3] = styled('Total', STYLE_TOTAL_LABEL)
    const colonnes = [
        ['E', 'CM'], ['F', 'TD'], ['G', 'TP'],
        ['H', 'stage2A'], ['I', 'stage3A'], ['J', 'visite'], ['K', 'livret'], ['L', 'encadrement'],
    ]
    for (const [lettre, champ] of colonnes) {
        const somme = round2(enseignant.lignes.reduce((total, ligne) => total + number(ligne[champ]), 0))
        const index = lettre.charCodeAt(0) - 65
        totalCells[index] = lastDataRow >= firstDataRow ? { v: somme, f: `SUM(${lettre}${firstDataRow}:${lettre}${lastDataRow})`, s: STYLE_TOTAL } : styled(somme, STYLE_TOTAL)
    }
    pushRow(totalCells)

    pushRow([])

    /* Sections complémentaires, orthographe corrigée (sans heures inventées). */
    const referentielCells = new Array(FICHE_LAST_COL + 1).fill(null)
    referentielCells[1] = styled('REFERENTIEL', STYLE_BOLD)
    pushRow(referentielCells)

    const role1 = new Array(FICHE_LAST_COL + 1).fill(null)
    role1[2] = styled('Responsable de département', STYLE_TEXT_WRAP)
    role1[3] = styled('Chef de département', STYLE_TEXT)
    role1[5] = styled('', STYLE_CENTER)
    pushRow(role1, 22)

    const role2 = new Array(FICHE_LAST_COL + 1).fill(null)
    role2[2] = styled('Responsable pédagogique de diplôme', STYLE_TEXT_WRAP)
    role2[5] = styled('', STYLE_CENTER)
    pushRow(role2)

    pushRow([])

    const icCells = new Array(FICHE_LAST_COL + 1).fill(null)
    icCells[1] = styled('IC', STYLE_BOLD)
    pushRow(icCells)

    return {
        name: `${enseignant.nom} ${enseignant.prenom}`.trim(),
        colWidths: FICHE_COL_WIDTHS,
        merges,
        freeze: false,
        pageMargins: { left: 0.7, right: 0.7, top: 0.75, bottom: 0.75, header: 0.3, footer: 0.3 },
        pageSetup: { paperSize: 9, orientation: 'landscape', fitToWidth: 1, fitToHeight: 0 },
        rows,
    }
}

/**
 * Construit les feuilles de l'export « Fiches de service » : une feuille par
 * enseignant dans un même classeur.
 *
 * @param {object} donnees Réponse de `acteurs/heureseffectuees/donnees`.
 * @returns {Array} Feuilles prêtes pour buildXlsx.
 */
export function buildFichesServiceSheets(donnees) {
    const ressources = extraireRessources(donnees)
    const enseignants = collecterFiches(ressources)

    if (enseignants.length === 0) {
        return [{
            name: 'Fiches de service',
            colWidths: [4, 40, 40, 40],
            freeze: false,
            rows: [
                [null, styled('Aucune heure validée à exporter pour cette année scolaire.', STYLE_BOLD_LEFT)],
            ],
        }]
    }

    return enseignants.map(buildFicheEnseignant)
}

/* ---------------------------------------------------------------------- */
/* Export « Maquette trois volets » (PN / adaptation locale / réalisé)      */
/* ---------------------------------------------------------------------- */

const MAQUETTE_COL_WIDTHS = [11, 58, 9, 8, 7, 8, 7, 7, 7, 8, 7, 7, 7, 8]
const MAQUETTE_LAST_COL = 13 // A..N (0-based)
const MAQUETTE_FIRST_DATA_ROW = 5

/**
 * Construit une feuille de maquette pour un niveau (1A, 2A ou 3A) avec les
 * trois volets : Référentiel National (PN), Adaptation locale et Réalisé.
 *
 * @param {number} annee Niveau d'année (1 à 3).
 * @param {Array} ressources Ressources du niveau, déjà triées.
 * @returns {object} Feuille prête pour buildXlsx.
 */
function buildFeuilleMaquette(annee, ressources) {
    const rows = []
    const merges = []

    const pushRow = (cells, height = null) => {
        rows.push(height ? { cells, height } : cells)
        return rows.length
    }

    /* Ligne 1 : titre. */
    const titleCells = new Array(MAQUETTE_LAST_COL + 1).fill(null)
    titleCells[0] = styled(`BUT Informatique – année ${annee}`, STYLE_TITLE)
    pushRow(titleCells, 20)
    merges.push('A1:N1')

    /* Ligne 2 : libellés des trois volets. */
    const blockCells = new Array(MAQUETTE_LAST_COL + 1).fill(null)
    blockCells[3] = styled('Référentiel National', STYLE_HEADER_BLOCK)
    blockCells[6] = styled('Adaptation locale', STYLE_HEADER_BLOCK)
    blockCells[10] = styled('Réalisé', STYLE_HEADER_BLOCK)
    pushRow(blockCells, 18)
    merges.push('D2:F2', 'G2:J2', 'K2:N2')

    /* Ligne 3 : totaux par colonne (formules sur les lignes de données). */
    const totalCells = new Array(MAQUETTE_LAST_COL + 1).fill(null)
    totalCells[2] = styled('Total', STYLE_TOTAL_LABEL)
    pushRow(totalCells, 18)
    const totalRowNumber = rows.length

    /* Ligne 4 : en-têtes des colonnes. */
    const headers = [
        'Code PN', 'Intitulé', 'Semestre',
        'CM/TD', 'TP', 'Total',
        'CM', 'TD', 'TP', 'Total',
        'CM', 'TD', 'TP', 'Total',
    ]
    pushRow(headers.map(header => styled(header, STYLE_HEADER)), 30)

    const dataRowNumbers = []

    const pushRessourceRow = ressource => {
        const semestre = number(ressource.semestre) || null
        const pn = ressource.pn ?? {}
        const local = ressource.cible ?? {}
        const realise = ressource.realise ?? {}
        const pnCmTd = round2(number(pn.CM) + number(pn.TD))
        const pnTp = round2(number(pn.TP))
        const pnTotal = round2(pnCmTd + pnTp)
        const localCM = round2(number(local.CM))
        const localTD = round2(number(local.TD))
        const localTP = round2(number(local.TP))
        const localTotal = round2(localCM + localTD + localTP)
        const realiseCM = round2(number(realise.CM))
        const realiseTD = round2(number(realise.TD))
        const realiseTP = round2(number(realise.TP))
        const realiseTotal = round2(realiseCM + realiseTD + realiseTP)

        const rowNumber = rows.length + 1
        const cells = new Array(MAQUETTE_LAST_COL + 1).fill(null)
        cells[0] = styled(text(ressource.codePn), STYLE_TEXT)
        cells[1] = styled(text(ressource.nom), STYLE_TEXT_WRAP)
        cells[2] = styled(semestre ?? '', STYLE_CENTER)
        cells[3] = styled(pnCmTd, STYLE_CENTER)
        cells[4] = styled(pnTp, STYLE_CENTER)
        cells[5] = { v: pnTotal, f: `D${rowNumber}+E${rowNumber}`, s: STYLE_CENTER }
        cells[6] = styled(localCM, STYLE_CENTER)
        cells[7] = styled(localTD, STYLE_CENTER)
        cells[8] = styled(localTP, STYLE_CENTER)
        cells[9] = { v: localTotal, f: `SUM(G${rowNumber}:I${rowNumber})`, s: STYLE_CENTER }
        cells[10] = styled(realiseCM, STYLE_CENTER)
        cells[11] = styled(realiseTD, STYLE_CENTER)
        cells[12] = styled(realiseTP, STYLE_CENTER)
        cells[13] = { v: realiseTotal, f: `SUM(K${rowNumber}:M${rowNumber})`, s: STYLE_CENTER }
        pushRow(cells)
        dataRowNumbers.push(rowNumber)
    }

    /* Ressources classiques : une ligne par ressource, un bloc par semestre. */
    const classiques = ressources.filter(ressource => statutTableurRessource(ressource) === null)
    const speciales = ressources.filter(ressource => statutTableurRessource(ressource) !== null)

    let precedentSemestre = null
    classiques.forEach((ressource, index) => {
        const semestre = number(ressource.semestre) || null
        if (index > 0 && semestre !== precedentSemestre) pushRow([])
        precedentSemestre = semestre
        pushRessourceRow(ressource)
    })

    /* SAÉ et Portfolio : extraits dans un bloc dédié en fin de niveau. Ils
       restent comptés dans les totaux de la ligne 3 comme les autres. */
    if (speciales.length > 0) {
        if (classiques.length > 0) pushRow([])
        const sectionCells = new Array(MAQUETTE_LAST_COL + 1).fill(null)
        sectionCells[0] = styled('SAÉ / Portfolio', STYLE_BOLD_LEFT)
        pushRow(sectionCells, 16)
        merges.push(`A${rows.length}:N${rows.length}`)
        speciales.forEach(pushRessourceRow)
    }

    /* Valeurs des totaux de la ligne 3. */
    const lastDataRow = dataRowNumbers.length > 0 ? dataRowNumbers[dataRowNumbers.length - 1] : null
    const firstDataRow = MAQUETTE_FIRST_DATA_ROW
    const totaux = [
        round2(ressources.reduce((somme, ressource) => somme + number(ressource.pn?.CM) + number(ressource.pn?.TD), 0)),
        round2(ressources.reduce((somme, ressource) => somme + number(ressource.pn?.TP), 0)),
        round2(ressources.reduce((somme, ressource) => somme + number(ressource.pn?.CM) + number(ressource.pn?.TD) + number(ressource.pn?.TP), 0)),
        sommeBloc(ressources, 'cible', 'CM'),
        sommeBloc(ressources, 'cible', 'TD'),
        sommeBloc(ressources, 'cible', 'TP'),
        sommeBloc(ressources, 'cible', 'total'),
        sommeBloc(ressources, 'realise', 'CM'),
        sommeBloc(ressources, 'realise', 'TD'),
        sommeBloc(ressources, 'realise', 'TP'),
        sommeBloc(ressources, 'realise', 'total'),
    ]
    const letters = ['D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N']
    const totalRow = rows[totalRowNumber - 1]
    const totalRowCells = Array.isArray(totalRow) ? totalRow : totalRow.cells
    letters.forEach((lettre, index) => {
        const indexCol = lettre.charCodeAt(0) - 65
        const somme = totaux[index]
        totalRowCells[indexCol] = lastDataRow !== null ? { v: somme, f: `SUM(${lettre}${firstDataRow}:${lettre}${lastDataRow})`, s: STYLE_TOTAL } : styled(somme, STYLE_TOTAL)
    })

    return {
        name: `${annee}A`,
        colWidths: MAQUETTE_COL_WIDTHS,
        merges,
        freeze: false,
        pageMargins: { left: 0.7, right: 0.7, top: 0.75, bottom: 0.75, header: 0.3, footer: 0.3 },
        pageSetup: { paperSize: 9, orientation: 'portrait', fitToWidth: 1, fitToHeight: 0 },
        rows,
    }
}

/**
 * Construit les feuilles de l'export « Maquette » : une feuille par année
 * (1A, 2A, 3A), chacune avec les trois volets PN / adaptation locale / réalisé.
 *
 * @param {object} donnees Réponse de `acteurs/heureseffectuees/donnees`.
 * @returns {Array} Feuilles prêtes pour buildXlsx.
 */
export function buildMaquetteSheets(donnees) {
    const ressources = extraireRessources(donnees)

    return [1, 2, 3].map(annee => {
        const duNiveau = ressources.filter(ressource => number(ressource.niveau) === annee)
        return buildFeuilleMaquette(annee, duNiveau)
    })
}

