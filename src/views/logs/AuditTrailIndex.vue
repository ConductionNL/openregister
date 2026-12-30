<script setup>
import { translate as t } from '@nextcloud/l10n'
import formatBytes from '../../services/formatBytes.js'
import { auditTrailStore, navigationStore } from '../../store/store.js'
</script>

<template>
	<NcAppContent>
		<!-- eslint-disable @nextcloud/no-deprecated-library-props -- NcRadioGroup migration is a separate change -->
		<CnIndexPage
			:documentationUrl="documentationUrl"
			:title="t('openregister', 'Audit trails')"
			:description="
				t(
					'openregister',
					'View and analyze system audit trails with advanced filtering capabilities',
				)
			"
			:showTitle="true"
			:objects="paginatedAuditTrails"
			:columns="tableColumns"
			:pagination="paginationData"
			:loading="auditTrailStore.auditTrailLoading"
			viewMode="table"
			:availableViewModes="['table']"
			:showViewToggle="false"
			:selectable="false"
			:showAdd="false"
			:showFormDialog="false"
			:showViewAction="false"
			:showEditAction="false"
			:showCopyAction="false"
			:showDeleteAction="false"
			:showMassImport="false"
			:showMassExport="false"
			:showMassCopy="false"
			:showMassDelete="false"
			rowKey="id"
			:rowClass="getRowClass"
			:refreshing="isRefreshing"
			:sortKey="sortKey"
			:sortOrder="sortOrder"
			@refresh="handleRefresh"
			@sort="onSort"
			@pageChanged="onPageChanged"
			@pageSizeChanged="onPageSizeChanged">
			<!-- REQ-HSA-011: record history by default; the administrative
			     changes (schemas, registers, organisations, settings) on request. -->
			<template #below-header>
				<div
					class="audit-category-switch"
					role="radiogroup"
					:aria-label="t('openregister', 'Which changes to show')">
					<NcCheckboxRadioSwitch
						:modelValue="auditTrailStore.auditTrailCategory"
						:buttonVariant="true"
						value="domain"
						name="audit_category_radio"
						type="radio"
						buttonVariantGrouped="horizontal"
						data-testid="audit-category-domain"
						@update:modelValue="setCategory">
						{{ t('openregister', 'Record history') }}
					</NcCheckboxRadioSwitch>
					<NcCheckboxRadioSwitch
						:modelValue="auditTrailStore.auditTrailCategory"
						:buttonVariant="true"
						value="administrative"
						name="audit_category_radio"
						type="radio"
						buttonVariantGrouped="horizontal"
						data-testid="audit-category-administrative"
						@update:modelValue="setCategory">
						{{ t('openregister', 'Administrative changes') }}
					</NcCheckboxRadioSwitch>
					<NcCheckboxRadioSwitch
						:modelValue="auditTrailStore.auditTrailCategory"
						:buttonVariant="true"
						value="settings"
						name="audit_category_radio"
						type="radio"
						buttonVariantGrouped="horizontal"
						data-testid="audit-category-settings"
						@update:modelValue="setCategory">
						{{ t('openregister', 'Settings changes') }}
					</NcCheckboxRadioSwitch>
				</div>
			</template>

			<!-- Export covers the current filter set rather than the row selection,
			     so it stays a custom entry instead of the built-in mass export. -->
			<template #action-items>
				<NcActionButton closeAfterClick @click="exportAuditTrails">
					<template #icon>
						<Download :size="20" />
					</template>
					{{ t('openregister', 'Export') }}
				</NcActionButton>
			</template>

			<template #column-action="{ row }">
				<CnStatusBadge
					:label="
						row.action
							? row.action.toUpperCase()
							: t('openregister', 'NO ACTION')
					"
					:colorMap="actionColorMap"
					solid>
					<template #icon>
						<Plus v-if="row.action === 'create'" :size="16" />
						<Pencil v-else-if="row.action === 'update'" :size="16" />
						<Delete v-else-if="row.action === 'delete'" :size="16" />
						<Eye
							v-else-if="
								row.action === 'read'
								|| row.action === 'property.revealed'
							"
							:size="16" />
					</template>
				</CnStatusBadge>
			</template>

			<template #column-created="{ row }">
				<NcDateTime
					:timestamp="new Date(row.occurredAt || row.created)"
					:ignoreSeconds="false" />
				<span v-if="row.occurredAt" class="audit-imported">{{
					t('openregister', 'Imported')
				}}</span>
			</template>

			<template #column-object="{ row }">
				{{ row.object || '-' }}
			</template>

			<template #column-register="{ row }">
				{{ row.register || '-' }}
			</template>

			<template #column-userName="{ row }">
				{{ row.userName || row.user || '-' }}
			</template>

			<template #column-schema="{ row }">
				{{ row.schema || '-' }}
			</template>

			<template #column-setting="{ row }">
				{{ settingOf(row) }}
			</template>

			<template #column-diff="{ row }">
				<span class="audit-settings-diff">{{ settingDiffOf(row) }}</span>
			</template>

			<template #column-size="{ row }">
				{{ formatBytes(row.size) }}
			</template>

			<template #row-actions="{ row }">
				<ActionMenu :actions="auditTrailActions(row)" />
			</template>

			<template #empty>
				<NcEmptyContent
					:name="t('openregister', 'No audit trail entries found')"
					:description="
						t(
							'openregister',
							'There are no audit trail entries matching your current filters.',
						)
					">
					<template #icon>
						<TextBoxOutline />
					</template>
				</NcEmptyContent>
			</template>
		</CnIndexPage>
	</NcAppContent>
</template>

<script>
import { CnIndexPage, CnStatusBadge } from '@conduction/nextcloud-vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
/**
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
 */
import {
	NcActionButton,
	NcAppContent,
	NcCheckboxRadioSwitch,
	NcDateTime,
	NcEmptyContent,
} from '@nextcloud/vue'
import Check from 'vue-material-design-icons/Check.vue'
import CompareHorizontal from 'vue-material-design-icons/CompareHorizontal.vue'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import Download from 'vue-material-design-icons/Download.vue'
import Eye from 'vue-material-design-icons/Eye.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import TextBoxOutline from 'vue-material-design-icons/TextBoxOutline.vue'
import ActionMenu from '../../components/shared/ActionMenu.vue'
import eventBus from '../../eventBus.js'
import { AUDIT_SORT_FIELDS, headerSortOf } from '../../services/listSort.js'
import { storePaging } from '../storePaging.js'
import { recountOnChange } from './recountOnChange.js'

/**
 * The action column, sortable at a fixed width.
 *
 * @return {object} The column
 */
function actionColumn() {
	return {
		key: 'action',
		label: t('openregister', 'Action'),
		width: '100px',
		sortable: true,
	}
}

/**
 * The timestamp column, sortable at a fixed width.
 *
 * @return {object} The column
 */
function timestampColumn() {
	return {
		key: 'created',
		label: t('openregister', 'Timestamp'),
		width: '180px',
		sortable: true,
	}
}

/**
 * A sortable column whose cells are cut to the column width.
 *
 * @param {string} key The row field
 * @param {string} label The header
 * @return {object} The column
 */
function constrainedColumn(key, label) {
	return {
		key,
		label,
		class: 'cn-table-col--constrained',
		sortable: true,
	}
}

/**
 * The export query: the requested format and inclusions, then every
 * active audit trail filter.
 *
 * @param {object} options The export options
 * @return {URLSearchParams} The query
 */
function exportParamsOf(options) {
	const params = new URLSearchParams()
	params.append('format', options.format || 'csv')
	params.append('includeChanges', options.includeChanges || false)
	params.append('includeMetadata', options.includeMetadata || false)

	const filters = activeAuditFilters()
	if (filters) {
		appendSetFilters(params, filters)
	}
	return params
}

/**
 * The filters the list shows now. The state field is auditTrailFilters —
 * reading `filters` silently dropped every active filter, including the
 * dateFrom/dateTo range the compliance export requires. The list's own
 * filters carry the category too, so the file holds the rows on screen.
 *
 * @return {object|undefined} The active filters
 */
function activeAuditFilters() {
	return auditTrailStore.listFilters
		? auditTrailStore.listFilters()
		: auditTrailStore.auditTrailFilters
}

/**
 * Add every filter that holds a value to a query.
 *
 * @param {URLSearchParams} params The query
 * @param {object} filters The filters
 * @return {void}
 */
function appendSetFilters(params, filters) {
	Object.entries(filters).forEach(([key, value]) => {
		if (value !== null && value !== undefined && value !== '') {
			params.append(key, value)
		}
	})
}

/**
 * Ask the server for an export of the filtered audit trails.
 *
 * @param {object} options The export options
 * @return {Promise<object>} The exported file: content, contentType and filename
 * @throws {Error} The server's reason, or 'Export failed', when it exports nothing
 */
async function fetchExport(options) {
	// Make the API request
	const response = await fetch(
		`/index.php/apps/openregister/api/v1/audit-trails/export?${exportParamsOf(options).toString()}`,
	)
	const result = await response.json()

	if (!(result.success && result.data)) {
		throw new Error(result.error || 'Export failed')
	}
	return result.data
}

/**
 * Let the browser save an exported file.
 *
 * @param {object} data The export: content, contentType and filename
 * @return {void}
 */
function downloadExport(data) {
	// Create and trigger download
	const blob = new Blob([data.content], {
		type: data.contentType,
	})
	const url = window.URL.createObjectURL(blob)
	const a = document.createElement('a')
	a.href = url
	a.download = data.filename
	document.body.appendChild(a)
	a.click()
	window.URL.revokeObjectURL(url)
	document.body.removeChild(a)
}

/**
 * A settings value as the page shows it: text as it is, anything else as JSON,
 * and an absent value (a key introduced or removed) as `not set`.
 *
 * @param {string|number|boolean|object|null} value The stored value; a secret arrives already masked
 * @return {string} The value
 */
function settingValueText(value) {
	if (value === null || value === undefined) {
		return t('openregister', 'not set')
	}
	return typeof value === 'string' ? value : JSON.stringify(value)
}

/**
 * The settings change a row records, or null for any other row.
 *
 * @param {object} row The audit trail row
 * @return {object|null} Its `changed` block
 */
function settingsChangeOf(row) {
	if (!isSettingsRow(row)) {
		return null
	}
	return row.changed && typeof row.changed === 'object' ? row.changed : null
}

/**
 * Whether a row records a settings change.
 *
 * @param {object} row The audit trail row
 * @return {boolean} Whether its action is a `settings.` action
 */
function isSettingsRow(row) {
	return (
		Boolean(row)
		&& typeof row.action === 'string'
		&& row.action.startsWith('settings.')
	)
}

/**
 * The columns of the settings category: what changed, how and by whom.
 *
 * @return {Array<object>} The columns
 */
function settingsColumns() {
	return [
		actionColumn(),
		timestampColumn(),
		constrainedColumn('setting', t('openregister', 'Setting')),
		{ key: 'diff', label: t('openregister', 'Change') },
		constrainedColumn('userName', t('openregister', 'User')),
	]
}

/**
 * The columns of every other category: the object and where it lives.
 *
 * @return {Array<object>} The columns
 */
function objectColumns() {
	return [
		actionColumn(),
		timestampColumn(),
		constrainedColumn('object', t('openregister', 'Object ID')),
		constrainedColumn('register', t('openregister', 'Register ID')),
		constrainedColumn('userName', t('openregister', 'User')),
		constrainedColumn('schema', t('openregister', 'Schema ID')),
		{ key: 'size', label: t('openregister', 'Size'), width: '100px' },
	]
}

/**
 * The view-details entry of a row's action menu.
 *
 * @param {() => void} run The handler
 * @return {object} The ActionMenu entry
 */
function viewDetailsAction(run) {
	return { label: t('openregister', 'View details'), icon: Eye, run }
}

/**
 * The view-changes entry of a row's action menu.
 *
 * @param {() => void} run The handler
 * @param {boolean} hidden Whether the row records no change
 * @return {object} The ActionMenu entry
 */
function viewChangesAction(run, hidden) {
	return {
		label: t('openregister', 'View changes'),
		icon: CompareHorizontal,
		run,
		hidden,
	}
}

/**
 * The copy entry of a row's action menu.
 *
 * @param {boolean} copied Whether the row was just copied
 * @param {() => void} run The copy handler
 * @return {object} The ActionMenu entry
 */
function copyAction(copied, run) {
	return {
		label: copied
			? t('openregister', 'Copied!')
			: t('openregister', 'Copy data'),

		icon: copied ? Check : ContentCopy,
		iconClass: copied ? 'copySuccessIcon' : undefined,
		run,
	}
}

/**
 * Put a value on the clipboard as indented JSON, through the clipboard API
 * or, where that fails, a hidden textarea.
 *
 * @param {object} value The value to copy
 * @return {Promise<boolean>} Whether either way copied it
 */
async function copyJson(value) {
	try {
		await navigator.clipboard.writeText(JSON.stringify(value, null, 2))
		return true
	} catch (error) {
		console.error('Error copying to clipboard:', error)
		// Fallback for older browsers or when clipboard API is not available
		return copyJsonViaTextArea(value)
	}
}

/**
 * The fallback copy: select the JSON in a hidden textarea and copy it.
 *
 * @param {object} value The value to copy
 * @return {boolean} Whether it was copied
 */
function copyJsonViaTextArea(value) {
	try {
		const textArea = document.createElement('textarea')
		textArea.value = JSON.stringify(value, null, 2)
		document.body.appendChild(textArea)
		textArea.select()
		document.execCommand('copy')
		document.body.removeChild(textArea)
		return true
	} catch (fallbackError) {
		console.error('Fallback copy failed:', fallbackError)
		return false
	}
}

/**
 * The sort a table header asks for: its key, or null, and the direction.
 *
 * @param {{key: string, order: string}|null} payload The header and direction
 * @return {{key: string|null, order: string}} The sort
 */
function sortOf(payload) {
	return {
		key: payload && payload.key ? payload.key : null,
		order: payload && payload.order === 'desc' ? 'desc' : 'asc',
	}
}

/**
 * The store's sort for a column: the API field name and the direction, or
 * no sort for a column the API cannot sort on.
 *
 * @param {string|null} key The column key
 * @param {string} order The direction, `asc` or `desc`
 * @return {object} The sort
 */
function sortQueryOf(key, order) {
	const field = AUDIT_SORT_FIELDS[key]
	return field ? { [field]: order.toUpperCase() } : {}
}

/**
 * Whether an audit trail row records any change.
 *
 * @param {object} auditTrail The audit trail row
 * @return {boolean} Whether its `changed` block holds anything
 */
function hasAnyChange(auditTrail) {
	const changed = auditTrail ? auditTrail.changed : null
	if (!changed) return false
	if (Array.isArray(changed)) return changed.length > 0
	return typeof changed === 'object' && Object.keys(changed).length > 0
}

export default {
	name: 'AuditTrailIndex',
	components: {
		ActionMenu,
		NcAppContent,
		NcEmptyContent,
		NcActionButton,
		NcCheckboxRadioSwitch,
		NcDateTime,
		CnIndexPage,
		CnStatusBadge,
		TextBoxOutline,
		Download,
		Delete,
		Eye,
		Plus,
		Pencil,
	},

	mixins: [
		storePaging({
			fetch: (options) => auditTrailStore.fetchAuditTrails(options),
			limit: () => auditTrailStore.auditTrailPagination.limit,
			selection: 'selectedAuditTrails',
		}),
	],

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
			...headerSortOf(auditTrailStore.auditTrailSort),
			copyStates: {}, // Track copy state for each audit trail
			selectedAuditTrails: [],
			isRefreshing: false,
			// Keys are matched case-insensitively against the badge label, so
			// namespaced actions (file.renamed, referential_integrity.*) fall
			// through to the neutral 'default' variant; a reveal reads like a read.
			actionColorMap: {
				create: 'success',
				update: 'warning',
				delete: 'error',
				read: 'info',
				'property.revealed': 'info',
			},
		}
	},

	computed: {
		/**
		 * Column definitions for the audit trail table.
		 *
		 * @spec exclude UI plumbing — static table column list for display.
		 * @return {Array<object>}
		 */
		tableColumns() {
			return auditTrailStore.auditTrailCategory === 'settings'
				? settingsColumns()
				: objectColumns()
		},

		/**
		 * Pagination state for CnIndexPage. The API paginates server-side, so the
		 * store values are passed straight through without slicing.
		 *
		 * @spec exclude UI plumbing — derived pagination view state.
		 * @return {object}
		 */
		paginationData() {
			const pagination = auditTrailStore.auditTrailPagination
			return {
				page: pagination.page || 1,
				pages: pagination.pages || 1,
				total: pagination.total || 0,
				limit: pagination.limit || 50,
			}
		},

		/**
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		paginatedAuditTrails() {
			// Ensure we always return a clean array
			try {
				return Array.isArray(auditTrailStore.auditTrailList)
					? auditTrailStore.auditTrailList
					: []
			} catch (error) {
				console.error('Error accessing auditTrailList:', error)
				return []
			}
		},
	},

	watch: {
		/**
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		paginatedAuditTrails: recountOnChange,
	},

	/**
	 * Lifecycle hook: load audit trails and subscribe to sidebar events on mount.
	 *
	 * @spec exclude UI plumbing — view-mount data fetch and event wiring
	 * @return {void}
	 */
	mounted() {
		// Initialize with safe defaults
		try {
			this.loadAuditTrails()
		} catch (error) {
			console.error('Error in mounted loadAuditTrails:', error)
		}

		// Listen for filter changes from sidebar
		eventBus.on('audit-trail-filters-changed', this.handleFiltersChanged)
		eventBus.on('audit-trail-export', this.handleExport)
		eventBus.on('audit-trail-refresh', this.refreshAuditTrails)

		// Emit counts to sidebar with delay to ensure store is ready
		this.$nextTick(() => {
			this.updateCounts()
		})
	},

	/**
	 * Lifecycle hook: unsubscribe from sidebar events before teardown.
	 *
	 * @spec exclude UI plumbing — event-listener teardown
	 * @return {void}
	 */
	beforeUnmount() {
		eventBus.off('audit-trail-filters-changed')
		eventBus.off('audit-trail-export')
		eventBus.off('audit-trail-refresh')
	},

	methods: {
		/**
		 * The row menu of an audit trail.
		 *
		 * @spec exclude Client-side menu composition.
		 * @param {object} row The audit trail
		 * @return {Array<object>} The ActionMenu entries
		 */
		auditTrailActions(row) {
			return [
				viewDetailsAction(() => this.viewDetails(row)),
				viewChangesAction(
					() => this.viewChanges(row),
					!this.hasChanges(row),
				),
				copyAction(this.copyStates[row.id], () => this.copyData(row)),
			]
		},

		/**
		 * Load audit trails from API
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 * @spec openspec/specs/enhanced-audit-trail/spec.md
		 */
		async loadAuditTrails() {
			try {
				await auditTrailStore.refreshAuditTrailList()
			} catch (error) {
				console.error('Error loading audit trails:', error)
				showError(t('openregister', 'Error loading audit trails'))
			}
		},

		/**
		 * The setting a settings row names: the app and the key, or the app
		 * alone for an import.
		 *
		 * @param {object} row The audit trail row
		 * @return {string} The setting, or '-' for any other row
		 *
		 * @spec openspec/specs/apphost-settings-plane/spec.md
		 */
		settingOf(row) {
			const change = settingsChangeOf(row)
			if (change === null) {
				return '-'
			}
			return change.key
				? `${change.app} ${change.key}`
				: String(change.app || '-')
		},

		/**
		 * What a settings row changed: old and new value, or for an import how
		 * many stored keys it overwrote.
		 *
		 * @param {object} row The audit trail row
		 * @return {string} The change, or '-' for any other row
		 *
		 * @spec openspec/specs/apphost-settings-plane/spec.md
		 */
		settingDiffOf(row) {
			const change = settingsChangeOf(row)
			if (change === null) {
				return '-'
			}
			if (row.action === 'settings.imported') {
				return t('openregister', 'Import, keys overwritten: {count}', {
					count: change.keysOverwritten ?? 0,
				})
			}
			return `${settingValueText(change.old)} → ${settingValueText(change.new)}`
		},

		/**
		 * Switch between the record history and the administrative changes,
		 * from the first page, with nothing selected.
		 *
		 * @param {string} category - `domain` or `administrative`
		 * @return {void}
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md
		 */
		setCategory(category) {
			auditTrailStore.setAuditTrailCategory(category)
			auditTrailStore.setAuditTrailPagination({
				...auditTrailStore.auditTrailPagination,
				page: 1,
			})
			this.selectedAuditTrails = []
			this.loadAuditTrails()
		},

		/**
		 * Handle filter changes from sidebar
		 *
		 * @param {object} filters - Filter object from sidebar
		 * @return {void}
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 * @spec openspec/specs/enhanced-audit-trail/spec.md
		 */
		handleFiltersChanged(filters) {
			auditTrailStore.setAuditTrailFilters(filters)
			// Refresh with new filters
			this.loadAuditTrails()
		},

		/**
		 * Handle export request from sidebar
		 *
		 * @param {object} options - Export options from sidebar
		 * @return {void}
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 * @spec openspec/specs/enhanced-audit-trail/spec.md
		 */
		handleExport(options) {
			this.exportFilteredAuditTrails(options)
		},

		/**
		 * Reload the audit trail list from the store, driving the refresh spinner.
		 *
		 * @spec exclude UI plumbing — refresh button delegates to the store.
		 * @return {Promise<void>}
		 */
		async handleRefresh() {
			this.isRefreshing = true
			try {
				await this.loadAuditTrails()
			} finally {
				this.isRefreshing = false
			}
		},

		/**
		 * Compute the CSS row class carrying the side accent. Keyed on the badge
		 * variant rather than the action name so the accent always matches the
		 * Action badge, and so dotted actions (file.renamed,
		 * referential_integrity.*) can't produce a two-token class name.
		 *
		 * @spec exclude UI plumbing — derived row-styling helper.
		 * @param {object} auditTrail - audit trail row
		 * @return {string}
		 */
		getRowClass(auditTrail) {
			const variant =
				this.actionColorMap[String(auditTrail.action || '').toLowerCase()]
			return variant ? `auditTrailRow--${variant}` : ''
		},

		/**
		 * View detailed information for an audit trail entry
		 *
		 * @param {object} auditTrail - Audit trail entry to view
		 * @return {void}
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		viewDetails(auditTrail) {
			// Set the audit trail item in the store
			auditTrailStore.setAuditTrailItem(auditTrail)
			// Open the details modal
			navigationStore.setDialog('auditTrailDetails')
		},

		/**
		 * View changes information for an audit trail entry
		 *
		 * @param {object} auditTrail - Audit trail entry with changes
		 * @return {void}
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		viewChanges(auditTrail) {
			// Set the audit trail item and open the specialized changes modal
			auditTrailStore.setAuditTrailItem(auditTrail)
			navigationStore.setDialog('auditTrailChanges')
		},

		/**
		 * Copy audit trail data to clipboard
		 *
		 * @param {object} auditTrail - Audit trail entry to copy
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		async copyData(auditTrail) {
			if (await copyJson(auditTrail)) {
				this.markCopied(auditTrail)
				return
			}
			showError(t('openregister', 'Failed to copy data to clipboard'))
		},

		/**
		 * Show a successful copy: flag the row's copy icon, tell the user, and
		 * clear the flag again after 2 seconds.
		 *
		 * @param {object} auditTrail The audit trail that was copied
		 * @return {void}
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		markCopied(auditTrail) {
			this.copyStates[auditTrail.id] = true

			showSuccess(t('openregister', 'Audit trail data copied to clipboard'))

			setTimeout(() => {
				this.copyStates[auditTrail.id] = false
			}, 2000)
		},

		/**
		 * Export audit trails with current filters
		 *
		 * @return {void}
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 * @spec openspec/specs/enhanced-audit-trail/spec.md
		 */
		exportAuditTrails() {
			this.exportFilteredAuditTrails({ format: 'csv', includeChanges: true })
		},

		/**
		 * Export filtered audit trails with specified options
		 *
		 * @param {object} options - Export options
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 * @spec openspec/specs/enhanced-audit-trail/spec.md
		 */
		async exportFilteredAuditTrails(options) {
			try {
				downloadExport(await fetchExport(options))
				showSuccess(t('openregister', 'Export completed successfully'))
			} catch (error) {
				console.error('Error exporting audit trails:', error)
				showError(
					t('openregister', 'Export failed: {error}', {
						error: error.message,
					}),
				)
			}
		},

		/**
		 * Refresh audit trails list
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		async refreshAuditTrails() {
			await this.loadAuditTrails()
		},

		/**
		 * Update counts for sidebar
		 *
		 * @return {void}
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		updateCounts() {
			try {
				const count = Array.isArray(auditTrailStore.auditTrailList)
					? auditTrailStore.auditTrailList.length
					: 0
				eventBus.emit('audit-trail-filtered-count', count)
			} catch (error) {
				console.error('Error updating counts:', error)
				eventBus.emit('audit-trail-filtered-count', 0)
			}
		},

		/**
		 * Sort by a header: the server sorts, because the list is paged there.
		 *
		 * The table's column keys are the API's names; the audit trail mapper
		 * sorts by column names, so `userName` asks for `user_name`.
		 *
		 * @param {{key: string, order: string}} payload The header and direction.
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md
		 */
		async onSort(payload) {
			const { key, order } = sortOf(payload)
			this.sortKey = key
			this.sortOrder = order
			auditTrailStore.setAuditTrailSort(sortQueryOf(key, order))
			try {
				await auditTrailStore.fetchAuditTrails({
					page: 1,
					limit: auditTrailStore.auditTrailPagination.limit,
				})
			} catch {
				showError(t('openregister', 'Error loading audit trails'))
			}
		},

		/**
		 * Check if audit trail has changes
		 *
		 * @param {object} auditTrail - The audit trail item
		 * @return {boolean} Whether the audit trail has changes
		 *
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		hasChanges(auditTrail) {
			try {
				return hasAnyChange(auditTrail)
			} catch (error) {
				console.error('Error checking changes:', error)
				return false
			}
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/views.scss' as *;

.audit-imported {
	margin-inline-start: 6px;
	padding: 0 6px;
	border-radius: var(--border-radius-pill);
	background-color: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
	font-size: 0.85em;
}

.audit-category-switch {
	display: flex;
	gap: 0;
	margin-block: 8px;
}

.audit-settings-diff {
	overflow-wrap: anywhere;
	white-space: pre-wrap;
}

/* Row accent, keyed on the CnStatusBadge variant that getRowClass resolves from
   actionColorMap — so the accent colour is always the Action badge's colour.

   Drawn with an inset box-shadow, never border-left: a border adds layout width
   and shifts the row's cell content sideways, while box-shadow paints inside the
   box.

   Skipped on a selected row so the library's .cn-table-row--selected accent
   wins — scoping adds a [data-v-*] attribute, which would otherwise outweigh
   the library's single-class rule. */
:deep(.auditTrailRow--success:not(.cn-table-row--selected)) {
	box-shadow: inset 3px 0 0 0 var(--color-success);
}

:deep(.auditTrailRow--warning:not(.cn-table-row--selected)) {
	box-shadow: inset 3px 0 0 0 var(--color-warning);
}

:deep(.auditTrailRow--error:not(.cn-table-row--selected)) {
	box-shadow: inset 3px 0 0 0 var(--color-error);
}

:deep(.auditTrailRow--info:not(.cn-table-row--selected)) {
	box-shadow: inset 3px 0 0 0 var(--color-info);
}

.copySuccessIcon {
	color: var(--color-success) !important;
}

:deep(.copySuccessIcon) {
	animation: copySuccess 0.3s ease-in-out;
}

@media (prefers-reduced-motion: reduce) {
	:deep(.copySuccessIcon) {
		animation: none;
	}
}

@include keyframes-copy-success-rules;
</style>
