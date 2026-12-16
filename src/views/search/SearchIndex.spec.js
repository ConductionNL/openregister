/**
 * SearchIndex — object-list view dispatch unit tests (object-views-kanban-calendar #4.1).
 *
 * The repo's installed @vue/test-utils is the Vue 3 build while the app runs
 * on Vue 2.7, so (mirroring AvgIndex.spec.js / TranslationStatusChip.spec.js)
 * we exercise the component's options object — computed getters + methods —
 * directly against a synthetic `this` context rather than mounting.
 */

import { showError as mockShowError } from '@nextcloud/dialogs'
// Mock the store singletons the component imports so we can assert dispatches.
import { reactive } from 'vue'
import SearchIndex from './SearchIndex.vue'
import { searchWithinArea as mockSearchWithinArea } from '../../services/geo/geoSearch.js'
import {
	navigationStore as mockNavigationStore,
	objectStore as mockObjectStore,
	viewsStore as mockViewsStore,
} from '../../store/store.js'

jest.mock('@nextcloud/dialogs', () => ({
	showSuccess: jest.fn(),
	showError: jest.fn(),
}))
jest.mock('../../store/store.js', () => ({
	__esModule: true,
	navigationStore: { setModal: jest.fn(), setDialog: jest.fn(), modal: null },
	objectStore: {},
	registerStore: { registerList: [] },
	schemaStore: { schemaList: [] },
	viewsStore: {},
}))
// The inline cell editor has its own spec; here it only has to resolve.
jest.mock('../../components/tables/EditableCell.vue', () => ({
	__esModule: true,
	default: { name: 'EditableCell', render: () => null },
}))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	translate: (_app, text) => text,
}))
jest.mock(
	'@nextcloud/vue',
	() =>
		new Proxy(
			{ __esModule: true },
			{
				get: (target, prop) =>
					prop in target
						? target[prop]
						: { name: String(prop), render: () => null },
			},
		),
)
jest.mock('vue-material-design-icons/Pencil.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/ContentCopy.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/TrashCanOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))

jest.mock('vue-material-design-icons/CheckCircle.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/DatabaseExport.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/Merge.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))

jest.mock('../object/MapView.vue', () => ({
	__esModule: true,
	default: { name: 'MapView', render: () => null },
}))
jest.mock('../../services/geo/geoSearch.js', () => ({
	__esModule: true,
	searchWithinArea: jest.fn(),
}))

const computedCall = (key, ctx) => SearchIndex.computed[key].call(ctx)
const methodCall = (key, ctx, ...args) => SearchIndex.methods[key].call(ctx, ...args)

describe('SearchIndex — presentation dispatch (REQ-VIEW-PRES-05)', () => {
	beforeEach(() => {
		Object.assign(mockObjectStore, {
			searchCollection: [],
			searchParams: {
				register: null,
				schema: null,
				sortKey: null,
				sortOrder: null,
			},
			searchRegister: 'reg-1',
			searchSchema: 'schema-1',
			searchLoading: false,
			searchPagination: { total: 0, page: 1, pages: 1, limit: 20 },
			searchVisibleColumns: [],
			selectedObjects: [],
			errors: {},
			createObjectTypeSlug: (...parts) => parts.join('-'),
			saveObject: jest.fn(),
			setObjectItem: jest.fn(),
			setSelectedObjects: jest.fn(),
			refetchSearchCollection: jest.fn(),
			updateSearchParams: jest.fn(),
		})
		Object.assign(mockViewsStore, {
			activeView: null,
			fetchKanbanBoard: jest.fn(),
			fetchCalendarObjects: jest.fn(),
		})
	})

	it('presentationType is "table" when there is no active view', () => {
		expect(computedCall('presentationType', { activeView: null })).toBe('table')
	})

	it('presentationType is "table" for a legacy view with no presentation block (REQ-VIEW-PRES-01)', () => {
		const ctx = { activeView: { id: 'v1', name: 'Legacy view' } }
		expect(computedCall('presentationType', ctx)).toBe('table')
	})

	it('presentationType reflects a tree view, and treeConfig its labelField and fields', () => {
		const ctx = {
			activeView: {
				presentation: {
					viewType: 'tree',
					tree: { labelField: 'name', fields: ['code'] },
				},
			},
		}
		expect(computedCall('presentationType', ctx)).toBe('tree')
		expect(computedCall('treeConfig', ctx)).toEqual({
			labelField: 'name',
			fields: ['code'],
		})
		expect(computedCall('treeConfig', { activeView: null })).toEqual({})
	})

	it('presentationType reflects a kanban view', () => {
		const ctx = {
			activeView: {
				id: 'v1',
				presentation: {
					viewType: 'kanban',
					kanban: { groupByField: 'status' },
				},
			},
		}
		expect(computedCall('presentationType', ctx)).toBe('kanban')
	})

	it('presentationType reflects a calendar view', () => {
		const ctx = {
			activeView: {
				id: 'v1',
				presentation: {
					viewType: 'calendar',
					calendar: { dateField: 'dueDate' },
				},
			},
		}
		expect(computedCall('presentationType', ctx)).toBe('calendar')
	})

	it('activeViewId falls back to uuid when id is absent', () => {
		expect(computedCall('activeViewId', { activeView: { uuid: 'u-1' } })).toBe(
			'u-1',
		)
		expect(computedCall('activeViewId', { activeView: null })).toBe(null)
	})

	it("normalizedKanbanColumns normalizes each column's cards (top-level id from @self.id)", () => {
		const ctx = {
			kanbanBoard: {
				columns: [
					{
						value: 'todo',
						cards: [{ '@self': { id: 'obj-1' }, title: 'Card 1' }],
						total: 1,
						limit: 20,
						offset: 0,
					},
					{
						value: 'done',
						cards: [{ id: 'obj-2', title: 'Card 2' }],
						total: 1,
						limit: 20,
						offset: 0,
					},
				],
			},
		}
		const columns = computedCall('normalizedKanbanColumns', ctx)
		expect(columns[0].cards[0].id).toBe('obj-1')
		expect(columns[1].cards[0].id).toBe('obj-2')
		// Non-card column fields (value/total/limit/offset) pass through untouched.
		expect(columns[0].value).toBe('todo')
		expect(columns[0].total).toBe(1)
	})

	it('normalizedKanbanColumns is empty when there is no board yet', () => {
		expect(
			computedCall('normalizedKanbanColumns', { kanbanBoard: null }),
		).toEqual([])
	})

	it('normalizedCalendarObjects normalizes objects the same way as the table', () => {
		const ctx = {
			calendarObjects: [{ '@self': { id: 'obj-3' }, dueDate: '2026-07-24' }],
		}
		expect(computedCall('normalizedCalendarObjects', ctx)[0].id).toBe('obj-3')
	})

	describe('handleKanbanMove (REQ-VIEW-KANBAN-03)', () => {
		it('on a legal move, saves the full object (PUT-semantic) and resolves the optimistic move', async () => {
			const card = {
				id: 'obj-1',
				'@self': { id: 'obj-1' },
				status: 'todo',
				title: 'Card 1',
			}
			mockObjectStore.saveObject.mockResolvedValue({
				...card,
				status: 'doing',
			})
			const resolveMove = jest.fn()
			const ctx = {
				computedObjectType: 'reg-1-schema-1',
				$refs: { kanban: { resolveMove, rejectMove: jest.fn() } },
			}

			await methodCall('handleKanbanMove', ctx, {
				object: card,
				groupByField: 'status',
				fromValue: 'todo',
				toValue: 'doing',
			})

			// Every existing field is carried forward — only groupByField changes.
			expect(mockObjectStore.saveObject).toHaveBeenCalledWith(
				'reg-1-schema-1',
				{ ...card, status: 'doing' },
			)
			expect(resolveMove).toHaveBeenCalledWith('obj-1')
			expect(ctx.$refs.kanban.rejectMove).not.toHaveBeenCalled()
		})

		it("on an illegal lifecycle transition, rejects with the server's reason so the card snaps back", async () => {
			const card = { id: 'obj-2', status: 'done', title: 'Card 2' }
			mockObjectStore.saveObject.mockResolvedValue(null)
			mockObjectStore.errors = {
				'reg-1-schema-1': { message: 'Illegal transition: done -> todo' },
			}
			const rejectMove = jest.fn()
			const ctx = {
				computedObjectType: 'reg-1-schema-1',
				$refs: { kanban: { resolveMove: jest.fn(), rejectMove } },
			}

			await methodCall('handleKanbanMove', ctx, {
				object: card,
				groupByField: 'status',
				fromValue: 'done',
				toValue: 'todo',
			})

			expect(rejectMove).toHaveBeenCalledWith(
				'obj-2',
				'Illegal transition: done -> todo',
			)
			expect(ctx.$refs.kanban.resolveMove).not.toHaveBeenCalled()
		})

		it('falls back to a generic reason when the server error carries no message', async () => {
			mockObjectStore.saveObject.mockResolvedValue(null)
			mockObjectStore.errors = {}
			const rejectMove = jest.fn()
			const ctx = {
				computedObjectType: 'reg-1-schema-1',
				$refs: { kanban: { resolveMove: jest.fn(), rejectMove } },
			}

			await methodCall('handleKanbanMove', ctx, {
				object: { id: 'obj-3' },
				groupByField: 'status',
				toValue: 'todo',
			})

			expect(rejectMove).toHaveBeenCalledWith('obj-3', expect.any(String))
		})
	})

	describe('handleKanbanMoveRejected (REQ-VIEW-KANBAN-03)', () => {
		it("shows the server's reason to the user", () => {
			mockShowError.mockClear()
			methodCall(
				'handleKanbanMoveRejected',
				{},
				{
					reason: 'No transition allows moving "status" from "done" to "todo".',
				},
			)
			expect(mockShowError).toHaveBeenCalledWith(
				'No transition allows moving "status" from "done" to "todo".',
			)
		})

		it('shows a generic reason when the server gave none', () => {
			mockShowError.mockClear()
			methodCall('handleKanbanMoveRejected', {}, {})
			expect(mockShowError).toHaveBeenCalledWith(
				'The move was rejected by the server.',
			)
		})
	})

	describe('handleKanbanLoadMore (REQ-VIEW-KANBAN-02)', () => {
		it('refetches the board at a larger limit and swaps in only the requesting column', async () => {
			mockViewsStore.fetchKanbanBoard.mockResolvedValue({
				columns: [
					{
						value: 'todo',
						cards: [{ id: '1' }, { id: '2' }],
						total: 5,
						limit: 40,
						offset: 0,
					},
					{
						value: 'done',
						cards: [{ id: '9' }],
						total: 1,
						limit: 40,
						offset: 0,
					},
				],
			})
			const ctx = {
				activeViewId: 'v1',
				loadingColumns: [],
				kanbanBoard: {
					columns: [
						{
							value: 'todo',
							cards: [{ id: '1' }],
							total: 5,
							limit: 20,
							offset: 0,
						},
						{
							value: 'done',
							cards: [{ id: '9' }],
							total: 1,
							limit: 20,
							offset: 0,
						},
					],
				},
			}

			await methodCall('handleKanbanLoadMore', ctx, {
				value: 'todo',
				offset: 1,
			})

			expect(mockViewsStore.fetchKanbanBoard).toHaveBeenCalledWith('v1', {
				_limit: 40,
			})
			// Only the 'todo' column was replaced with the refetched result.
			expect(
				ctx.kanbanBoard.columns.find((c) => c.value === 'todo').cards,
			).toHaveLength(2)
			expect(
				ctx.kanbanBoard.columns.find((c) => c.value === 'done').cards,
			).toHaveLength(1)
			// The loading marker is cleared again once the fetch settles.
			expect(ctx.loadingColumns).not.toContain('todo')
		})

		it('does nothing when there is no active view', async () => {
			const ctx = { activeViewId: null, loadingColumns: [], kanbanBoard: null }
			await methodCall('handleKanbanLoadMore', ctx, {
				value: 'todo',
				offset: 0,
			})
			expect(mockViewsStore.fetchKanbanBoard).not.toHaveBeenCalled()
		})
	})

	describe('handleCalendarRangeChange (REQ-VIEW-CAL-04)', () => {
		it('fetches objects for the visible range and stores them', async () => {
			mockViewsStore.fetchCalendarObjects.mockResolvedValue({
				objects: [{ id: 'o1', dueDate: '2026-07-10' }],
			})
			const ctx = {
				activeViewId: 'v2',
				calendarLoading: false,
				calendarObjects: [],
			}

			await methodCall('handleCalendarRangeChange', ctx, {
				rangeStart: '2026-07-01',
				rangeEnd: '2026-07-31',
			})

			expect(mockViewsStore.fetchCalendarObjects).toHaveBeenCalledWith('v2', {
				rangeStart: '2026-07-01',
				rangeEnd: '2026-07-31',
				presentation: null,
			})
			expect(ctx.calendarObjects).toEqual([
				{ id: 'o1', dueDate: '2026-07-10' },
			])
			expect(ctx.calendarLoading).toBe(false)
		})
	})

	describe('activeViewId watcher', () => {
		it('resets kanban/calendar state and fetches the board on switching to a kanban view', () => {
			const ctx = {
				kanbanBoard: { columns: [] },
				loadingColumns: ['todo'],
				calendarObjects: [{ id: 'stale' }],
				presentationType: 'kanban',
				fetchKanbanBoard: jest.fn(),
			}

			SearchIndex.watch.activeViewId.call(ctx, 'v3')

			expect(ctx.kanbanBoard).toBe(null)
			expect(ctx.loadingColumns).toEqual([])
			expect(ctx.calendarObjects).toEqual([])
			expect(ctx.fetchKanbanBoard).toHaveBeenCalled()
		})

		it('does not fetch a board when switching to a calendar (or table) view', () => {
			const ctx = {
				kanbanBoard: { columns: [] },
				loadingColumns: [],
				calendarObjects: [],
				presentationType: 'calendar',
				fetchKanbanBoard: jest.fn(),
			}

			SearchIndex.watch.activeViewId.call(ctx, 'v4')

			expect(ctx.fetchKanbanBoard).not.toHaveBeenCalled()
		})
	})

	describe('records list cells edited in place (REQ-RFCE-002)', () => {
		it('offers in-place editing only for scalar columns', () => {
			const ctx = {
				normalizedSchema: {
					properties: {
						reference: { type: 'string' },
						count: { type: 'integer' },
						status: { type: 'string', enum: ['open', 'closed'] },
						attachment: { type: 'file' },
						title: { type: 'string', translatable: true },
						address: { type: 'object' },
						code: { type: 'string', const: 'X' },
					},
				},
			}
			expect(computedCall('inlineEditableColumns', ctx)).toEqual([
				'reference',
				'count',
				'status',
			])
		})

		it('offers nothing without a schema', () => {
			expect(
				computedCall('inlineEditableColumns', { normalizedSchema: null }),
			).toEqual([])
		})

		it("asks the list for the reader's update right on each row", () => {
			mockObjectStore.searchParams = {
				register: 3,
				schema: 7,
				_extend: ['@self.files'],
			}
			methodCall('requestUpdateRights', {})
			expect(mockObjectStore.updateSearchParams).toHaveBeenCalledWith({
				_extend: ['@self.files', '@self.can'],
			})
		})

		it('does not ask twice', () => {
			mockObjectStore.searchParams = {
				register: 3,
				schema: 7,
				_extend: ['@self.can'],
			}
			methodCall('requestUpdateRights', {})
			expect(mockObjectStore.updateSearchParams).not.toHaveBeenCalled()
		})

		it('a saved cell updates the row in the list', () => {
			mockObjectStore.searchCollection = [
				{ '@self': { id: 'u-1' }, reference: 'Z-1' },
				{ '@self': { id: 'u-2' }, reference: 'Z-7' },
			]
			methodCall(
				'handleCellSaved',
				{},
				{ row: { id: 'u-1' }, field: 'reference', value: 'Z-2' },
			)
			expect(mockObjectStore.searchCollection[0].reference).toBe('Z-2')
			expect(mockObjectStore.searchCollection[1].reference).toBe('Z-7')
		})
	})

	describe('mass copy', () => {
		/**
		 * Run the handler over two rows.
		 *
		 * @param {Function} saveObject The store's save
		 * @return {Promise<object>} The result the dialog was given
		 */
		async function copy(saveObject) {
			const setMassCopyResult = jest.fn()
			mockObjectStore.saveObject = saveObject
			mockObjectStore.errors = {}
			mockObjectStore.refetchSearchCollection = jest.fn()
			await SearchIndex.methods.handleMassCopy.call(
				{
					computedObjectType: 'type',
					normalizedObjects: [
						{ id: 'a', title: 'One' },
						{ id: 'b', title: 'Two' },
					],
					$refs: { indexPage: { setMassCopyResult } },
				},
				{ ids: ['a'], getName: (row) => `Copy of ${row.title}` },
			)
			return setMassCopyResult.mock.calls[0][0]
		}

		it('saves the copy, gives the dialog its result and reloads the list', async () => {
			const saveObject = jest.fn(async () => ({ id: 'new' }))

			const result = await copy(saveObject)

			expect(saveObject).toHaveBeenCalledWith('type', { title: 'Copy of One' })
			expect(result).toEqual({
				success: true,
				successfulIds: ['a'],
				failedIds: [],
			})
			expect(mockObjectStore.refetchSearchCollection).toHaveBeenCalledTimes(1)
		})

		it('tells the dialog what failed', async () => {
			const result = await copy(jest.fn(async () => null))

			expect(result.failedIds).toEqual(['a'])
			expect(result.error).toBe('Some objects could not be copied.')
		})
	})
})

describe('SearchIndex: bulk and merge entry points', () => {
	const ctx = {
		normalizedObjects: [
			{ '@self': { id: 'a' }, id: 'a' },
			{ '@self': { id: 'b' }, id: 'b' },
		],
		stageSelection: SearchIndex.methods.stageSelection,
	}

	beforeEach(() => {
		jest.clearAllMocks()
		Object.assign(mockObjectStore, {
			setSelectedObjects: jest.fn(),
			setObjectItem: jest.fn(),
		})
	})

	it('opens the merge dialog with the row as the source', () => {
		const row = ctx.normalizedObjects[0]
		methodCall('handleMergeRow', ctx, row)
		expect(mockObjectStore.setObjectItem).toHaveBeenCalledWith(row)
		expect(mockNavigationStore.setModal).toHaveBeenCalledWith('mergeObject')
	})

	it('stages the ids and opens the validate dialog', () => {
		methodCall('handleMassValidate', ctx, ['b'])
		expect(mockObjectStore.setSelectedObjects).toHaveBeenCalledWith(['b'])
		expect(mockNavigationStore.setDialog).toHaveBeenCalledWith(
			'massValidateObjects',
		)
	})

	it('stages the ids and opens the migration dialog', () => {
		methodCall('handleMassMigrate', ctx, ['a', 'b'])
		expect(mockObjectStore.setSelectedObjects).toHaveBeenCalledWith(['a', 'b'])
		expect(mockNavigationStore.setModal).toHaveBeenCalledWith('migrationObject')
	})

	it('leaves out ids that are not in the list', () => {
		methodCall('stageSelection', ctx, ['a', 'gone'])
		expect(mockObjectStore.setSelectedObjects).toHaveBeenCalledWith(['a'])
	})
})

describe('SearchIndex — gallery presentation (records-gallery-view)', () => {
	const schema = {
		properties: { adres: { type: 'string' }, foto: { type: 'file' } },
		configuration: { objectImageField: 'plaatje' },
	}

	beforeEach(() => {
		Object.assign(mockObjectStore, {
			searchParams: { _extend: ['@self.can'] },
			refetchSearchCollection: jest.fn(),
			updateSearchParams: jest.fn(),
		})
	})

	it('presentationType reflects a gallery view', () => {
		expect(
			computedCall('presentationType', {
				activeView: { presentation: { viewType: 'gallery' } },
			}),
		).toBe('gallery')
	})

	it('builds the cards, their schema, fields and size class from the view', () => {
		const ctx = {
			activeView: {
				presentation: {
					viewType: 'gallery',
					gallery: {
						coverField: 'foto',
						titleField: 'adres',
						cardFields: ['adres'],
						cardSize: 'large',
					},
				},
			},
			normalizedObjects: [{ id: 'a', adres: 'Lindelaan 1', foto: { id: 9 } }],
			normalizedSchema: schema,
		}
		ctx.galleryConfig = computedCall('galleryConfig', ctx)

		const cards = computedCall('galleryObjects', ctx)
		expect(cards).toHaveLength(1)
		expect(cards[0]._galleryCover).toContain('fileId=9')
		expect(
			computedCall('galleryCardSchema', ctx).configuration.objectNameField,
		).toBe('adres')
		expect(computedCall('galleryFields', ctx)).toEqual(['adres'])
		expect(computedCall('galleryClass', ctx)).toBe('search-gallery--large')
		expect(computedCall('galleryConfig', { activeView: null })).toEqual({})
	})

	it('asks the list to extend a cover field once and refetches', () => {
		const ctx = {
			galleryConfig: { coverField: 'foto' },
			normalizedSchema: schema,
		}

		methodCall('requestGalleryCover', ctx)

		expect(mockObjectStore.updateSearchParams).toHaveBeenCalledWith({
			_extend: ['@self.can', 'foto'],
		})
		expect(mockObjectStore.refetchSearchCollection).toHaveBeenCalledTimes(1)

		mockObjectStore.searchParams = { _extend: ['@self.can', 'foto'] }
		methodCall('requestGalleryCover', ctx)
		expect(mockObjectStore.refetchSearchCollection).toHaveBeenCalledTimes(1)
	})

	it('does not extend the schema image field, which renders as @self.image, or a missing cover', () => {
		for (const coverField of ['plaatje', undefined]) {
			methodCall('requestGalleryCover', {
				galleryConfig: { coverField },
				normalizedSchema: schema,
			})
		}
		expect(mockObjectStore.updateSearchParams).not.toHaveBeenCalled()
		expect(mockObjectStore.refetchSearchCollection).not.toHaveBeenCalled()
	})

	it('asks for the cover when a gallery view becomes active', () => {
		const ctx = {
			presentationType: 'gallery',
			requestGalleryCover: jest.fn(),
			fetchKanbanBoard: jest.fn(),
		}
		SearchIndex.watch.activeViewId.call(ctx, 'v9')
		expect(ctx.requestGalleryCover).toHaveBeenCalledTimes(1)
		expect(ctx.fetchKanbanBoard).not.toHaveBeenCalled()
	})

	it('a card opens its record without the cover it was given for display', () => {
		Object.assign(mockObjectStore, { setObjectItem: jest.fn() })
		const ctx = {
			activeView: {
				presentation: {
					viewType: 'gallery',
					gallery: { coverField: 'foto' },
				},
			},
			normalizedObjects: [
				{
					id: 'r1',
					foto: { id: 9 },
					'@self': { id: 'r1', register: 1, schema: 2 },
				},
			],
			normalizedSchema: schema,
		}
		ctx.galleryConfig = computedCall('galleryConfig', ctx)
		const [card] = computedCall('galleryObjects', ctx)

		methodCall('handleRowClick', ctx, methodCall('recordOfCard', ctx, card))

		expect(mockObjectStore.setObjectItem).toHaveBeenCalledWith({
			id: 'r1',
			foto: { id: 9 },
			'@self': { id: 'r1', register: 1, schema: 2 },
		})
		expect(mockNavigationStore.setModal).toHaveBeenCalledWith('viewObject')
	})
})

describe('SearchIndex — map presentation and area search (REQ-GEOMAP-002)', () => {
	const POLYGON = {
		type: 'Polygon',
		coordinates: [
			[
				[5.1, 52.0],
				[5.2, 52.0],
				[5.2, 52.1],
				[5.1, 52.0],
			],
		],
	}
	const geoSchema = {
		properties: {
			title: { type: 'string' },
			location: { type: 'object', format: 'geo:point' },
		},
	}

	beforeEach(() => {
		mockSearchWithinArea.mockReset()
		Object.assign(mockObjectStore, {
			searchParams: {
				register: 'reg-1',
				schema: 'schema-1',
				_search: 'park',
				filters: { status: ['open'] },
			},
		})
	})

	it('has no geometry property, and so no map toggle, for a schema without one', () => {
		expect(
			computedCall('geoProperty', {
				normalizedSchema: { properties: { title: { type: 'string' } } },
			}),
		).toBeNull()
		expect(computedCall('geoProperty', { normalizedSchema: null })).toBeNull()
	})

	it('finds the geometry property by format or by type', () => {
		expect(computedCall('geoProperty', { normalizedSchema: geoSchema })).toBe(
			'location',
		)
		expect(
			computedCall('geoProperty', {
				normalizedSchema: { properties: { area: { type: 'geo:polygon' } } },
			}),
		).toBe('area')
	})

	it('renders the map only when it was opened for a schema with a geometry property', () => {
		expect(
			computedCall('presentationType', {
				mapOpen: true,
				geoProperty: 'location',
				activeView: null,
			}),
		).toBe('map')
		expect(
			computedCall('presentationType', {
				mapOpen: true,
				geoProperty: null,
				activeView: null,
			}),
		).toBe('table')
		expect(
			computedCall('presentationType', {
				mapOpen: false,
				geoProperty: 'location',
				activeView: null,
			}),
		).toBe('table')
	})

	it('sends a drawn polygon to geo-search with the active filters and shows only the records inside', async () => {
		mockSearchWithinArea.mockResolvedValue([
			{ '@self': { id: 'r-1' }, title: 'Inside' },
		])
		const ctx = {
			geoProperty: 'location',
			mapArea: null,
			mapAreaObjects: null,
			mapLoading: false,
			mapError: '',
		}

		await methodCall('handleMapArea', ctx, POLYGON)

		expect(mockSearchWithinArea).toHaveBeenCalledWith(
			mockObjectStore.searchParams,
			{ area: POLYGON, property: 'location' },
		)
		expect(ctx.mapAreaObjects).toEqual([
			{ '@self': { id: 'r-1' }, title: 'Inside' },
		])
		expect(ctx.mapLoading).toBe(false)
		expect(
			computedCall('mapObjects', {
				...ctx,
				normalizedObjects: [{ id: 'r-2' }],
			}),
		).toEqual([{ '@self': { id: 'r-1' }, title: 'Inside', id: 'r-1' }])
	})

	it('shows the records inside a drawn area on a reactive component, whose mapArea reads back as a proxy', async () => {
		mockSearchWithinArea.mockResolvedValue([
			{ '@self': { id: 'r-1' }, title: 'Inside' },
		])
		const ctx = reactive({
			geoProperty: 'location',
			mapArea: null,
			mapAreaObjects: null,
			mapLoading: false,
			mapError: '',
		})

		await methodCall('handleMapArea', ctx, POLYGON)

		expect(ctx.mapAreaObjects).toEqual([
			{ '@self': { id: 'r-1' }, title: 'Inside' },
		])
	})

	it('drops the answer for an area that was replaced while it was asked', async () => {
		let answerFirst
		mockSearchWithinArea.mockImplementationOnce(
			() =>
				new Promise((resolve) => {
					answerFirst = resolve
				}),
		)
		mockSearchWithinArea.mockResolvedValueOnce([
			{ '@self': { id: 'r-2' }, title: 'Second' },
		])
		const ctx = reactive({
			geoProperty: 'location',
			mapArea: null,
			mapAreaObjects: null,
			mapLoading: false,
			mapError: '',
		})
		const second = {
			type: 'Polygon',
			coordinates: [
				[
					[0, 0],
					[1, 0],
					[1, 1],
					[0, 0],
				],
			],
		}

		const first = methodCall('handleMapArea', ctx, POLYGON)
		await methodCall('handleMapArea', ctx, second)
		answerFirst([{ '@self': { id: 'r-1' }, title: 'First' }])
		await first

		expect(ctx.mapAreaObjects).toEqual([
			{ '@self': { id: 'r-2' }, title: 'Second' },
		])
	})

	it('says so when geo-search fails, and shows no records rather than the whole list', async () => {
		mockSearchWithinArea.mockRejectedValue(new Error('422'))
		const ctx = {
			geoProperty: 'location',
			mapArea: null,
			mapAreaObjects: null,
			mapLoading: false,
			mapError: '',
		}

		await methodCall('handleMapArea', ctx, POLYGON)

		expect(ctx.mapError).toBe('The area search failed.')
		expect(ctx.mapAreaObjects).toEqual([])
	})

	it('restores the unfiltered list when the drawing is cleared or the map is closed', () => {
		const ctx = {
			mapOpen: true,
			mapArea: POLYGON,
			mapAreaObjects: [{ id: 'r-1' }],
			mapError: 'x',
		}
		ctx.handleMapAreaCleared = () => methodCall('handleMapAreaCleared', ctx)

		methodCall('handleMapAreaCleared', ctx)
		expect(ctx.mapAreaObjects).toBeNull()
		expect(
			computedCall('mapObjects', {
				...ctx,
				normalizedObjects: [{ id: 'r-2' }],
			}),
		).toEqual([{ id: 'r-2' }])

		ctx.mapArea = POLYGON
		methodCall('closeMap', ctx)
		expect(ctx.mapOpen).toBe(false)
		expect(ctx.mapArea).toBeNull()
	})
})

describe('SearchIndex — column sort header (case-insensitive-ordering 1.4)', () => {
	it('reads the sorted column back from the _order the search sends', () => {
		mockObjectStore.searchParams = {
			register: 'r',
			schema: 's',
			_order: { title: 'desc' },
		}
		expect(computedCall('headerSort', {})).toEqual({
			sortKey: 'title',
			sortOrder: 'desc',
		})

		mockObjectStore.searchParams = { register: 'r', schema: 's' }
		expect(computedCall('headerSort', {})).toEqual({
			sortKey: null,
			sortOrder: 'asc',
		})
	})
})

describe('SearchIndex — the register the index page is given', () => {
	it("is the searched register's id as a string, never the register object", () => {
		Object.assign(mockObjectStore, {
			searchRegister: { id: 51, title: 'Zaken' },
			searchParams: { register: 51 },
		})
		expect(computedCall('searchRegisterId', {})).toBe('51')
	})

	it('falls back to the search scope, and to empty without either', () => {
		Object.assign(mockObjectStore, {
			searchRegister: null,
			searchParams: { register: 7 },
		})
		expect(computedCall('searchRegisterId', {})).toBe('7')
		Object.assign(mockObjectStore, { searchRegister: null, searchParams: {} })
		expect(computedCall('searchRegisterId', {})).toBe('')
	})
})
