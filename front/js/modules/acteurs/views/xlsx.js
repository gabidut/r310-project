/*
 * Générateur de classeur XLSX minimaliste, sans dépendance externe.
 *
 * Deux modes de description d'une feuille sont acceptés :
 *
 * 1. Mode historique (tableau simple, en-tête figé en ligne 1) :
 *
 *    {
 *      name: 'Annuel',
 *      columns: [{ header: 'Nom', width: 18 }, ...],
 *      rows: [['Dupont', 'Élodie', 12], ...],
 *    }
 *
 * 2. Mode enrichi (mise en page libre) :
 *
 *    {
 *      name: '1A',
 *      colWidths: [10, 50, 8, ...],
 *      merges: ['A1:N1', 'D2:F2'],
 *      freeze: false,                       // ou { ySplit: 1, topLeftCell: 'A2' }
 *      showGridLines: true,
 *      pageSetup: { orientation: 'landscape', paperSize: 9, fitToWidth: 1, fitToHeight: 0 },
 *      rows: [
 *        { height: 18, cells: [null, { v: 'Titre', s: { font: { bold: true, size: 14 } } }] },
 *        [ { v: 'Code', s: headerStyle }, { v: 12, f: 'SUM(B2:B4)', s: cellStyle } ],
 *      ],
 *    }
 *
 * Un style de cellule est un objet :
 *
 *    {
 *      font: { bold, italic, size, name, color },
 *      fill: 'RRGGBB',                              // fond uni (surlignage)
 *      border: { l: true, r: true, t: true, b: true }, // traits fins
 *      align: { horizontal: 'left'|'center'|'right', vertical: 'top'|'center'|'bottom', wrapText: true },
 *      numFmt: '0.00',
 *    }
 *
 * Les styles sont dédupliqués automatiquement lors de la génération.
 * Une cellule est soit une valeur simple, soit un objet { v, s, f } où `f`
 * est une formule Excel (sans le « = ») et `v` la valeur mise en cache.
 *
 * Les entrées du ZIP sont stockées sans compression : c'est parfaitement
 * valide pour le format OOXML et ça évite d'embarquer une bibliothèque.
 */

const encoder = new TextEncoder()

const CRC_TABLE = (() => {
    const table = new Uint32Array(256)

    for (let i = 0; i < 256; i++) {
        let value = i
        for (let bit = 0; bit < 8; bit++) value = value & 1 ? 0xedb88320 ^ (value >>> 1) : value >>> 1
        table[i] = value >>> 0
    }

    return table
})()

/** Calcule le CRC-32 d'un tableau d'octets (requis par le format ZIP). */
function crc32(bytes) {
    let crc = 0xffffffff

    for (let i = 0; i < bytes.length; i++) crc = CRC_TABLE[(crc ^ bytes[i]) & 0xff] ^ (crc >>> 8)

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
    return String(value).replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f]/g, '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&apos;')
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
    let name = String(raw ?? `Feuille ${index + 1}`).replace(/[[\]:*?/\\]/g, ' ').trim().slice(0, 31) || `Feuille ${index + 1}`
    let candidate = name
    let suffix = 2

    while (taken.has(candidate.toLowerCase())) {
        const tail = ` (${suffix++})`
        candidate = name.slice(0, 31 - tail.length) + tail
    }
    taken.add(candidate.toLowerCase())

    return candidate
}

/* ---------------------------------------------------------------------- */
/* Registre de styles                                                      */
/* ---------------------------------------------------------------------- */

const HEADER_STYLE = { font: { bold: true } }

/**
 * Déduplique fonts, fills, borders et cellXfs pour construire styles.xml.
 */
class StyleRegistry {
    constructor() {
        this.fonts = [{ name: 'Calibri', size: 11, bold: false, italic: false, color: null }]
        this.fills = [null, 'gray125'] // index 0 = none, 1 = gray125 (convention Excel)
        this.borders = [null]          // index 0 = bordure vide
        this.numFmts = []
        this.xfs = [{ fontId: 0, fillId: 0, borderId: 0, numFmtId: 0, align: null }]
        this.fontIndex = new Map([['0|Calibri|11|false|false|', 0]])
        this.fillIndex = new Map()
        this.borderIndex = new Map([['', 0]])
        this.numFmtIndex = new Map()
        this.xfIndex = new Map([['0|0|0|0|', 0]])
    }

    /** Enregistre une police et renvoie son index. */
    internFont(font = {}) {
        const normalized = {
            name: font.name || 'Calibri',
            size: Number(font.size) || 11,
            bold: Boolean(font.bold),
            italic: Boolean(font.italic),
            color: font.color ? String(font.color).replace(/^#/, '').toUpperCase() : null,
        }
        const key = [normalized.bold, normalized.name, normalized.size, normalized.italic, normalized.color ?? ''].join('|')
        if (this.fontIndex.has(key)) return this.fontIndex.get(key)

        const index = this.fonts.length
        this.fonts.push(normalized)
        this.fontIndex.set(key, index)
        return index
    }

    /** Enregistre un fond uni (« RRGGBB ») et renvoie son index. */
    internFill(fill) {
        const color = String(fill).replace(/^#/, '').toUpperCase()
        if (this.fillIndex.has(color)) return this.fillIndex.get(color)

        const index = this.fills.length
        this.fills.push(color)
        this.fillIndex.set(color, index)
        return index
    }

    /** Enregistre une bordure et renvoie son index. */
    internBorder(border) {
        const sides = ['l', 'r', 't', 'b'].map(side => (border && border[side] ? '1' : '0')).join('')
        if (this.borderIndex.has(sides)) return this.borderIndex.get(sides)

        const index = this.borders.length
        this.borders.push({ l: sides[0] === '1', r: sides[1] === '1', t: sides[2] === '1', b: sides[3] === '1' })
        this.borderIndex.set(sides, index)
        return index
    }

    /** Enregistre un format numérique personnalisé et renvoie son id. */
    internNumFmt(format) {
        if (!format) return 0
        if (this.numFmtIndex.has(format)) return this.numFmtIndex.get(format)

        const id = 164 + this.numFmts.length
        this.numFmts.push({ id, format: String(format) })
        this.numFmtIndex.set(format, id)
        return id
    }

    /** Enregistre un style complet et renvoie l'index du cellXfs. */
    intern(style) {
        if (!style) return 0

        const fontId = style.font ? this.internFont(style.font) : 0
        const fillId = style.fill ? this.internFill(style.fill) : 0
        const borderId = style.border ? this.internBorder(style.border) : 0
        const numFmtId = style.numFmt ? this.internNumFmt(style.numFmt) : 0
        const align = style.align && Object.keys(style.align).length > 0 ? {
            horizontal: style.align.horizontal ?? null,
            vertical: style.align.vertical ?? null,
            wrapText: Boolean(style.align.wrapText),
        } : null
        const alignKey = align ? [align.horizontal ?? '', align.vertical ?? '', align.wrapText ? '1' : '0'].join('|') : ''
        const key = [fontId, fillId, borderId, numFmtId, alignKey].join('|')

        if (this.xfIndex.has(key)) return this.xfIndex.get(key)

        const index = this.xfs.length
        this.xfs.push({ fontId, fillId, borderId, numFmtId, align })
        this.xfIndex.set(key, index)
        return index
    }

    /** Génère le XML de styles.xml. */
    toXml() {
        const fonts = this.fonts.map(font => {
            const props = []
            if (font.bold) props.push('<b/>')
            if (font.italic) props.push('<i/>')
            props.push(`<sz val="${font.size}"/>`)
            if (font.color) props.push(`<color rgb="FF${font.color}"/>`)
            props.push(`<name val="${escapeXml(font.name)}"/>`)
            return `<font>${props.join('')}</font>`
        }).join('')

        const fills = this.fills.map(fill => {
            if (fill === null) return '<fill><patternFill patternType="none"/></fill>'
            if (fill === 'gray125') return '<fill><patternFill patternType="gray125"/></fill>'
            return `<fill><patternFill patternType="solid"><fgColor rgb="FF${escapeXml(fill)}"/><bgColor indexed="64"/></patternFill></fill>`
        }).join('')

        const borders = this.borders.map(border => {
            if (border === null) return '<border><left/><right/><top/><bottom/><diagonal/></border>'
            const left = border.l ? '<left style="thin"><color rgb="FF808080"/></left>' : '<left/>'
            const right = border.r ? '<right style="thin"><color rgb="FF808080"/></right>' : '<right/>'
            const top = border.t ? '<top style="thin"><color rgb="FF808080"/></top>' : '<top/>'
            const bottom = border.b ? '<bottom style="thin"><color rgb="FF808080"/></bottom>' : '<bottom/>'
            return `<border>${left}${right}${top}${bottom}<diagonal/></border>`
        }).join('')

        const numFmts = this.numFmts.length > 0 ? `<numFmts count="${this.numFmts.length}">${this.numFmts.map(fmt => `<numFmt numFmtId="${fmt.id}" formatCode="${escapeXml(fmt.format)}"/>`).join('')}</numFmts>` : ''

        const xfs = this.xfs.map(xf => {
            const attrs = [
                `numFmtId="${xf.numFmtId}"`,
                `fontId="${xf.fontId}"`,
                `fillId="${xf.fillId}"`,
                `borderId="${xf.borderId}"`,
                'xfId="0"',
            ]
            if (xf.numFmtId) attrs.push('applyNumberFormat="1"')
            if (xf.fontId) attrs.push('applyFont="1"')
            if (xf.fillId) attrs.push('applyFill="1"')
            if (xf.borderId) attrs.push('applyBorder="1"')
            if (xf.align) attrs.push('applyAlignment="1"')

            const alignment = xf.align ? `<alignment${xf.align.horizontal ? ` horizontal="${xf.align.horizontal}"` : ''}${xf.align.vertical ? ` vertical="${xf.align.vertical}"` : ''}${xf.align.wrapText ? ' wrapText="1"' : ''}/>` : ''

            return `<xf ${attrs.join(' ')}>${alignment}</xf>`
        }).join('')

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            + '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            + numFmts
            + `<fonts count="${this.fonts.length}">${fonts}</fonts>`
            + `<fills count="${this.fills.length}">${fills}</fills>`
            + `<borders count="${this.borders.length}">${borders}</borders>`
            + '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            + `<cellXfs count="${this.xfs.length}">${xfs}</cellXfs>`
            + '</styleSheet>'
    }
}

/* ---------------------------------------------------------------------- */
/* Génération des feuilles                                                 */
/* ---------------------------------------------------------------------- */

/** Indique si la feuille utilise le mode historique (columns + rows simples). */
function isLegacySheet(sheet) {
    return Array.isArray(sheet.columns) && sheet.header !== false
}

/**
 * Normalise les lignes d'une feuille : chaque ligne devient { cells, height }.
 * En mode historique, la ligne d'en-tête est ajoutée en première position.
 */
function normalizeRows(sheet) {
    if (isLegacySheet(sheet)) {
        const header = sheet.columns.map(column => (column.header === undefined || column.header === null ? '' : column.header))
        const rows = [header, ...(Array.isArray(sheet.rows) ? sheet.rows : [])]
        return rows.map((cells, index) => ({
            cells: cells.map(value => ({ v: value, s: index === 0 ? HEADER_STYLE : null })),
            height: null,
        }))
    }

    const rows = Array.isArray(sheet.rows) ? sheet.rows : []
    return rows.map(row => {
        if (row && !Array.isArray(row) && Array.isArray(row.cells)) return { cells: row.cells, height: row.height ?? null }
        return { cells: Array.isArray(row) ? row : [], height: null }
    })
}

/** Sérialise une cellule (valeur simple ou objet { v, s, f }) en XML. */
function cellXml(cell, reference, registry) {
    if (cell === null || cell === undefined) return ''

    let value
    let style = null
    let formula = null

    if (typeof cell === 'object' && !(cell instanceof Date)) {
        value = cell.v
        style = cell.s ?? null
        formula = cell.f ?? null
    } else value = cell

    const styleIndex = registry.intern(style)
    const styleAttr = styleIndex > 0 ? ` s="${styleIndex}"` : ''

    if (formula !== null && formula !== undefined && String(formula) !== '') {
        const numeric = typeof value === 'number' && Number.isFinite(value)
        const cached = numeric ? `<v>${value}</v>` : (value === null || value === undefined || value === '' ? '' : `<v>${escapeXml(value)}</v>`)
        const typeAttr = numeric || cached === '' ? '' : ' t="str"'
        return `<c r="${reference}"${styleAttr}${typeAttr}><f>${escapeXml(formula)}</f>${cached}</c>`
    }
    
    // Une cellule vide peut porter un style (bordure, fond) : on l'émet quand même.
    if (value === null || value === undefined || value === '') return styleIndex > 0 ? `<c r="${reference}"${styleAttr}/>` : ''
    if (typeof value === 'number' && Number.isFinite(value)) return `<c r="${reference}"${styleAttr}><v>${value}</v></c>`
    if (typeof value === 'boolean') return `<c r="${reference}"${styleAttr} t="b"><v>${value ? 1 : 0}</v></c>`

    return `<c r="${reference}"${styleAttr} t="inlineStr"><is><t xml:space="preserve">${escapeXml(value)}</t></is></c>`
}

/** Génère le XML d'une feuille (styles, fusions, hauteurs, largeurs, mise en page). */
function sheetXml(sheet, registry) {
    const rows = normalizeRows(sheet)

    // Largeurs de colonnes : colWidths (tableau de nombres) prioritaire sur columns.
    let widths = []
    if (Array.isArray(sheet.colWidths)) widths = sheet.colWidths.map(width => (width === null || width === undefined ? null : Number(width)))
    else if (Array.isArray(sheet.columns)) widths = sheet.columns.map(column => (column.width === null || column.width === undefined ? null : Number(column.width)))

    const cols = widths
        .map((width, index) => {
            if (width === null || !Number.isFinite(width)) return ''
            return `<col min="${index + 1}" max="${index + 1}" width="${width}" customWidth="1"/>`
        }).join('')

    const body = rows.map((row, rowIndex) => {
        const cells = row.cells.map((cell, columnIndex) => {
            const reference = columnName(columnIndex) + (rowIndex + 1)
            return cellXml(cell, reference, registry)
        }).join('')

        const heightAttr = row.height ? ` ht="${row.height}" customHeight="1"` : ''
        return `<row r="${rowIndex + 1}"${heightAttr}>${cells}</row>`
    }).join('')

    // Volets figés : par défaut en-tête figé en mode historique, désactivé en mode enrichi.
    const freeze = sheet.freeze === undefined ? (isLegacySheet(sheet) ? { ySplit: 1, topLeftCell: 'A2' } : false) : sheet.freeze

    let paneXml = ''
    if (freeze) {
        const ySplit = Number(freeze.ySplit) || 1
        const xSplit = Number(freeze.xSplit) || 0
        const topLeftCell = freeze.topLeftCell || `${columnName(xSplit)}${ySplit + 1}`
        const activePane = xSplit > 0 && ySplit > 0 ? 'bottomRight' : (xSplit > 0 ? 'topRight' : 'bottomLeft')
        const attrs = []
        if (xSplit > 0) attrs.push(`xSplit="${xSplit}"`)
        if (ySplit > 0) attrs.push(`ySplit="${ySplit}"`)
        attrs.push(`topLeftCell="${topLeftCell}"`, `activePane="${activePane}"`, 'state="frozen"')
        paneXml = `<pane ${attrs.join(' ')}/>`
    }

    const showGridLines = sheet.showGridLines === false ? ' showGridLines="0"' : ''
    const zoom = sheet.zoomScale ? ` zoomScale="${Number(sheet.zoomScale)}"` : ''
    const tabSelected = sheet.tabSelected ? ' tabSelected="1"' : ''

    const merges = Array.isArray(sheet.merges) && sheet.merges.length > 0 ? `<mergeCells count="${sheet.merges.length}">${sheet.merges.map(ref => `<mergeCell ref="${escapeXml(ref)}"/>`).join('')}</mergeCells>` : ''

    const margins = sheet.pageMargins ? `<pageMargins left="${sheet.pageMargins.left ?? 0.7}" right="${sheet.pageMargins.right ?? 0.7}" top="${sheet.pageMargins.top ?? 0.75}" bottom="${sheet.pageMargins.bottom ?? 0.75}" header="${sheet.pageMargins.header ?? 0.3}" footer="${sheet.pageMargins.footer ?? 0.3}"/>` : ''

    let pageSetup = ''
    if (sheet.pageSetup) {
        const attrs = []
        if (sheet.pageSetup.paperSize) attrs.push(`paperSize="${Number(sheet.pageSetup.paperSize)}"`)
        if (sheet.pageSetup.orientation) attrs.push(`orientation="${escapeXml(sheet.pageSetup.orientation)}"`)
        if (sheet.pageSetup.scale) attrs.push(`scale="${Number(sheet.pageSetup.scale)}"`)
        if (sheet.pageSetup.fitToWidth !== undefined) attrs.push(`fitToWidth="${Number(sheet.pageSetup.fitToWidth)}"`)
        if (sheet.pageSetup.fitToHeight !== undefined) attrs.push(`fitToHeight="${Number(sheet.pageSetup.fitToHeight)}"`)
        if (attrs.length > 0) pageSetup = `<pageSetup ${attrs.join(' ')}/>`
    }

    const sheetPr = sheet.pageSetup && sheet.pageSetup.fitToWidth !== undefined ? '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>' : ''

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        + '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        + sheetPr
        + `<sheetViews><sheetView${tabSelected}${zoom}${showGridLines} workbookViewId="0">${paneXml}</sheetView></sheetViews>`
        + '<sheetFormatPr defaultRowHeight="15"/>'
        + (cols ? `<cols>${cols}</cols>` : '')
        + `<sheetData>${body}</sheetData>`
        + merges
        + margins
        + pageSetup
        + '</worksheet>'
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
    const entries = sheets.map((sheet, index) => `<sheet name="${escapeXml(sheet.name)}" sheetId="${index + 1}" r:id="rId${index + 1}"/>`).join('')

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        + '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        + 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        + `<sheets>${entries}</sheets>`
        + '<calcPr calcId="191029" fullCalcOnLoad="1"/>'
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
 * @param {Array<object>} sheets Feuilles à écrire (mode historique ou enrichi).
 * @returns {Uint8Array} Contenu binaire du fichier .xlsx.
 * @throws {Error} Si aucune feuille n'est fournie.
 */
export function buildXlsx(sheets) {
    if (!Array.isArray(sheets) || sheets.length === 0) throw new Error('Aucune feuille à exporter.')

    const taken = new Set()
    const named = sheets.map((sheet, index) => ({
        ...sheet,
        name: sheetName(sheet.name, index, taken),
    }))

    // Le registre doit être alimenté dans le même ordre que la génération des feuilles.
    const registry = new StyleRegistry()
    const sheetFiles = named.map((sheet, index) => ({
        name: `xl/worksheets/sheet${index + 1}.xml`,
        data: encoder.encode(sheetXml(sheet, registry)),
    }))

    const files = [
        { name: '[Content_Types].xml', data: encoder.encode(buildContentTypes(named)) },
        { name: '_rels/.rels', data: encoder.encode(buildRootRels()) },
        { name: 'xl/workbook.xml', data: encoder.encode(buildWorkbook(named)) },
        { name: 'xl/_rels/workbook.xml.rels', data: encoder.encode(buildWorkbookRels(named)) },
        { name: 'xl/styles.xml', data: encoder.encode(registry.toXml()) },
        ...sheetFiles,
    ]

    return zip(files)
}
