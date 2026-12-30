/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The deleted page's column formatters: names for ids, and the title fallback.
 *
 * @spec openspec/changes/declarative-pages-own-gap-3/specs/openregister-app-manifest/spec.md#requirement-the-deleted-items-and-avg-pages-are-declared-pages
 */
import formatters, {
	deletedRegisterName,
	deletedSchemaName,
	deletedTitle,
	resetDeletedListRequest,
} from './deletedCellFormatters.js'
import manifest from './manifest.json'
import pinia from './pinia.js'
import { useRegisterStore } from './store/modules/register.js'
import { useSchemaStore } from './store/modules/schema.js'

const registerStore = useRegisterStore(pinia)
const schemaStore = useSchemaStore(pinia)

describe('deletedCellFormatters', () => {
	afterEach(() => {
		jest.restoreAllMocks()
	})

	beforeEach(() => {
		registerStore.registerList = []
		schemaStore.schemaList = []
		resetDeletedListRequest()
		jest.spyOn(registerStore, 'refreshRegisterList').mockImplementation(() => Promise.resolve())
		jest.spyOn(schemaStore, 'refreshSchemaList').mockImplementation(() => Promise.resolve())
	})

	it('names the register and the schema by their title', () => {
		registerStore.registerList = [{ id: 3, title: 'Zaken' }]
		schemaStore.schemaList = [{ id: '7', title: 'Zaak' }]

		expect(deletedRegisterName('3')).toBe('Zaken')
		expect(deletedSchemaName(7)).toBe('Zaak')
		expect(registerStore.refreshRegisterList).not.toHaveBeenCalled()
		expect(schemaStore.refreshSchemaList).not.toHaveBeenCalled()
	})

	it('shows the id until the lists are known, and asks for the lists once', () => {
		expect(deletedRegisterName(3)).toBe('Register 3')
		expect(deletedSchemaName(7)).toBe('Schema 7')
		expect(registerStore.refreshRegisterList).toHaveBeenCalledTimes(1)
		expect(schemaStore.refreshSchemaList).toHaveBeenCalledTimes(1)
	})

	it('says unknown for a missing id', () => {
		expect(deletedRegisterName(null)).toBe('Unknown register')
		expect(deletedSchemaName('')).toBe('Unknown schema')
		expect(registerStore.refreshRegisterList).not.toHaveBeenCalled()
		expect(schemaStore.refreshSchemaList).not.toHaveBeenCalled()
	})

	it('falls back from the name to the other title fields, then to the id', () => {
		expect(deletedTitle('Named', { title: 'Other' })).toBe('Named')
		expect(deletedTitle(null, { title: 'A title' })).toBe('A title')
		expect(deletedTitle('', { object: { name: 'Inner name' } })).toBe('Inner name')
		expect(deletedTitle(undefined, { id: 'abc-1' })).toBe('abc-1')
		expect(deletedTitle(undefined, { '@self': { id: 'self-1' } })).toBe('self-1')
	})

	it('lets the deleted page filter by the registers and schemas the bin holds', () => {
		const source = manifest.pages.find((entry) => entry.id === 'deleted').config.sourceConfig

		expect(source.searchFields).toEqual({
			register: { param: 'register', single: true },
			schema: { param: 'schema', single: true },
			deleted: { range: ['deletedSince', 'deletedUntil'] },
			deletedBy: { param: 'deletedBy', single: true },
		})
		expect(source.facets.map((facet) => [facet.field, facet.path])).toEqual([
			['register', 'facets.register'],
			['schema', 'facets.schema'],
			['deletedBy', 'facets.deletedBy'],
		])
	})

	it('offers the deletion date as a range in the page\'s own sidebar', () => {
		const sidebar = manifest.pages.find((entry) => entry.id === 'deleted').config.sidebar

		expect(sidebar.enabled).toBe(true)
		expect(sidebar.fields.deleted).toMatchObject({ facetable: true, inputControl: 'date-range' })
	})

	it('keeps the deletion statistics on the page, read from the statistics endpoint', () => {
		const widgets = manifest.pages.find((entry) => entry.id === 'deleted').widgets
			.filter((entry) => entry.id.startsWith('deleted-statistics-'))

		expect(widgets.every((widget) => widget.widgetKey === 'stats-block' && widget.slot === 'footer')).toBe(true)
		expect(widgets.map((widget) => [widget.props.entries[0].valueField, widget.props.entries[0].endpointSource.url])).toEqual([
			['totalDeleted', '/apps/openregister/api/v1/deleted/statistics'],
			['deletedToday', '/apps/openregister/api/v1/deleted/statistics'],
			['deletedThisWeek', '/apps/openregister/api/v1/deleted/statistics'],
			['oldestDays', '/apps/openregister/api/v1/deleted/statistics'],
		])
	})

	it('lists the top deleters on the page, read from the top-deleters endpoint', () => {
		const widget = manifest.pages.find((entry) => entry.id === 'deleted').widgets
			.find((entry) => entry.id === 'deleted-top-deleters')

		expect(widget).toMatchObject({ widgetKey: 'object-table', slot: 'footer' })
		expect(widget.props.endpointSource.url).toBe('/apps/openregister/api/v1/deleted/top-deleters')
		expect(widget.props.columns.map((column) => column.key)).toEqual(['user', 'count'])
	})

	it('is what the deleted page columns name', () => {
		const page = manifest.pages.find((entry) => entry.id === 'deleted')
		const byKey = Object.fromEntries(page.config.columns.map((column) => [column.key, column.formatter]))

		expect(byKey['@self.name']).toBe('deletedTitle')
		expect(byKey['@self.register']).toBe('deletedRegisterName')
		expect(byKey['@self.schema']).toBe('deletedSchemaName')
		expect(Object.keys(formatters).sort()).toEqual(['deletedRegisterName', 'deletedSchemaName', 'deletedTitle'])
	})
})
