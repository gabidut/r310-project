/*
 * Générateur de classeur XLSX minimaliste, sans dépendance externe.
 *
 * Il produit un vrai fichier Excel (.xlsx) contenant une ou plusieurs feuilles,
 * à partir d'une structure simple :
 *
 *   buildXlsx([
 *     {
 *       name: 'Annuel',
 *       columns: [{ header: 'Nom', width: 18 }, ...],
 *       rows: [['Dupont', 'Élodie', 12], ...],
 *     },
 *   ])
 *
 * Les entrées du ZIP sont stockées sans compression : c'est parfaitement
 * valide pour le format OOXML et ça évite d'embarquer une bibliothèque.
 */

const encoder = new TextEncoder()

const CRC_TABLE = (() => {
    const table = new Uint32Array(256)

    for (let i = 0; i < 256; i++) {
        let value = i
        for (let bit = 0; bit < 8; bit++) {
            value = value & 1 ? 0xedb88320 ^ (value >>> 1) : value >>> 1
        }
        table[i] = value >>> 0
    }

    return table
})()

/** Calcule le CRC-32 d'un tableau d'octets (requis par le format ZIP). */
function crc32(bytes) {
    let crc = 0xffffffff

    for (let i = 0; i < bytes.length; i++) {
        crc = CRC_TABLE[(crc ^ bytes[i]) & 0xff] ^ (crc >>> 8)
    }

    return (crc ^ 0xffffffff) >>> 0
}

/** Concatène plusieurs tableaux d'octets en un seul. */
function concat(chunks) {
    const size = chunks.reduce((total, chunk) => total + chunk.length, 0)
    const result = new Uint8Array(size)
    let offset = 0

    for (const chunk of chunks) {
        result.set(chunk, offset)
        offset += chunk.length
    }

    return result
}

/**
 * Assemble les fichiers fournis en une archive ZIP non compressée.
 *
 * Écrit les en-têtes locaux, le répertoire central et l'enregistrement de fin
 * conformément au format ZIP.
 *
 * @param {Array<{name: string, data: Uint8Array}>} files Fichiers à inclure.
 * @returns {Uint8Array} Archive ZIP.
 */
function zip(files) {
    const parts = []
    const central = []
    const now = new Date()
    const time = (now.getHours() << 11) | (now.getMinutes() << 5) | Math.floor(now.getSeconds() / 2)
    const date = ((now.getFullYear() - 1980) << 9) | ((now.getMonth() + 1) << 5) | now.getDate()
    let offset = 0

    for (const file of files) {
        const name = encoder.encode(file.name)
        const data = file.data
        const crc = crc32(data)

        const local = new Uint8Array(30 + name.length)
        const localView = new DataView(local.buffer)

        localView.setUint32(0, 0x04034b50, true)
        localView.setUint16(4, 20, true)
        localView.setUint16(6, 0x0800, true)
        localView.setUint16(8, 0, true)
        localView.setUint16(10, time, true)
        localView.setUint16(12, date, true)
        localView.setUint32(14, crc, true)
        localView.setUint32(18, data.length, true)
        localView.setUint32(22, data.length, true)
        localView.setUint16(26, name.length, true)
        localView.setUint16(28, 0, true)
        local.set(name, 30)

        parts.push(local, data)

        const entry = new Uint8Array(46 + name.length)
        const entryView = new DataView(entry.buffer)

        entryView.setUint32(0, 0x02014b50, true)
        entryView.setUint16(4, 20, true)
        entryView.setUint16(6, 20, true)
        entryView.setUint16(8, 0x0800, true)
        entryView.setUint16(10, 0, true)
        entryView.setUint16(12, time, true)
        entryView.setUint16(14, date, true)
        entryView.setUint32(16, crc, true)
        entryView.setUint32(20, data.length, true)
        entryView.setUint32(24, data.length, true)
        entryView.setUint16(28, name.length, true)
        entryView.setUint16(30, 0, true)
        entryView.setUint16(32, 0, true)
        entryView.setUint16(34, 0, true)
        entryView.setUint16(36, 0, true)
        entryView.setUint32(38, 0, true)
        entryView.setUint32(42, offset, true)
        entry.set(name, 46)

        central.push(entry)
        offset += local.length + data.length
    }

    const centralSize = central.reduce((total, entry) => total + entry.length, 0)

    const end = new Uint8Array(22)
    const endView = new DataView(end.buffer)

    endView.setUint32(0, 0x06054b50, true)
    endView.setUint16(4, 0, true)
    endView.setUint16(6, 0, true)
    endView.setUint16(8, files.length, true)
    endView.setUint16(10, files.length, true)
    endView.setUint32(12, centralSize, true)
    endView.setUint32(16, offset, true)
    endView.setUint16(20, 0, true)

    return concat([...parts, ...central, end])
}

/** Échappe les caractères réservés XML (et retire les caractères interdits). */
function escapeXml(value) {
    return String(value)
        .replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f]/g, '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&apos;')
}

/** Convertit un index de colonne (0-based) en lettre Excel (A, B, ..., AA). */
function columnName(index) {
    let name = ''
    let value = index + 1

    while (value > 0) {
        const remainder = (value - 1) % 26
        name = String.fromCharCode(65 + remainder) + name
        value = Math.floor((value - 1) / 26)
    }

    return name
}

/**
 * Produit un nom de feuille valide et unique (31 caractères maximum).
 *
 * @param {string} raw    Nom demandé.
 * @param {number} index  Index de la feuille.
 * @param {Set<string>} taken Noms déjà utilisés (minuscules).
 * @returns {string}
 */
function sheetName(raw, index, taken) {
    let name = String(raw ?? `Feuille ${index + 1}`)
        .replace(/[[\]:*?/\\]/g, ' ')
        .trim()
        .slice(0, 31) || `Feuille ${index + 1}`

    let candidate = name
    let suffix = 2
    while (taken.has(candidate.toLowerCase())) {
        const tail = ` (${suffix++})`
        candidate = name.slice(0, 31 - tail.length) + tail
    }
    taken.add(candidate.toLowerCase())

    return candidate
}

/** Sérialise une cellule (nombre ou texte) en XML. */
function cellXml(value, reference, style) {
    if (value === null || value === undefined || value === '') return ''

    if (typeof value === 'number' && Number.isFinite(value)) {
        return `<c r="${reference}"${style}><v>${value}</v></c>`
    }

    return `<c r="${reference}"${style} t="inlineStr"><is><t xml:space="preserve">${escapeXml(value)}</t></is></c>`
}

/** Génère le XML d'une feuille (en-tête figé, largeurs de colonnes, lignes). */
function sheetXml(sheet) {
    const headers = sheet.columns.map(column => column.header)
    const rows = [headers, ...sheet.rows]

    const cols = sheet.columns.map((column, index) =>
        `<col min="${index + 1}" max="${index + 1}" width="${column.width ?? 16}" customWidth="1"/>`
    ).join('')

    const body = rows.map((row, rowIndex) => {
        const cells = row.map((value, columnIndex) => {
            const reference = columnName(columnIndex) + (rowIndex + 1)
            return cellXml(value, reference, rowIndex === 0 ? ' s="1"' : '')
        }).join('')

        return `<row r="${rowIndex + 1}">${cells}</row>`
    }).join('')

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        + '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        + '<sheetViews><sheetView workbookViewId="0">'
        + '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
        + '</sheetView></sheetViews>'
        + `<cols>${cols}</cols>`
        + `<sheetData>${body}</sheetData>`
        + '</worksheet>'
}

/** Génère la feuille de styles (police normale et en-tête en gras). */
function buildStyles() {
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        + '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        + '<fonts count="2">'
        + '<font><sz val="11"/><name val="Calibri"/></font>'
        + '<font><b/><sz val="11"/><name val="Calibri"/></font>'
        + '</fonts>'
        + '<fills count="2">'
        + '<fill><patternFill patternType="none"/></fill>'
        + '<fill><patternFill patternType="gray125"/></fill>'
        + '</fills>'
        + '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        + '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        + '<cellXfs count="2">'
        + '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        + '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        + '</cellXfs>'
        + '</styleSheet>'
}

/** Génère le manifeste des types de contenu du classeur. */
function buildContentTypes(sheets) {
    const overrides = sheets.map((sheet, index) =>
        `<Override PartName="/xl/worksheets/sheet${index + 1}.xml" `
        + 'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
    ).join('')

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        + '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        + '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        + '<Default Extension="xml" ContentType="application/xml"/>'
        + '<Override PartName="/xl/workbook.xml" '
        + 'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        + '<Override PartName="/xl/styles.xml" '
        + 'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        + overrides
        + '</Types>'
}

/** Génère les relations racine du paquet OOXML. */
function buildRootRels() {
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        + '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        + '<Relationship Id="rId1" '
        + 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" '
        + 'Target="xl/workbook.xml"/>'
        + '</Relationships>'
}

/** Génère le classeur (liste des feuilles). */
function buildWorkbook(sheets) {
    const entries = sheets.map((sheet, index) =>
        `<sheet name="${escapeXml(sheet.name)}" sheetId="${index + 1}" r:id="rId${index + 1}"/>`
    ).join('')

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        + '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        + 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        + `<sheets>${entries}</sheets>`
        + '</workbook>'
}

/** Génère les relations entre le classeur, ses feuilles et les styles. */
function buildWorkbookRels(sheets) {
    const entries = sheets.map((sheet, index) =>
        `<Relationship Id="rId${index + 1}" `
        + 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" '
        + `Target="worksheets/sheet${index + 1}.xml"/>`
    ).join('')

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        + '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        + entries
        + `<Relationship Id="rId${sheets.length + 1}" `
        + 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" '
        + 'Target="styles.xml"/>'
        + '</Relationships>'
}

/**
 * Génère un classeur XLSX complet à partir d'une description de feuilles.
 *
 * @param {Array<{name: string, columns: Array<{header: string, width?: number}>, rows: Array<Array>}>} sheets Feuilles à écrire.
 * @returns {Uint8Array} Contenu binaire du fichier .xlsx.
 * @throws {Error} Si aucune feuille n'est fournie.
 */
export function buildXlsx(sheets) {
    if (!Array.isArray(sheets) || sheets.length === 0) {
        throw new Error('Aucune feuille à exporter.')
    }

    const taken = new Set()
    const named = sheets.map((sheet, index) => ({
        ...sheet,
        name: sheetName(sheet.name, index, taken),
    }))

    const files = [
        { name: '[Content_Types].xml', data: encoder.encode(buildContentTypes(named)) },
        { name: '_rels/.rels', data: encoder.encode(buildRootRels()) },
        { name: 'xl/workbook.xml', data: encoder.encode(buildWorkbook(named)) },
        { name: 'xl/_rels/workbook.xml.rels', data: encoder.encode(buildWorkbookRels(named)) },
        { name: 'xl/styles.xml', data: encoder.encode(buildStyles()) },
        ...named.map((sheet, index) => ({
            name: `xl/worksheets/sheet${index + 1}.xml`,
            data: encoder.encode(sheetXml(sheet)),
        })),
    ]

    return zip(files)
}
