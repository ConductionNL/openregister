// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

import { test } from 'node:test'
import assert from 'node:assert/strict'
import { generateTypes, typeName, documentUrl } from '../src/generate.ts'

const FIXTURE = {
	openapi: '3.1.0',
	info: { title: 'zaken', version: '1' },
	paths: {},
	components: { schemas: { zaak: { type: 'object', properties: { omschrijving: { type: 'string' } }, required: ['omschrijving'] }, 'zaak-type': { type: 'object' } } },
}

test('a register document becomes types with one alias per schema', async () => {
	const source = await generateTypes(FIXTURE)
	assert.match(source, /omschrijving: string;/)
	assert.match(source, /export type Zaak = components\['schemas'\]\["zaak"\]/)
	assert.match(source, /export type ZaakType = components\['schemas'\]\["zaak-type"\]/)
})

test('schema names become identifiers', () => {
	assert.equal(typeName('zaak-type'), 'ZaakType')
	assert.equal(typeName('1x'), 'Schema1x')
})

test('the document URL asks for one register on this contract', () => {
	assert.equal(documentUrl('https://x/', 'zaken'), 'https://x/index.php/apps/openregister/api/versions/1/oas?register=zaken')
})
