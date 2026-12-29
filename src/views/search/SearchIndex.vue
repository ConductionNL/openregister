<script>
import {
	CnCardGrid,
	CnIndexPage,
	CnObjectCalendar,
	CnObjectKanban,
	CnPagination,
} from '@conduction/nextcloud-vue'
/**
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-across-registers-global-search
 */
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { NcActionButton, NcActions, NcAppContent, NcButton } from '@nextcloud/vue'
import { toRaw } from 'vue'
import Calculator from 'vue-material-design-icons/Calculator.vue'
import CheckCircle from 'vue-material-design-icons/CheckCircle.vue'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import DatabaseExport from 'vue-material-design-icons/DatabaseExport.vue'
import FileDocumentPlusOutline from 'vue-material-design-icons/FileDocumentPlusOutline.vue'
import Merge from 'vue-material-design-icons/Merge.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import SwapHorizontal from 'vue-material-design-icons/SwapHorizontal.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import EditableCell from '../../components/tables/EditableCell.vue'
import BulkRecomputeDialog from '../../modals/object/BulkRecomputeDialog.vue'
import BulkTransitionDialog from '../../modals/object/BulkTransitionDialog.vue'
import MapView from '../object/MapView.vue'
import RecordsTreeView from './RecordsTreeView.vue'
import ViewPresentationSwitch from './ViewPresentationSwitch.vue'
import {
	recordOfCard as cardRecord,
	cardSize,
	galleryCardFields,
	galleryCards,
	gallerySchema,
} from '../../services/galleryCards.js'
import { searchWithinArea } from '../../services/geo/geoSearch.js'
import { geoPropertyOf } from '../../services/geo/mapData.js'
import { copyRows } from '../../services/objectCopy.js'
import { isInlineEditable } from '../../services/propertyEditor.js'
import {
	navigationStore,
	objectStore,
	registerStore,
	schemaStore,
	viewsStore,
} from '../../store/store.js'
import { bulkEditConfig, bulkJobsHref, bulkListQuery } from './bulkEdit.js'
import {
	exportErrorMessage,
	exportFileName,
	exportSelection,
	startExportJob,
} from './exportJob.js'
import { inheritedProperties } from './inheritedProperties.js'
import { lensSearchParams, TABLE_LENSES } from './personalLensQuery.js'
import { headerSortOf, orderParams } from './searchSort.js'

/**
 * Ask geo-search for the records inside a drawn area, with the list's active filters.
 *
 * @param {object} vm The page.
 * @param {object} area The GeoJSON Polygon or MultiPolygon.
 * @return {Promise<Array<object>>} The records inside the area.
 */
function searchArea(vm, area) {
	return searchWithinArea(objectStore.searchParams, {
		area,
		property: vm.geoProperty,
	})
}

/**
 * Whether the area is still the one drawn. `vm.mapArea` reads back as Vue's
 * reactive proxy of `area`, never `area` itself, so the comparison is on the
 * raw object. On the proxy it was always false and no answer was ever shown.
 *
 * @param {object} vm The page.
 * @param {object} area The area that was drawn.
 * @return {boolean} True while `area` is the drawn one.
 */
function isStillDrawn(vm, area) {
	return toRaw(vm.mapArea) === area
}

/**
 * Show that the area search failed.
 *
 * @param {object} vm The page.
 * @return {void}
 */
function showAreaFailure(vm) {
	vm.mapAreaObjects = []
	vm.mapError = t('openregister', 'The area search failed.')
}

/**
 * Save a copy of each selected row.
 *
 * @param {object} vm The page.
 * @param {object} payload The mass-copy event payload: ids, getName.
 * @return {Promise<object>} The outcome the dialog shows.
 */
async function copySelection(vm, payload) {
	const type = vm.computedObjectType
	const outcome = await copyRows({
		rows: vm.normalizedObjects,
		ids: payload?.ids || [],
		nameOf: payload?.getName,
		save: (copy) => objectStore.saveObject(type, copy),
	})
	if (outcome.failedIds.length > 0) {
		outcome.error =
			objectStore.errors?.[type]?.message
			|| t('openregister', 'Some objects could not be copied.')
	}
	return outcome
}

/**
 * Start the export job for a selection.
 *
 * @param {object} vm The page.
 * @param {object} selection What to export.
 * @return {Promise<{path: string}>} Where the CSV will appear.
 */
function startExport(vm, selection) {
	return startExportJob({
		selection,
		register: vm.searchRegisterId,
		schema: vm.normalizedSchema?.id ?? objectStore.searchParams?.schema,
		fileName: exportFileName(vm.normalizedSchema),
	})
}

/**
 * Say the export job runs in the background.
 *
 * @param {string} path Where the CSV will appear.
 * @return {void}
 */
function showExportStarted(path) {
	showSuccess(
		t(
			'openregister',
			'The export runs in the background and fills {path} in your Files.',
			{ path },
		),
	)
}

/**
 * The export dialog's result for a job that could not start.
 *
 * @param {Error} error What went wrong.
 * @return {{error: string}} The result.
 */
function exportFailure(error) {
	return {
		error: t('openregister', 'Export failed: {error}', {
			error: exportErrorMessage(error),
		}),
	}
}

/**
 * What to export: the selection, or every row the filter matches.
 *
 * @param {object} vm The page.
 * @return {object|null} The selection, or null without a register and schema.
 */
function exportSelectionOf(vm) {
	return exportSelection({
		ids: vm.selectedIdsForPage,
		query: vm.bulkQuery,
		allMatching: Boolean(vm.$refs.indexPage?.allMatchingSelected),
	})
}

/**
 * Export the selection, or every row the filter matches, as a bulk job.
 *
 * @param {object} vm The page.
 * @return {Promise<object>} The result the export dialog shows.
 */
async function runExport(vm) {
	const selection = exportSelectionOf(vm)
	if (selection === null) {
		return { error: t('openregister', 'Select a register and schema') }
	}
	try {
		showExportStarted((await startExport(vm, selection)).path)
		return { success: true }
	} catch (error) {
		return exportFailure(error)
	}
}

/**
 * Fetch a bigger board: the backend paginates every column with the same `_limit`.
 *
 * @param {object} vm The page.
 * @param {{value: string|number, offset: number}} column The column's value and its current card count.
 * @return {Promise<object>} The board.
 */
function fetchBiggerBoard(vm, { value, offset }) {
	const currentLimit =
		vm.kanbanBoard?.columns?.find((c) => c.value === value)?.limit || 20
	return viewsStore.fetchKanbanBoard(vm.activeViewId, {
		_limit: Math.max(offset, currentLimit) + currentLimit,
		_presentation: vm.sessionPresentation,
	})
}

/**
 * The column with the given value on a board.
 *
 * @param {object} board The board.
 * @param {string|number} value The column's value.
 * @return {object|undefined} The column.
 */
function columnOf(board, value) {
	return board?.columns?.find((c) => c.value === value)
}

/**
 * Take only the requesting column's cards from a refetched board, leaving the
 * other (already-loaded) columns' local state untouched.
 *
 * @param {object} vm The page.
 * @param {object|undefined} updatedColumn The column from the refetched board.
 * @return {void}
 */
function takeColumn(vm, updatedColumn) {
	if (updatedColumn && vm.kanbanBoard) {
		vm.kanbanBoard = {
			...vm.kanbanBoard,
			columns: vm.kanbanBoard.columns.map((c) =>
				c.value === updatedColumn.value ? updatedColumn : c,
			),
		}
	}
}

/**
 * The calendar objects of a visible range.
 *
 * @param {object} vm The page.
 * @param {{rangeStart: string, rangeEnd: string}} range The inclusive range start and end (ISO dates).
 * @return {Promise<Array<object>>} The objects.
 */
async function calendarObjectsFor(vm, { rangeStart, rangeEnd }) {
	const result = await viewsStore.fetchCalendarObjects(vm.activeViewId, {
		rangeStart,
		rangeEnd,
		presentation: vm.sessionPresentation || null,
	})
	return result?.objects || []
}

/**
 * The presentation a page shows: a reader's switch for this page only, else
 * the open view's own (REQ-VIEW-PRES-07).
 *
 * @param {object} vm The page
 * @return {object|null}
 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-tables-page-switches-the-open-views-presentation-req-view-pres-07
 */
function shownPresentation(vm) {
	return vm.sessionPresentation || vm.activeView?.presentation || null
}

/**
 * Normalize list so each row has top-level id for CnIndexPage rowKey.
 *
 * @param {Array} raw - Raw collection from store
 * @return {Array} Rows with row.id set from @self.id
 */
function normalizeObjects(raw) {
	if (!Array.isArray(raw)) return []
	return raw.map((row) => {
		const id = row['@self']?.id ?? row.id
		return { ...row, id }
	})
}

/**
 * Properties with every `order` turned into a number, in the same key order.
 *
 * @param {object} rawProperties The properties by name
 * @return {object} The properties, each order a number
 */
function withNumericOrder(rawProperties) {
	const properties = {}
	for (const [key, prop] of Object.entries(rawProperties)) {
		properties[key] =
			prop.order !== undefined ? { ...prop, order: Number(prop.order) } : prop
	}
	return properties
}

/**
 * Ask the list to extend one more key, keeping the ones it already asks for.
 *
 * @param {string} key The `_extend` key.
 * @return {boolean} True when the key was added.
 */
function extendSearch(key) {
	const current = objectStore.searchParams?._extend
	let extend = []
	if (Array.isArray(current)) {
		extend = current
	} else if (current) {
		extend = [current]
	}
	if (extend.includes(key)) return false
	objectStore.updateSearchParams({ _extend: [...extend, key] })
	return true
}

/**
 * The entity with the given id in a store list.
 *
 * @param {Array<object>} list The registers or schemas
 * @param {number|string} id The id to look up
 * @return {object|undefined} The entity
 */
function entityById(list, id) {
	return list.find((item) => item.id === id)
}

/**
 * The display title of an entity: its label, else its title; the fallback
 * when there is no entity.
 *
 * @param {object|undefined} entity The register or schema
 * @param {string} fallback The title when there is no entity
 * @return {string} The title
 */
function entityTitle(entity, fallback) {
	return entity ? entity.label || entity.title : fallback
}

/**
 * The initial state of the board, calendar and map presentations.
 *
 * @return {object} The presentation state
 */
function presentationData() {
	return {
		// Kanban board state (REQ-VIEW-KANBAN-02): the pre-built `columns`
		// shape from GET /api/views/{id}/kanban, refetched wholesale on
		// "load more" (see fetchKanbanBoard/handleKanbanLoadMore) since the
		// backend paginates every column with the same _limit/_offset.
		kanbanBoard: null,
		kanbanLoading: false,
		// Column values currently doing a "load more" fetch — drives
		// CnObjectKanban's per-column spinner.
		loadingColumns: [],
		// Calendar objects for the currently visible range
		// (REQ-VIEW-CAL-04), refetched on CnObjectCalendar's `range-change`.
		calendarObjects: [],
		calendarLoading: false,
		// Map presentation (geometry-on-a-map REQ-GEOMAP-002): open on
		// request for a schema with a geometry property; `mapArea` is the
		// drawn polygon and `mapAreaObjects` the records geo-search found
		// inside it (null while no area is drawn).
		mapOpen: false,
		mapArea: null,
		mapAreaObjects: null,
		mapLoading: false,
		mapError: '',
	}
}

export default {
	name: 'SearchIndex',
	components: {
		ViewPresentationSwitch,
		NcAppContent,
		NcActions,
		NcActionButton,
		CnIndexPage,
		CnObjectKanban,
		CnObjectCalendar,
		CnCardGrid,
		CnPagination,
		CheckCircle,
		ContentCopy,
		DatabaseExport,
		FileDocumentPlusOutline,
		Merge,
		Pencil,
		SwapHorizontal,
		Calculator,
		TrashCanOutline,
		EditableCell,
		BulkRecomputeDialog,
		BulkTransitionDialog,
		MapView,
		NcButton,
		RecordsTreeView,
	},

	props: {
		/**
		 * Documentation link for the Actions menu, from the manifest page's
		 * `config.documentationUrl` (CnPageRenderer forwards config as props).
		 */
		documentationUrl: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			objectStore,
			navigationStore,
			viewsStore,
			// The selection the bulk transition dialog is open for (records-bulk-transition).
			bulkTransition: null,
			// The selection the recompute dialog is open for (recompute-and-reindex-on-demand).
			bulkRecompute: null,
			// The export job writes CSV only.
			exportJobFormats: [{ id: 'csv', label: 'CSV (.csv)' }],
			// Following, Recent and Unread quick filters (record-star-follow-and-unread-on-screen).
			personalLenses: TABLE_LENSES,
			isAddingNewObject: false,
			// A reader's switch of the open view's presentation, for this page
			// only (REQ-VIEW-PRES-07); null shows the view's own presentation.
			sessionPresentation: null,
			...presentationData(),
		}
	},

	computed: {
		/**
		 * The column header state, read back from the search's `_order`.
		 *
		 * @return {{sortKey: string|null, sortOrder: string}} The header state.
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-string-property-ignores-letter-case-on-every-supported-database-req-cio-001
		 */
		headerSort() {
			return headerSortOf(objectStore.searchParams)
		},

		/**
		 * The columns a reader with update rights may edit in their cell:
		 * scalar text, numbers and choice lists of the searched schema.
		 *
		 * @spec openspec/specs/objects-crud/spec.md#requirement-req-rfce-002-a-cell-in-the-records-list-can-be-edited-in-place
		 * @return {Array<string>}
		 */
		inlineEditableColumns() {
			const properties = this.normalizedSchema?.properties
			if (!properties) return []
			return Object.keys(properties).filter((key) =>
				isInlineEditable(properties[key]),
			)
		},

		/**
		 * Normalized search result objects for table display.
		 *
		 * @spec exclude UI plumbing — derived view state from the store
		 * @return {Array<object>}
		 */
		normalizedObjects() {
			return normalizeObjects(objectStore.searchCollection)
		},

		/**
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-across-registers-global-search
		 */
		hasSelectedRegisters() {
			return (
				objectStore.searchParams.register !== null
				&& objectStore.searchParams.register !== undefined
			)
		},

		/**
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-across-registers-global-search
		 */
		hasSelectedSchemas() {
			return (
				objectStore.searchParams.schema !== null
				&& objectStore.searchParams.schema !== undefined
			)
		},

		/**
		 * Page title derived from the selected register and schema.
		 *
		 * @spec exclude UI plumbing — derived header title for display
		 * @return {string}
		 */
		pageTitle() {
			if (!this.hasSelectedRegisters) return 'No register selected'
			const { register, schema } = objectStore.searchParams
			const regTitle = entityTitle(
				entityById(registerStore.registerList, register),
				'Register',
			)
			if (!this.hasSelectedSchemas) return `${regTitle} / No schema selected`
			const schemaEntity = entityById(schemaStore.schemaList, schema)
			return `${regTitle} / ${entityTitle(schemaEntity, 'Schema')}`
		},

		/**
		 * Selected object ids for the current page, as strings.
		 *
		 * @spec exclude UI plumbing — derived selection view state
		 * @return {Array<string>}
		 */
		selectedIdsForPage() {
			const list = objectStore.selectedObjects
			return Array.isArray(list) ? list.map(String) : []
		},

		/**
		 * The searched register's id, as the string CnIndexPage takes.
		 *
		 * The index page's `register` is a string it puts into URLs. Handed the
		 * register object, it asked for `/api/objects/[object Object]/...` on a
		 * page opened by URL, and the list showed "An error occurred".
		 *
		 * @spec exclude UI plumbing — prop shape for the shared index page
		 * @return {string}
		 */
		searchRegisterId() {
			const register = objectStore.searchRegister
			const id = register?.id ?? objectStore.searchParams?.register ?? ''
			return id === null ? '' : String(id)
		},

		/**
		 * Object-type slug derived from the selected register and schema.
		 *
		 * @spec exclude UI plumbing — derived identifier for the index page
		 * @return {string}
		 */
		computedObjectType() {
			return objectStore.createObjectTypeSlug(
				objectStore.searchRegister,
				objectStore.searchSchema,
			)
		},

		/**
		 * Search schema with inherited (allOf) properties merged in, for columns.
		 *
		 * @spec exclude UI plumbing — derived schema view state for display
		 * @return {object}
		 */
		normalizedSchema() {
			const schema = objectStore.searchSchema
			if (!schema || !schema.properties) return schema
			// Merge inherited properties from allOf parent schemas so extended schemas
			// expose the full property set (own + inherited) for columns and form fields.
			// Own properties take precedence over inherited; normalize order values
			const rawProperties = {
				...inheritedProperties(schema),
				...schema.properties,
			}
			return { ...schema, properties: withNumericOrder(rawProperties) }
		},

		/**
		 * "Change a field" on the selection strip: the listed schema's settable
		 * properties, once a register and a schema are chosen (tables-bulk-jobs 2.1).
		 *
		 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md
		 * @return {{fields: Array<string>}|null}
		 */
		bulkEdit() {
			return bulkEditConfig(
				this.normalizedSchema,
				this.hasSelectedRegisters && this.hasSelectedSchemas,
			)
		},

		/**
		 * The page's own search, for a bulk job over every matching row.
		 *
		 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md
		 * @return {object|null}
		 */
		bulkQuery() {
			return bulkListQuery(objectStore.searchParams)
		},

		/** @return {string} The Operations page, where a bulk job left running is followed. */
		jobsHref() {
			return bulkJobsHref(this.$router)
		},

		/**
		 * The currently active saved view, if any.
		 *
		 * @spec exclude UI plumbing — proxies the active view from the views store
		 * @return {object|null}
		 */
		activeView() {
			return viewsStore.activeView
		},

		/**
		 * Stable identity for the active view, used to key the kanban/calendar
		 * components (forces a remount — and for the calendar, a fresh
		 * `range-change` — when the user switches saved views) and to trigger
		 * a board/range refetch.
		 *
		 * @spec exclude UI plumbing — derived key for the active view
		 * @return {string|number|null}
		 */
		activeViewId() {
			return this.activeView
				? this.activeView.id || this.activeView.uuid
				: null
		},

		/**
		 * The presentation the page shows: a reader's switch for this page,
		 * else the open view's own.
		 *
		 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-tables-page-switches-the-open-views-presentation-req-view-pres-07
		 * @return {object|null}
		 */
		effectivePresentation() {
			return shownPresentation(this)
		},

		/**
		 * The active view's presentation type. A view with no `presentation`
		 * (legacy view, or none selected) renders as `table` — unchanged from
		 * before this dispatch existed (REQ-VIEW-PRES-01 scenario: legacy view
		 * still renders as table).
		 *
		 * @spec openspec/specs/saved-search-views/spec.md#requirement-presentation-components-are-shared-and-wired-not-owned-by-or-req-view-pres-05
		 * @return {string}
		 */
		presentationType() {
			if (this.mapOpen && this.geoProperty !== null) {
				return 'map'
			}
			return shownPresentation(this)?.viewType || 'table'
		},

		/**
		 * The searched schema's geometry property, or null when it has none.
		 * The map is offered only for a schema that has one.
		 *
		 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
		 * @return {string|null}
		 */
		geoProperty() {
			return geoPropertyOf(this.normalizedSchema)
		},

		/**
		 * The records the map shows: those inside the drawn area, else the list's.
		 *
		 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
		 * @return {Array<object>}
		 */
		mapObjects() {
			return this.mapAreaObjects !== null
				? normalizeObjects(this.mapAreaObjects)
				: this.normalizedObjects
		},

		/**
		 * The active view's kanban config (`groupByField`/`columnOrder`/`cardFields`).
		 *
		 * @spec exclude UI plumbing — derived view config for CnObjectKanban props
		 * @return {object}
		 */
		kanbanConfig() {
			return shownPresentation(this)?.kanban || {}
		},

		/**
		 * The active view's calendar config (`dateField`/`endDateField`).
		 *
		 * @spec exclude UI plumbing — derived view config for CnObjectCalendar props
		 * @return {object}
		 */
		calendarConfig() {
			return shownPresentation(this)?.calendar || {}
		},

		/**
		 * The active view's tree config (`labelField`/`fields`).
		 *
		 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-a-saved-view-can-present-hierarchical-records-as-a-tree
		 * @return {object}
		 */
		treeConfig() {
			return shownPresentation(this)?.tree || {}
		},

		/**
		 * The register the tree lists from.
		 *
		 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-a-saved-view-can-present-hierarchical-records-as-a-tree
		 * @return {string|number}
		 */
		treeRegister() {
			const register = objectStore.searchRegister
			return register?.id ?? register?.slug ?? register ?? ''
		},

		/**
		 * The active view's gallery config (`coverField`/`titleField`/`cardFields`/`cardSize`).
		 *
		 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-search-page-renders-a-gallery-view-as-cards
		 * @return {object}
		 */
		galleryConfig() {
			return shownPresentation(this)?.gallery || {}
		},

		/**
		 * The page's records as gallery cards, each with its cover thumbnail.
		 *
		 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-search-page-renders-a-gallery-view-as-cards
		 * @return {Array<object>}
		 */
		galleryObjects() {
			return galleryCards(this.normalizedObjects, {
				gallery: this.galleryConfig,
				schema: this.normalizedSchema,
			})
		},

		/**
		 * The schema the cards are drawn with: the view's title field as the title, the cover as the image.
		 *
		 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-search-page-renders-a-gallery-view-as-cards
		 * @return {object}
		 */
		galleryCardSchema() {
			return gallerySchema(this.normalizedSchema, this.galleryConfig)
		},

		/**
		 * The fields each card lists, at most four.
		 *
		 * @spec exclude UI plumbing — derived view config for CnCardGrid props
		 * @return {Array<string>}
		 */
		galleryFields() {
			return galleryCardFields(this.galleryConfig)
		},

		/**
		 * The grid's size class from the view's card size.
		 *
		 * @spec exclude UI plumbing — derived CSS class
		 * @return {string}
		 */
		galleryClass() {
			return `search-gallery--${cardSize(this.galleryConfig)}`
		},

		/**
		 * Kanban board columns with each column's cards normalized the same way
		 * as the table's `normalizedObjects` (top-level `id` from `@self.id`),
		 * so `CnObjectKanban`'s default `row-key="id"` resolves cards correctly.
		 *
		 * @spec exclude UI plumbing — derived view state from kanbanBoard
		 * @return {Array<object>}
		 */
		normalizedKanbanColumns() {
			if (!this.kanbanBoard || !Array.isArray(this.kanbanBoard.columns))
				return []
			return this.kanbanBoard.columns.map((column) => ({
				...column,
				cards: normalizeObjects(column.cards),
			}))
		},

		/**
		 * Calendar objects normalized the same way as the table's
		 * `normalizedObjects`, for `CnObjectCalendar`'s `row-key="id"`.
		 *
		 * @spec exclude UI plumbing — derived view state from calendarObjects
		 * @return {Array<object>}
		 */
		normalizedCalendarObjects() {
			return normalizeObjects(this.calendarObjects)
		},
	},

	watch: {
		/**
		 * A schema without a geometry property has no map.
		 *
		 * @param {string|null} newVal The geometry property.
		 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
		 */
		geoProperty(newVal) {
			if (newVal === null) {
				this.closeMap()
			}
		},

		'navigationStore.modal': function (newVal, oldVal) {
			if (oldVal === 'viewObject' && !newVal && this.isAddingNewObject) {
				this.isAddingNewObject = false
			}
		},

		/**
		 * Reset kanban/calendar state and (for kanban) fetch the board when the
		 * active saved view changes. Calendar's initial fetch instead comes
		 * from CnObjectCalendar's own `range-change` on (re)mount — the `:key`
		 * binding on the component forces that remount.
		 *
		 * @param {string|number|null} newVal
		 * @spec openspec/specs/saved-search-views/spec.md#requirement-presentation-components-are-shared-and-wired-not-owned-by-or-req-view-pres-05
		 */
		activeViewId(newVal) {
			this.sessionPresentation = null
			this.kanbanBoard = null
			this.loadingColumns = []
			this.calendarObjects = []
			if (newVal && this.presentationType === 'kanban') {
				this.fetchKanbanBoard()
			}
			if (newVal && this.presentationType === 'gallery') {
				this.requestGalleryCover()
			}
		},
	},

	/**
	 * @spec exclude UI plumbing — fetch the kanban board on initial mount when a kanban view is already active (e.g. restored from route params)
	 */
	mounted() {
		this.requestUpdateRights()
		if (this.activeViewId && this.presentationType === 'kanban') {
			this.fetchKanbanBoard()
		}
		if (this.activeViewId && this.presentationType === 'gallery') {
			this.requestGalleryCover()
		}
	},

	methods: {
		t,

		/**
		 * Show the records on the map.
		 *
		 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
		 */
		openMap() {
			this.mapOpen = true
		},

		/**
		 * Back to the list; a drawn area is dropped with the map.
		 *
		 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
		 */
		closeMap() {
			this.mapOpen = false
			this.handleMapAreaCleared()
		},

		/**
		 * An area was drawn: ask geo-search for the records inside it, with
		 * the list's active filters.
		 *
		 * @param {object} area The GeoJSON Polygon or MultiPolygon.
		 * @return {Promise<void>}
		 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
		 */
		async handleMapArea(area) {
			this.mapArea = area
			this.mapLoading = true
			this.mapError = ''
			try {
				const results = await searchArea(this, area)
				if (isStillDrawn(this, area)) this.mapAreaObjects = results
			} catch {
				if (isStillDrawn(this, area)) showAreaFailure(this)
			} finally {
				this.mapLoading = false
			}
		},

		/**
		 * The area was removed: the map shows the whole list again.
		 *
		 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
		 */
		handleMapAreaCleared() {
			this.mapArea = null
			this.mapAreaObjects = null
			this.mapError = ''
		},

		/**
		 * Ask the list for the reader's update right on each row
		 * (`_extend[]=@self.can`), which decides where a cell is editable.
		 *
		 * @spec openspec/specs/objects-crud/spec.md#requirement-req-rfce-002-a-cell-in-the-records-list-can-be-edited-in-place
		 * @return {void}
		 */
		requestUpdateRights() {
			extendSearch('@self.can')
		},

		/**
		 * A gallery whose cover is not the schema's own image field asks the list
		 * to extend that field, so the file is present to take the thumbnail of
		 * (records-gallery-view D-2). The schema's image field is already
		 * rendered as `@self.image`.
		 *
		 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-search-page-renders-a-gallery-view-as-cards
		 * @return {void}
		 */
		requestGalleryCover() {
			const field = this.galleryConfig.coverField
			if (
				!field
				|| field === this.normalizedSchema?.configuration?.objectImageField
			)
				return
			if (extendSearch(field)) {
				objectStore.refetchSearchCollection()
			}
		},

		/**
		 * A cell saved in place: show the new value in its row.
		 *
		 * @param {object} payload The saved cell.
		 * @param {object} payload.row The row.
		 * @param {string} payload.field The field.
		 * @param {*} payload.value The stored value.
		 * @spec openspec/specs/objects-crud/spec.md#requirement-req-rfce-002-a-cell-in-the-records-list-can-be-edited-in-place
		 * @return {void}
		 */
		handleCellSaved({ row, field, value }) {
			const id = row?.['@self']?.id ?? row?.id
			const item = (objectStore.searchCollection || []).find(
				(candidate) => (candidate?.['@self']?.id ?? candidate?.id) === id,
			)
			if (item) item[field] = value
		},

		/**
		 * Open the new-object dialog for the selected register and schema.
		 *
		 * @spec exclude UI plumbing — opens the create-object modal
		 * @return {void}
		 */
		handleAddObject() {
			if (!this.hasSelectedRegisters || !this.hasSelectedSchemas) return
			this.isAddingNewObject = true
			objectStore.setObjectItem(null)
			if (registerStore.registerItem) {
				registerStore.setRegisterItem(registerStore.registerItem)
			}
			if (schemaStore.schemaItem) {
				schemaStore.setSchemaItem(schemaStore.schemaItem)
			}
			navigationStore.setModal('viewObject')
		},

		/**
		 * Re-run the current search.
		 *
		 * @spec exclude UI plumbing — refresh delegates to the object store
		 * @return {void}
		 */
		handleRefresh() {
			objectStore.refetchSearchCollection()
		},

		/**
		 * Apply a sort change and re-run the search.
		 *
		 * The sort goes out as `_order`, the parameter the object list reads;
		 * any other name is read as a property filter and empties the list.
		 *
		 * @param {object} root0 The sort event payload.
		 * @param {string} root0.key The sort column key.
		 * @param {string} root0.order The sort order.
		 * @spec openspec/specs/zoeken-filteren/spec.md#REQ-RAT-002
		 * @return {void}
		 */
		handleSort({ key, order }) {
			objectStore.updateSearchParams(orderParams(key, order))
			objectStore.refetchSearchCollection()
		},

		/**
		 * Apply a column-header filter and re-run the search. The table's
		 * header filter speaks the sidebar's query language, so its values
		 * go into the same filter map the facet selects write; without this
		 * listener Apply in a header filter did nothing on this page.
		 *
		 * @param {object} root0 The filter event payload.
		 * @param {string} root0.key The property the filter is on.
		 * @param {Array|undefined} root0.values The chosen values; empty clears it.
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-field-level-filtering-with-comparison-operators
		 * @return {void}
		 */
		handleColumnFilter({ key, values }) {
			const filters = { ...(objectStore.searchParams?.filters || {}) }
			if (Array.isArray(values) && values.length > 0) {
				filters[key] = values
			} else {
				delete filters[key]
			}
			objectStore.updateSearchParams({ filters })
			objectStore.refetchSearchCollection()
		},

		/**
		 * Apply a personal lens (Following, Recent, Unread) from the quick
		 * filters and re-run the search from the first page.
		 *
		 * @param {number} index The quick-filter tab CnIndexPage reports
		 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md
		 * @return {void}
		 */
		handleLensChange(index) {
			objectStore.updateSearchParams(
				lensSearchParams(index, this.personalLenses),
			)
			objectStore.refetchSearchCollection()
		},

		/**
		 * Show the open view in a presentation for this page only (a reader's
		 * switch), or back in its own after a save. The board or calendar of
		 * the new presentation is fetched again.
		 *
		 * @param {object|null} presentation The session presentation, or null
		 * @spec openspec/changes/archive/2026-12-05-saved-view-presentation-picker/tasks.md#2.3
		 * @return {void}
		 */
		handleSessionPresentation(presentation) {
			this.sessionPresentation = presentation
			this.kanbanBoard = null
			this.calendarObjects = []
			if (this.presentationType === 'kanban') {
				this.fetchKanbanBoard()
			}
		},

		/**
		 * Search inside attached files too, or stop doing so, and re-run the
		 * search from the first page. A row found through a file carries
		 * `@self.matchedFile`, which the table shows as "Found in {file}".
		 *
		 * @param {boolean} on Whether the "Also search inside files" switch is on
		 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/tasks.md#2.4
		 * @return {void}
		 */
		handleContentSearch(on) {
			objectStore.updateSearchParams({
				_page: 1,
				_content_search: on === true ? 'true' : null,
			})
			objectStore.refetchSearchCollection()
		},

		/**
		 * Apply a page change and re-run the search.
		 *
		 * @param {number} page The new page number.
		 * @spec exclude UI plumbing — pagination handler delegates to the store
		 * @return {void}
		 */
		handlePageChanged(page) {
			objectStore.updateSearchParams({ _page: page })
			objectStore.refetchSearchCollection()
		},

		/**
		 * Apply a page-size change and re-run the search.
		 *
		 * @param {number} limit The new page size.
		 * @spec exclude UI plumbing — pagination handler delegates to the store
		 * @return {void}
		 */
		handlePageSizeChanged(limit) {
			objectStore.updateSearchParams({ _page: 1, _limit: limit })
			objectStore.refetchSearchCollection()
		},

		/**
		 * Track the selected object ids.
		 *
		 * @param {Array} ids The selected ids.
		 * @spec exclude UI plumbing — selection state delegates to the store
		 * @return {void}
		 */
		handleSelect(ids) {
			objectStore.setSelectedObjects(ids)
		},

		/**
		 * The record behind a gallery card, without the cover it was given for display.
		 *
		 * @param {object} card The card.
		 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-search-page-renders-a-gallery-view-as-cards
		 * @return {object}
		 */
		recordOfCard(card) {
			return cardRecord(card)
		},

		/**
		 * Open the view-object modal for a clicked row.
		 *
		 * @param {object} row The clicked object row.
		 * @spec exclude UI plumbing — opens the view-object modal
		 * @return {void}
		 */
		handleRowClick(row) {
			objectStore.setObjectItem(row)
			navigationStore.setModal('viewObject')
		},

		/**
		 * Open the merge dialog with a row as the source.
		 *
		 * @param {object} row The object row to merge into another.
		 * @spec openspec/specs/entity-management-modals/spec.md
		 * @return {void}
		 */
		handleMergeRow(row) {
			objectStore.setObjectItem(row)
			navigationStore.setModal('mergeObject')
		},

		/**
		 * Open the copy-object dialog for a row.
		 *
		 * @param {object} row The object row to copy.
		 * @spec exclude UI plumbing — opens the copy-object dialog
		 * @return {void}
		 */
		handleCopyRow(row) {
			objectStore.setObjectItem(row)
			navigationStore.setDialog('copyObject')
		},

		/**
		 * Open the save-as-template dialog for a row.
		 *
		 * @param {object} row The object row to keep as a template.
		 * @spec openspec/specs/record-templates/spec.md#scenario-a-caseworker-saves-a-melding-as-a-template
		 * @return {void}
		 */
		handleSaveAsTemplateRow(row) {
			objectStore.setObjectItem(row)
			navigationStore.setDialog('saveRecordTemplate')
		},

		/**
		 * Open the delete-object dialog for a row.
		 *
		 * @param {object} row The object row to delete.
		 * @spec exclude UI plumbing — opens the delete-object dialog
		 * @return {void}
		 */
		handleDeleteRow(row) {
			objectStore.setObjectItem(row)
			navigationStore.setDialog('deleteObject')
		},

		/**
		 * Stage the selected rows in the store for a bulk dialog.
		 *
		 * @param {Array} ids The selected row ids.
		 * @spec exclude UI plumbing: selection state delegates to the store
		 * @return {void}
		 */
		stageSelection(ids) {
			const rows = this.normalizedObjects.filter((r) =>
				ids.includes(String(r.id)),
			)
			objectStore.setSelectedObjects(rows.map((r) => r['@self']?.id ?? r.id))
		},

		/**
		 * Open the mass-delete dialog for the selected ids.
		 *
		 * @param {Array} ids The selected row ids.
		 * @spec exclude UI plumbing — opens the mass-delete dialog
		 * @return {void}
		 */
		handleMassDelete(ids) {
			this.stageSelection(ids)
			// The list's own selection dialog handed the ids over and waits for
			// a result this page never sends (OpenRegister's dialog reports it),
			// so it stayed on screen with a spinning Delete. Close it here.
			if (this.$refs.indexPage) {
				this.$refs.indexPage.showMassDeleteDialog = false
			}
			navigationStore.setDialog('massDeleteObject')
		},

		/**
		 * Save a copy of each selected row and give the dialog its result.
		 *
		 * @param {object} payload The mass-copy event payload: ids, getName.
		 * @spec exclude UI plumbing: the page holds the rows, the dialog shows the outcome
		 * @return {Promise<void>}
		 */
		async handleMassCopy(payload) {
			const outcome = await copySelection(this, payload)
			this.$refs.indexPage?.setMassCopyResult(outcome)
			objectStore.refetchSearchCollection()
		},

		/**
		 * Export the selection, or every row the filter matches, as a bulk
		 * job that fills one CSV under Exports in the user's Files.
		 *
		 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
		 * @return {Promise<void>}
		 */
		async handleMassExport() {
			this.$refs.indexPage?.setExportResult(await runExport(this))
		},

		/**
		 * Open the mass-validate dialog for the selected ids.
		 *
		 * @param {Array} ids The selected row ids.
		 * @spec openspec/specs/entity-management-modals/spec.md
		 * @return {void}
		 */
		handleMassValidate(ids) {
			this.stageSelection(ids)
			navigationStore.setDialog('massValidateObjects')
		},

		/**
		 * Open the bulk transition dialog for the selected rows. The selection
		 * holds one schema (the job's homogeneity guard), so the first row's
		 * register and schema address it.
		 *
		 * @param {Array} ids The selected row ids.
		 * @spec openspec/changes/archive/2026-12-05-records-bulk-transition/specs/object-lifecycle/spec.md#requirement-a-bulk-job-can-move-selected-records-through-one-lifecycle-action
		 * @return {void}
		 */
		handleMassTransition(ids) {
			const rows = this.normalizedObjects.filter((r) =>
				ids.includes(String(r.id)),
			)
			const self = rows[0]?.['@self'] || {}
			if (rows.length === 0 || !self.register || !self.schema) {
				return
			}
			this.bulkTransition = {
				register: self.register,
				schema: self.schema,
				ids: rows.map((r) => String(r['@self']?.id ?? r.id)),
			}
		},

		/**
		 * Open the recompute dialog for the selected rows, addressed like the
		 * bulk transition: the first row's register and schema.
		 *
		 * @param {Array} ids The selected row ids.
		 * @spec openspec/specs/computed-fields/spec.md
		 * @return {void}
		 */
		handleMassRecompute(ids) {
			const rows = this.normalizedObjects.filter((r) =>
				ids.includes(String(r.id)),
			)
			const self = rows[0]?.['@self'] || {}
			if (rows.length === 0 || !self.register || !self.schema) {
				return
			}
			this.bulkRecompute = {
				register: self.register,
				schema: self.schema,
				ids: rows.map((r) => String(r['@self']?.id ?? r.id)),
			}
		},

		/**
		 * The bulk transition finished: reload the rows.
		 *
		 * @spec exclude UI plumbing — refetches the search after a bulk job
		 * @return {void}
		 */
		handleMassTransitionDone() {
			objectStore.refetchSearchCollection()
		},

		/**
		 * Open the migration dialog for the selected ids.
		 *
		 * @param {Array} ids The selected row ids.
		 * @spec openspec/specs/entity-management-modals/spec.md
		 * @return {void}
		 */
		handleMassMigrate(ids) {
			this.stageSelection(ids)
			navigationStore.setModal('migrationObject')
		},

		/**
		 * Fetch the kanban board for the active view (REQ-VIEW-KANBAN-02).
		 *
		 * @param {object} [params] Optional query params (`_limit`/`_offset`).
		 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
		 * @return {Promise<void>}
		 */
		async fetchKanbanBoard(params = {}) {
			if (!this.activeViewId) return
			this.kanbanLoading = true
			try {
				this.kanbanBoard = await viewsStore.fetchKanbanBoard(
					this.activeViewId,
					{ ...params, _presentation: this.sessionPresentation },
				)
			} catch (e) {
				console.error('[SearchIndex] Error fetching kanban board:', e)
			} finally {
				this.kanbanLoading = false
			}
		},

		/**
		 * Handle a column's "load more" — the backend paginates every column
		 * with the same `_limit`, so a bigger board is refetched wholesale and
		 * only the requesting column's cards are taken from it, leaving the
		 * other (already-loaded) columns' local state untouched.
		 *
		 * @param {object} payload The `load-more` event payload.
		 * @param {string|number} payload.value The column's value.
		 * @param {number} payload.offset The column's current card count.
		 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
		 * @return {Promise<void>}
		 */
		async handleKanbanLoadMore({ value, offset }) {
			if (!this.activeViewId) return
			this.loadingColumns = [...this.loadingColumns, value]
			try {
				const board = await fetchBiggerBoard(this, { value, offset })
				takeColumn(this, columnOf(board, value))
			} catch (e) {
				console.error('[SearchIndex] Error loading more kanban cards:', e)
			} finally {
				this.loadingColumns = this.loadingColumns.filter((v) => v !== value)
			}
		},

		/**
		 * Drag-to-move (REQ-VIEW-KANBAN-03): persist the card's `groupByField`
		 * through the existing guarded object PUT path — no bespoke move
		 * endpoint. On success, confirm the optimistic move; on a rejected
		 * write (RBAC or an illegal `x-openregister-lifecycle` transition) roll
		 * the card back with the server's reason.
		 *
		 * @param {object} payload The `move` event payload.
		 * @param {object} payload.object The moved card (full object, `@self` intact).
		 * @param {string} payload.groupByField The property being changed.
		 * @param {*} payload.toValue The destination column's value.
		 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-drag-changes-status-via-the-guarded-write-path-req-view-kanban-03
		 * @return {Promise<void>}
		 */
		async handleKanbanMove({ object, groupByField, toValue }) {
			const type = this.computedObjectType
			// Carry every existing field forward — saveObject's PUT is
			// full-replace semantic, so only overriding groupByField (rather
			// than sending a partial patch) is what keeps the rest of the
			// object intact.
			const updated = { ...object, [groupByField]: toValue }
			const kanbanRef = this.$refs.kanban
			const saved = await objectStore.saveObject(type, updated)
			if (saved) {
				kanbanRef?.resolveMove(object.id)
				return
			}
			const reason =
				objectStore.errors?.[type]?.message
				|| t('openregister', 'The move was rejected by the server.')
			kanbanRef?.rejectMove(object.id, reason)
		},

		/**
		 * Surface a rejected move's reason (e.g. an illegal lifecycle
		 * transition) after `CnObjectKanban` has snapped the card back.
		 *
		 * @param {object} payload The `move-rejected` event payload.
		 * @param {string} [payload.reason] The server's rejection reason.
		 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-drag-changes-status-via-the-guarded-write-path-req-view-kanban-03
		 * @return {void}
		 */
		handleKanbanMoveRejected({ reason }) {
			showError(
				reason || t('openregister', 'The move was rejected by the server.'),
			)
		},

		/**
		 * Refetch calendar objects for the newly visible range
		 * (REQ-VIEW-CAL-04), on mount and after every month navigation.
		 *
		 * @param {object} payload The `range-change` event payload.
		 * @param {string} payload.rangeStart Inclusive range start (ISO date).
		 * @param {string} payload.rangeEnd Inclusive range end (ISO date).
		 * @spec openspec/specs/saved-search-views/spec.md#requirement-calendar-plots-objects-by-a-date-field-over-a-range-req-view-cal-04
		 * @return {Promise<void>}
		 */
		async handleCalendarRangeChange({ rangeStart, rangeEnd }) {
			if (!this.activeViewId) return
			this.calendarLoading = true
			try {
				this.calendarObjects = await calendarObjectsFor(this, {
					rangeStart,
					rangeEnd,
				})
			} catch (e) {
				console.error('[SearchIndex] Error fetching calendar range:', e)
			} finally {
				this.calendarLoading = false
			}
		},
	},
}
</script>

<template>
	<NcAppContent data-page-component="SearchIndex">
		<!--
			Dispatch on the active view's presentation.viewType
			(REQ-VIEW-PRES-05): `table` (or no active view / no presentation,
			i.e. a legacy view) keeps the existing CnIndexPage list unchanged;
			`kanban`/`calendar`/`gallery` render the shared nextcloud-vue components —
			OpenRegister only wires props/events, it does not re-implement
			rendering locally.
		-->
		<ViewPresentationSwitch
			v-if="activeView"
			:view="activeView"
			:presentation="effectivePresentation || { viewType: 'table' }"
			:sessionOnly="sessionPresentation !== null"
			@session="handleSessionPresentation" />
		<CnIndexPage
			v-if="presentationType === 'table'"
			ref="indexPage"
			:documentationUrl="documentationUrl"
			:class="{
				'add-button-disabled': !hasSelectedRegisters || !hasSelectedSchemas,
			}"
			:title="pageTitle"
			:schema="normalizedSchema"
			:register="searchRegisterId"
			:objects="normalizedObjects"
			:store="objectStore"
			:objectType="computedObjectType"
			:loading="objectStore.searchLoading"
			:pagination="objectStore.searchPagination"
			rowKey="id"
			:includeColumns="
				objectStore.searchVisibleColumns
				&& objectStore.searchVisibleColumns.length
					? objectStore.searchVisibleColumns
					: null
			"
			:selectable="hasSelectedRegisters && hasSelectedSchemas"
			:selectedIds="selectedIdsForPage"
			:sortKey="headerSort.sortKey"
			:sortOrder="headerSort.sortOrder"
			:showTitle="false"
			:showMassImport="false"
			:showMassExport="hasSelectedRegisters && hasSelectedSchemas"
			:exportFormats="exportJobFormats"
			useAdvancedFormDialog
			:showEditAction="false"
			:showCopyAction="false"
			:showDeleteAction="false"
			showMassCopy
			showMassDelete
			massActionNameField="title"
			emptyText="No objects found. Select registers and schemas in the sidebar, then search."
			:personalLenses="personalLenses"
			showFollowColumn
			showUnreadRows
			searchInFiles
			:bulkEdit="bulkEdit"
			:bulkTransitions="hasSelectedRegisters && hasSelectedSchemas"
			:listQuery="bulkQuery"
			:jobsHref="jobsHref"
			@add="handleAddObject"
			@contentSearch="handleContentSearch"
			@quickFilterChange="handleLensChange"
			@refresh="handleRefresh"
			@massDelete="handleMassDelete"
			@massCopy="handleMassCopy"
			@massExport="handleMassExport"
			@rowClick="handleRowClick"
			@sort="handleSort"
			@filterChange="handleColumnFilter"
			@pageChanged="handlePageChanged"
			@pageSizeChanged="handlePageSizeChanged"
			@select="handleSelect">
			<template v-if="geoProperty !== null" #header-actions>
				<NcButton data-testid="search-open-map" @click="openMap">
					{{ t('openregister', 'Show on map') }}
				</NcButton>
			</template>
			<template
				v-for="column in inlineEditableColumns"
				:key="column"
				#[`column-${column}`]="{ row, value }">
				<EditableCell
					:row="row"
					:field="column"
					:value="value"
					:property="normalizedSchema.properties[column]"
					@open="handleRowClick"
					@saved="handleCellSaved" />
			</template>
			<template #mass-actions="{ count, selectedIds }">
				<NcActionButton
					:disabled="count === 0"
					closeAfterClick
					@click="handleMassMigrate(selectedIds)">
					<template #icon>
						<DatabaseExport :size="20" />
					</template>
					{{ t('openregister', 'Migrate') }}
				</NcActionButton>
				<NcActionButton
					:disabled="count === 0"
					closeAfterClick
					data-testid="mass-change-status"
					@click="handleMassTransition(selectedIds)">
					<template #icon>
						<SwapHorizontal :size="20" />
					</template>
					{{ t('openregister', 'Change status') }}
				</NcActionButton>
				<NcActionButton
					:disabled="count === 0"
					closeAfterClick
					data-testid="mass-recompute"
					@click="handleMassRecompute(selectedIds)">
					<template #icon>
						<Calculator :size="20" />
					</template>
					{{ t('openregister', 'Calculate') }}
				</NcActionButton>
				<NcActionButton
					:disabled="count === 0"
					closeAfterClick
					@click="handleMassValidate(selectedIds)">
					<template #icon>
						<CheckCircle :size="20" />
					</template>
					{{ t('openregister', 'Validate') }}
				</NcActionButton>
			</template>
			<template #row-actions="{ row }">
				<NcActions>
					<NcActionButton closeAfterClick @click="handleRowClick(row)">
						<template #icon>
							<Pencil :size="20" />
						</template>
						{{ t('openregister', 'Edit') }}
					</NcActionButton>
					<NcActionButton closeAfterClick @click="handleMergeRow(row)">
						<template #icon>
							<Merge :size="20" />
						</template>
						{{ t('openregister', 'Merge') }}
					</NcActionButton>
					<NcActionButton closeAfterClick @click="handleCopyRow(row)">
						<template #icon>
							<ContentCopy :size="20" />
						</template>
						{{ t('openregister', 'Copy') }}
					</NcActionButton>
					<NcActionButton
						closeAfterClick
						@click="handleSaveAsTemplateRow(row)">
						<template #icon>
							<FileDocumentPlusOutline :size="20" />
						</template>
						{{ t('openregister', 'Save as template') }}
					</NcActionButton>
					<NcActionButton closeAfterClick @click="handleDeleteRow(row)">
						<template #icon>
							<TrashCanOutline :size="20" />
						</template>
						{{ t('openregister', 'Delete') }}
					</NcActionButton>
				</NcActions>
			</template>
		</CnIndexPage>

		<div
			v-else-if="presentationType === 'map'"
			class="search-map"
			data-testid="search-map">
			<div class="search-map__toolbar">
				<NcButton data-testid="search-close-map" @click="closeMap">
					{{ t('openregister', 'Table') }}
				</NcButton>
			</div>
			<p v-if="mapError" class="search-map__error" role="alert">
				{{ mapError }}
			</p>
			<MapView
				:objects="mapObjects"
				:geoProperty="geoProperty"
				drawable
				@area="handleMapArea"
				@areaCleared="handleMapAreaCleared"
				@objectClick="handleRowClick" />
		</div>

		<CnObjectKanban
			v-else-if="presentationType === 'kanban'"
			:key="`kanban-${activeViewId}`"
			ref="kanban"
			:columns="normalizedKanbanColumns"
			:groupByField="kanbanConfig.groupByField"
			:columnOrder="kanbanConfig.columnOrder || null"
			:cardFields="kanbanConfig.cardFields || []"
			:schema="normalizedSchema"
			:loading="kanbanLoading"
			:loadingColumns="loadingColumns"
			rowKey="id"
			@move="handleKanbanMove"
			@moveRejected="handleKanbanMoveRejected"
			@loadMore="handleKanbanLoadMore"
			@cardClick="handleRowClick" />

		<CnObjectCalendar
			v-else-if="presentationType === 'calendar'"
			:key="`calendar-${activeViewId}`"
			ref="calendar"
			:objects="normalizedCalendarObjects"
			:dateField="calendarConfig.dateField"
			:endDateField="calendarConfig.endDateField || null"
			:loading="calendarLoading"
			rowKey="id"
			@rangeChange="handleCalendarRangeChange"
			@objectClick="handleRowClick" />

		<RecordsTreeView
			v-else-if="presentationType === 'tree'"
			:key="`tree-${activeViewId}`"
			:register="treeRegister"
			:schema="normalizedSchema"
			:config="treeConfig"
			:viewKey="String(activeViewId || '')"
			@open="handleRowClick" />

		<div
			v-else-if="presentationType === 'gallery'"
			:key="`gallery-${activeViewId}`"
			class="search-gallery"
			:class="galleryClass">
			<CnCardGrid
				:objects="galleryObjects"
				:schema="galleryCardSchema"
				:cardFields="galleryFields"
				:loading="objectStore.searchLoading"
				rowKey="id"
				@click="(card) => handleRowClick(recordOfCard(card))">
				<template #card-actions="{ object }">
					<NcActions>
						<NcActionButton
							closeAfterClick
							@click="handleRowClick(recordOfCard(object))">
							<template #icon>
								<Pencil :size="20" />
							</template>
							{{ t('openregister', 'Edit') }}
						</NcActionButton>
						<NcActionButton
							closeAfterClick
							@click="handleMergeRow(recordOfCard(object))">
							<template #icon>
								<Merge :size="20" />
							</template>
							{{ t('openregister', 'Merge') }}
						</NcActionButton>
						<NcActionButton
							closeAfterClick
							@click="handleCopyRow(recordOfCard(object))">
							<template #icon>
								<ContentCopy :size="20" />
							</template>
							{{ t('openregister', 'Copy') }}
						</NcActionButton>
						<NcActionButton
							closeAfterClick
							@click="handleSaveAsTemplateRow(recordOfCard(object))">
							<template #icon>
								<FileDocumentPlusOutline :size="20" />
							</template>
							{{ t('openregister', 'Save as template') }}
						</NcActionButton>
						<NcActionButton
							closeAfterClick
							@click="handleDeleteRow(recordOfCard(object))">
							<template #icon>
								<TrashCanOutline :size="20" />
							</template>
							{{ t('openregister', 'Delete') }}
						</NcActionButton>
					</NcActions>
				</template>
			</CnCardGrid>
			<CnPagination
				v-if="
					objectStore.searchPagination
					&& objectStore.searchPagination.pages > 1
				"
				:currentPage="objectStore.searchPagination.page || 1"
				:totalPages="objectStore.searchPagination.pages || 1"
				:totalItems="objectStore.searchPagination.total || 0"
				:currentPageSize="objectStore.searchPagination.limit || 20"
				@pageChanged="handlePageChanged"
				@pageSizeChanged="handlePageSizeChanged" />
		</div>
		<BulkTransitionDialog
			v-if="bulkTransition !== null"
			:register="bulkTransition.register"
			:schema="bulkTransition.schema"
			:ids="bulkTransition.ids"
			@done="handleMassTransitionDone"
			@close="bulkTransition = null" />
		<BulkRecomputeDialog
			v-if="bulkRecompute !== null"
			:register="bulkRecompute.register"
			:schema="bulkRecompute.schema"
			:ids="bulkRecompute.ids"
			@done="handleMassTransitionDone"
			@close="bulkRecompute = null" />
	</NcAppContent>
</template>

<style scoped>
.search-map {
	padding: calc(var(--default-grid-baseline) * 4);
}

.search-map__toolbar {
	display: flex;
	justify-content: flex-end;
	margin-block-end: calc(var(--default-grid-baseline) * 2);
}

.search-map__error {
	color: var(--color-error-text);
}

/* The view's card size sets the grid's column width (records-gallery-view). */
.search-gallery--small {
	--cn-card-grid-min: 160px;
}

.search-gallery--small :deep(.cn-card-grid__grid) {
	grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
}

.search-gallery--medium {
	--cn-card-grid-min: 240px;
}

.search-gallery--medium :deep(.cn-card-grid__grid) {
	grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
}

.search-gallery--large {
	--cn-card-grid-min: 360px;
}

.search-gallery--large :deep(.cn-card-grid__grid) {
	grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
}

.add-button-disabled :deep(.cn-actions-bar .button-vue--vue-primary) {
	opacity: 0.5;
	cursor: not-allowed;
	pointer-events: none;
}
</style>
