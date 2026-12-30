/*!
 * The catalogue vocabularies match what the server accepts, and the schemas
 * list gets a filterable classification column.
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata/tasks.md#4.2
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import {
	catalogueRows,
	catalogueVocabulary,
	classificationColumn,
	classificationLabel,
} from './schemaCatalogue.js'

jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	translate: (_app, text) => text,
}))

describe('schema catalogue vocabulary', () => {
	it('offers exactly the values SchemaCatalogue accepts', () => {
		const vocabulary = catalogueVocabulary()
		expect(vocabulary.classifications.map((o) => o.id)).toEqual([
			'open',
			'internal',
			'confidential',
			'strictly-confidential',
		])
		expect(vocabulary.updateFrequencies.map((o) => o.id)).toEqual([
			'realtime',
			'daily',
			'weekly',
			'monthly',
			'yearly',
			'irregular',
		])
	})

	it('gives the schemas list a classification column the header can filter on', () => {
		const column = classificationColumn()
		expect(column.key).toBe('classification')
		expect(column.enum).toEqual([
			'open',
			'internal',
			'confidential',
			'strictly-confidential',
		])
		expect(column.enumLabels.internal).toBe('Internal')
	})
})

describe('classificationLabel', () => {
	it('labels a stored value, and shows nothing without one', () => {
		expect(classificationLabel('strictly-confidential')).toBe(
			'Strictly confidential',
		)
		expect(classificationLabel(null)).toBe('')
		expect(classificationLabel('unknown')).toBe('unknown')
	})
})

describe('catalogueRows', () => {
	it('lists the catalogue card in the board order, empty where unset', () => {
		const rows = catalogueRows({
			classification: 'internal',
			catalogue: {
				maintainer: { organisation: 'Team Openbare ruimte' },
				contact: { name: 'Pieter Jansen' },
				sourceSystem: 'Meldingen-app',
				updateFrequency: 'realtime',
			},
		})
		expect(rows.map((row) => [row.key, row.value])).toEqual([
			['owner', 'Team Openbare ruimte'],
			['contact', 'Pieter Jansen'],
			['sourceSystem', 'Meldingen-app'],
			['updateFrequency', 'Real time'],
			['classification', 'Internal'],
		])
		expect(catalogueRows({}).every((row) => row.value === '')).toBe(true)
	})

	it('fills an empty source system from where the schema was imported', () => {
		const source = (schema) =>
			catalogueRows(schema).find((row) => row.key === 'sourceSystem').value
		const imported = (importSource, catalogue = {}) => ({
			catalogue,
			configuration: { importSource },
		})

		expect(
			source(
				imported({
					provider: 'don',
					upstream: {
						url: 'https://static.developer.overheid.nl/schemas/don/api',
					},
				}),
			),
		).toBe('static.developer.overheid.nl')
		expect(source(imported({ provider: 'don' }))).toBe('don')
		expect(
			source(imported({ provider: 'don' }, { sourceSystem: 'Meldingen-app' })),
		).toBe('Meldingen-app')
		expect(source({ catalogue: {} })).toBe('')
	})
})
