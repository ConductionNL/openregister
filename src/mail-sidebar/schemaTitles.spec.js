/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */

import { offeredFirst, schemaTitle } from './schemaTitles.js'
import { itemName } from './sentenceName.js'

const caseSchema = {
	id: 7,
	title: 'Case',
	configuration: { titles: { nl: 'Zaak', de: 'Fall' } },
}

describe('schemaTitle', () => {
	it('prefers the title the owning app gave its create dialog', () => {
		expect(schemaTitle(caseSchema, { title: 'Zaak (dossiq)' }, 'nl')).toBe(
			'Zaak (dossiq)',
		)
	})

	it('reads configuration.titles in the reader language', () => {
		expect(schemaTitle(caseSchema, null, 'nl')).toBe('Zaak')
		expect(schemaTitle(caseSchema, { title: '  ' }, 'de')).toBe('Fall')
	})

	it('falls back from a regional tag to its base language', () => {
		expect(schemaTitle(caseSchema, null, 'nl_NL')).toBe('Zaak')
		expect(schemaTitle(caseSchema, null, 'de-DE')).toBe('Fall')
	})

	it('reads an exact regional entry before the base one', () => {
		const schema = {
			title: 'Case',
			configuration: { titles: { pt: 'Caso', 'pt-BR': 'Processo' } },
		}
		expect(schemaTitle(schema, null, 'pt_BR')).toBe('Processo')
	})

	it('keeps the stored title without a translation', () => {
		expect(schemaTitle(caseSchema, null, 'fr')).toBe('Case')
		expect(schemaTitle({ title: 'Lead' }, null, 'nl')).toBe('Lead')
		expect(
			schemaTitle(
				{ title: 'Lead', configuration: { titles: ['x'] } },
				null,
				'nl',
			),
		).toBe('Lead')
		expect(schemaTitle(null, null, 'nl')).toBe('')
	})
})

describe('offeredFirst', () => {
	it('puts the schemas with an offered dialog first and keeps the order otherwise', () => {
		const schemas = [{ id: 1 }, { id: 2 }, { id: 3 }, { id: 4 }]
		const offered = (schema) =>
			schema.id === 3 || schema.id === 4 ? { open() {} } : null
		expect(offeredFirst(schemas, offered).map((s) => s.id)).toEqual([3, 4, 1, 2])
		expect(schemas.map((s) => s.id)).toEqual([1, 2, 3, 4])
	})
})

describe('itemName', () => {
	it('names an item by the translated title in sentence case', () => {
		document.documentElement.lang = 'nl'
		try {
			expect(itemName(caseSchema)).toBe('zaak')
		} finally {
			document.documentElement.lang = ''
		}
	})

	it('still prefers mailObjectName', () => {
		expect(
			itemName({
				...caseSchema,
				configuration: {
					...caseSchema.configuration,
					mailObjectName: 'werkitem',
				},
			}),
		).toBe('werkitem')
	})
})
