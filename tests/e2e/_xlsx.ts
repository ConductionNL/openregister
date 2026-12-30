/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Just enough of the XLSX format for a browser test to hand the import dialog
 * a workbook and to read the workbook an export saves, without a spreadsheet
 * dependency in the e2e tree. An XLSX file is a zip of XML parts; the writer
 * stores the parts uncompressed, the reader inflates what PhpSpreadsheet
 * deflated. Cells are read as text.
 */

import * as zlib from 'zlib'

/**
 * Escape text for an XML text node or attribute.
 *
 * @param value The text.
 * @return The escaped text.
 */
function xml(value: string): string {
	return value
		.replace(/&/g, '&amp;')
		.replace(/</g, '&lt;')
		.replace(/>/g, '&gt;')
		.replace(/"/g, '&quot;')
}

/**
 * The spreadsheet column letters of a 0-based column index (0 -> A, 26 -> AA).
 *
 * @param index The column index.
 * @return The letters.
 */
function columnLetters(index: number): string {
	let letters = ''
	for (let n = index + 1; n > 0; n = Math.floor((n - 1) / 26)) {
		letters = String.fromCharCode(65 + ((n - 1) % 26)) + letters
	}
	return letters
}

/**
 * The 0-based column index of a cell reference such as "C7".
 *
 * @param ref The cell reference.
 * @return The column index.
 */
function columnIndex(ref: string): number {
	const letters = (ref.match(/^[A-Z]+/) ?? ['A'])[0]
	return (
		[...letters].reduce((sum, letter) => sum * 26 + letter.charCodeAt(0) - 64, 0)
		- 1
	)
}

/**
 * A zip archive of the given entries, stored without compression.
 *
 * @param entries File name to content.
 * @return The archive.
 */
function zip(entries: Array<[string, Buffer]>): Buffer {
	const locals: Buffer[] = []
	const centrals: Buffer[] = []
	let offset = 0
	for (const [name, data] of entries) {
		const nameBytes = Buffer.from(name, 'utf8')
		const crc = zlib.crc32(data)
		const local = Buffer.alloc(30)
		local.writeUInt32LE(0x04034b50, 0)
		local.writeUInt16LE(20, 4)
		local.writeUInt16LE(0x0800, 6)
		local.writeUInt32LE(crc, 14)
		local.writeUInt32LE(data.length, 18)
		local.writeUInt32LE(data.length, 22)
		local.writeUInt16LE(nameBytes.length, 26)
		const central = Buffer.alloc(46)
		central.writeUInt32LE(0x02014b50, 0)
		central.writeUInt16LE(20, 4)
		central.writeUInt16LE(20, 6)
		central.writeUInt16LE(0x0800, 8)
		central.writeUInt32LE(crc, 16)
		central.writeUInt32LE(data.length, 20)
		central.writeUInt32LE(data.length, 24)
		central.writeUInt16LE(nameBytes.length, 28)
		central.writeUInt32LE(offset, 42)
		locals.push(local, nameBytes, data)
		centrals.push(central, nameBytes)
		offset += local.length + nameBytes.length + data.length
	}
	const directory = Buffer.concat(centrals)
	const end = Buffer.alloc(22)
	end.writeUInt32LE(0x06054b50, 0)
	end.writeUInt16LE(entries.length, 8)
	end.writeUInt16LE(entries.length, 10)
	end.writeUInt32LE(directory.length, 12)
	end.writeUInt32LE(offset, 16)
	return Buffer.concat([...locals, directory, end])
}

/**
 * The entries of a zip archive, inflated.
 *
 * @param archive The archive.
 * @return File name to content.
 */
function unzip(archive: Buffer): Map<string, Buffer> {
	const entries = new Map<string, Buffer>()
	const endAt = archive.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]))
	if (endAt < 0) {
		throw new Error('not a zip archive')
	}
	const count = archive.readUInt16LE(endAt + 10)
	let at = archive.readUInt32LE(endAt + 16)
	for (let i = 0; i < count; i++) {
		const method = archive.readUInt16LE(at + 10)
		const compressedSize = archive.readUInt32LE(at + 20)
		const nameLength = archive.readUInt16LE(at + 28)
		const extraLength = archive.readUInt16LE(at + 30)
		const commentLength = archive.readUInt16LE(at + 32)
		const localAt = archive.readUInt32LE(at + 42)
		const name = archive.toString('utf8', at + 46, at + 46 + nameLength)
		const dataAt =
			localAt
			+ 30
			+ archive.readUInt16LE(localAt + 26)
			+ archive.readUInt16LE(localAt + 28)
		const raw = archive.subarray(dataAt, dataAt + compressedSize)
		entries.set(name, method === 8 ? zlib.inflateRawSync(raw) : Buffer.from(raw))
		at += 46 + nameLength + extraLength + commentLength
	}
	return entries
}

/**
 * Undo XML escaping.
 *
 * @param value The escaped text.
 * @return The text.
 */
function unxml(value: string): string {
	return value
		.replace(/&lt;/g, '<')
		.replace(/&gt;/g, '>')
		.replace(/&quot;/g, '"')
		.replace(/&apos;/g, "'")
		.replace(/&#(\d+);/g, (_, code) => String.fromCodePoint(Number(code)))
		.replace(/&amp;/g, '&')
}

/**
 * An XLSX workbook with one sheet per entry, every cell an inline string.
 *
 * @param sheets Sheet title to rows (the first row is the header row).
 * @return The workbook file.
 */
export function writeXlsx(sheets: Array<[string, string[][]]>): Buffer {
	const parts: Array<[string, Buffer]> = []
	const put = (name: string, text: string) =>
		parts.push([name, Buffer.from(text, 'utf8')])
	const head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'
	const sheetOverrides = sheets
		.map(
			(_, i) =>
				`<Override PartName="/xl/worksheets/sheet${i + 1}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>`,
		)
		.join('')
	put(
		'[Content_Types].xml',
		`${head}<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>${sheetOverrides}</Types>`,
	)
	put(
		'_rels/.rels',
		`${head}<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>`,
	)
	put(
		'xl/workbook.xml',
		`${head}<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>${sheets.map(([title], i) => `<sheet name="${xml(title)}" sheetId="${i + 1}" r:id="rId${i + 1}"/>`).join('')}</sheets></workbook>`,
	)
	put(
		'xl/_rels/workbook.xml.rels',
		`${head}<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">${sheets.map((_, i) => `<Relationship Id="rId${i + 1}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet${i + 1}.xml"/>`).join('')}</Relationships>`,
	)
	sheets.forEach(([, rows], i) => {
		const body = rows
			.map(
				(cells, r) =>
					`<row r="${r + 1}">${cells.map((cell, c) => (cell === '' ? '' : `<c r="${columnLetters(c)}${r + 1}" t="inlineStr"><is><t xml:space="preserve">${xml(cell)}</t></is></c>`)).join('')}</row>`,
			)
			.join('')
		put(
			`xl/worksheets/sheet${i + 1}.xml`,
			`${head}<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>${body}</sheetData></worksheet>`,
		)
	})
	return zip(parts)
}

/**
 * The sheets of an XLSX workbook, in workbook order, each as rows of cell text.
 *
 * @param file The workbook file.
 * @return Sheet title to rows.
 */
export function readXlsx(file: Buffer): Array<[string, string[][]]> {
	const parts = unzip(file)
	const text = (name: string) => parts.get(name)?.toString('utf8') ?? ''
	const shared = [
		...text('xl/sharedStrings.xml').matchAll(/<si>([\s\S]*?)<\/si>/g),
	].map((si) =>
		[...si[1].matchAll(/<t[^>]*>([\s\S]*?)<\/t>/g)]
			.map((t) => unxml(t[1]))
			.join(''),
	)
	const targets = new Map(
		[
			...text('xl/_rels/workbook.xml.rels').matchAll(/<Relationship\b[^>]*>/g),
		].map((rel) => [
			rel[0].match(/Id="([^"]+)"/)?.[1] ?? '',
			rel[0].match(/Target="([^"]+)"/)?.[1] ?? '',
		]),
	)
	return [...text('xl/workbook.xml').matchAll(/<sheet\b[^>]*>/g)].map((sheet) => {
		const title = unxml(sheet[0].match(/name="([^"]*)"/)?.[1] ?? '')
		const target = (
			targets.get(sheet[0].match(/r:id="([^"]+)"/)?.[1] ?? '') ?? ''
		).replace(/^\/?(xl\/)?/, '')
		const rows = [
			...text(`xl/${target}`).matchAll(
				/<row\b[^>]*>([\s\S]*?)<\/row>|<row\b[^>]*\/>/g,
			),
		].map((row) => {
			const cells: string[] = []
			for (const cell of (row[1] ?? '').matchAll(
				/<c\b([^>]*?)(?:\/>|>([\s\S]*?)<\/c>)/g,
			)) {
				const attributes = cell[1]
				const inner = cell[2] ?? ''
				const type = attributes.match(/t="([^"]+)"/)?.[1]
				const value = inner.match(/<v>([\s\S]*?)<\/v>/)?.[1]
				let content = ''
				if (type === 's' && value !== undefined) {
					content = shared[Number(value)] ?? ''
				} else if (type === 'inlineStr') {
					content = [...inner.matchAll(/<t[^>]*>([\s\S]*?)<\/t>/g)]
						.map((t) => unxml(t[1]))
						.join('')
				} else if (value !== undefined) {
					content = unxml(value)
				}
				cells[
					columnIndex(
						attributes.match(/r="([^"]+)"/)?.[1]
							?? columnLetters(cells.length),
					)
				] = content
			}
			return Array.from(cells, (c) => c ?? '')
		})
		return [title, rows] as [string, string[][]]
	})
}
