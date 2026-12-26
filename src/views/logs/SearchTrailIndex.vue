<script setup>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import formatBytes from '../../services/formatBytes.js'
import { navigationStore, searchTrailStore } from '../../store/store.js'
</script>

<template>
	<NcAppContent>
		<div class="viewContainer">
			<!-- Header -->
			<div class="viewHeader">
				<h1 class="viewHeaderTitleIndented">
					{{ t('openregister', 'Search trails') }}
				</h1>
				<p>
					{{
						t(
							'openregister',
							'View and analyze search trail logs with advanced filtering and analytics capabilities',
						)
					}}
				</p>
			</div>

			<!-- Actions Bar -->
			<ListActionsBar
				:summary="
					t(
						'openregister',
						'Showing {showing} of {total} search trail entries',
						{
							showing: paginatedSearchTrails.length,
							total: searchTrailStore.searchTrailPagination.total || 0,
						},
					)
				"
				:selectedCount="selectedSearchTrails.length"
				:actions="headerActions">
				<template #info>
					<span v-if="hasActiveFilters" class="viewIndicator">
						({{ t('openregister', 'Filtered') }})
					</span>
				</template>
			</ListActionsBar>

			<!-- Search Trails Table -->
			<div v-if="searchTrailStore.searchTrailLoading" class="viewLoading">
				<NcLoadingIcon :size="64" />
				<p>{{ t('openregister', 'Loading search trails...') }}</p>
			</div>

			<NcEmptyContent
				v-else-if="!searchTrailStore.searchTrailList.length"
				:name="t('openregister', 'No search trail entries found')"
				:description="
					t(
						'openregister',
						'There are no search trail entries matching your current filters.',
					)
				">
				<template #icon>
					<MagnifyPlus />
				</template>
			</NcEmptyContent>

			<div v-else class="viewTableContainer">
				<table class="viewTable searchTrailsTable">
					<thead>
						<tr>
							<th class="tableColumnCheckbox">
								<NcCheckboxRadioSwitch
									:modelValue="allSelected"
									:indeterminate="someSelected"
									:aria-label="t('openregister', 'Select all')"
									@update:modelValue="toggleSelectAll" />
							</th>
							<th scope="col" class="searchTermColumn">
								{{ t('openregister', 'Search term') }}
							</th>
							<th scope="col" class="timestampColumn">
								{{ t('openregister', 'Timestamp') }}
							</th>
							<th scope="col" class="tableColumnConstrained">
								{{ t('openregister', 'Register') }}
							</th>
							<th scope="col" class="tableColumnConstrained">
								{{ t('openregister', 'Schema') }}
							</th>
							<th scope="col" class="tableColumnConstrained">
								{{ t('openregister', 'User') }}
							</th>
							<th scope="col" class="tableColumnConstrained">
								{{ t('openregister', 'Results') }}
							</th>
							<th scope="col" class="tableColumnConstrained">
								{{ t('openregister', 'Execution time') }}
							</th>
							<th scope="col" class="tableColumnActions">
								{{ t('openregister', 'Actions') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="searchTrail in paginatedSearchTrails"
							:key="searchTrail.id"
							class="viewTableRow searchTrailRow"
							:class="{
								success: searchTrail.totalResults > 0,
								failed: searchTrail.totalResults === 0,
							}">
							<td class="tableColumnCheckbox">
								<NcCheckboxRadioSwitch
									:modelValue="
										selectedSearchTrails.includes(searchTrail.id)
									"
									:aria-labelledby="`search-trail-row-term-${searchTrail.id}`"
									@update:modelValue="
										(checked) =>
											toggleSearchTrailSelection(
												searchTrail.id,
												checked,
											)
									" />
							</td>
							<td
								:id="`search-trail-row-term-${searchTrail.id}`"
								class="searchTermColumn">
								<span class="searchTermText">{{
									searchTrail.searchTerm || '-'
								}}</span>
								<span
									v-if="searchTrail.totalResults > 0"
									class="searchResultsBadge">
									{{ searchTrail.totalResults }}
									{{ t('openregister', 'results') }}
								</span>
							</td>
							<td class="timestampColumn">
								<NcDateTime
									:timestamp="new Date(searchTrail.created)"
									:ignoreSeconds="false" />
							</td>
							<td class="tableColumnConstrained">
								{{
									searchTrail.registerName
									|| searchTrail.register
									|| '-'
								}}
							</td>
							<td class="tableColumnConstrained">
								{{
									searchTrail.schemaName
									|| searchTrail.schema
									|| '-'
								}}
							</td>
							<td class="tableColumnConstrained">
								{{ searchTrail.userName || searchTrail.user || '-' }}
							</td>
							<td class="tableColumnConstrained">
								<span
									:class="{
										'success-text': searchTrail.totalResults > 0,
										'error-text': !searchTrail.totalResults,
									}">
									{{ searchTrail.totalResults || 0 }}
								</span>
							</td>
							<td class="tableColumnConstrained">
								<span class="executionTime">{{
									formatExecutionTime(searchTrail.responseTime)
								}}</span>
							</td>
							<td class="tableColumnActions">
								<ActionMenu
									:actions="searchTrailActions(searchTrail)" />
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<!-- Pagination -->
			<PaginationComponent
				:currentPage="searchTrailStore.searchTrailPagination.page || 1"
				:totalPages="searchTrailStore.searchTrailPagination.pages || 1"
				:totalItems="searchTrailStore.searchTrailPagination.total || 0"
				:currentPageSize="searchTrailStore.searchTrailPagination.limit || 50"
				:minItemsToShow="10"
				@pageChanged="onPageChanged"
				@pageSizeChanged="onPageSizeChanged" />
		</div>
	</NcAppContent>
</template>

<script>
/**
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */
import { showError, showInfo, showSuccess } from '@nextcloud/dialogs'
import {
	NcAppContent,
	NcCheckboxRadioSwitch,
	NcDateTime,
	NcEmptyContent,
	NcLoadingIcon,
} from '@nextcloud/vue'
import Broom from 'vue-material-design-icons/Broom.vue'
import Cog from 'vue-material-design-icons/Cog.vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import Eye from 'vue-material-design-icons/Eye.vue'
import MagnifyPlus from 'vue-material-design-icons/MagnifyPlus.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import PaginationComponent from '../../components/PaginationComponent.vue'
import ActionMenu from '../../components/shared/ActionMenu.vue'
import ListActionsBar from '../../components/shared/ListActionsBar.vue'
import eventBus from '../../eventBus.js'
import { forgetReadsInFlight } from '../../services/listPage.js'
import { refreshAction } from '../../services/menuActions.js'
import { withRequestToken } from '../../services/requestToken.js'
import { storePaging } from '../storePaging.js'
import { recountOnChange } from './recountOnChange.js'

/**
 * The details lines of a search trail up to its result count, 'N/A' where
 * a field is unknown.
 *
 * @param {object} searchTrail The search trail entry
 * @return {Array<string>} The lines
 */
function searchSummaryLines(searchTrail) {
	return [
		`Search Term: ${firstOrNA(searchTrail.searchTerm)}`,
		`Timestamp: ${new Date(searchTrail.created).toLocaleString()}`,
		`Register: ${firstOrNA(searchTrail.registerName, searchTrail.register)}`,
		`Schema: ${firstOrNA(searchTrail.schemaName, searchTrail.schema)}`,
		`User: ${firstOrNA(searchTrail.userName, searchTrail.user)}`,
		`Results: ${searchTrail.totalResults || 0}`,
	]
}

/**
 * The first value that is set, 'N/A' when none is.
 *
 * @param {...unknown} values The candidates, in order
 * @return {unknown} The first truthy value, or 'N/A'
 */
function firstOrNA(...values) {
	return values.find(Boolean) || 'N/A'
}

/**
 * The parameters line of a search trail's details, when it has parameters.
 *
 * @param {unknown} parameters The search parameters
 * @return {Array<string>} The line, or none
 */
function parameterLines(parameters) {
	if (parameters && typeof parameters === 'object') {
		return [`Parameters: ${JSON.stringify(parameters, null, 2)}`]
	}
	return []
}

/**
 * A search trail's parameters as an object: parsed when stored as JSON text,
 * empty when absent or not an object.
 *
 * @param {unknown} parameters The stored parameters
 * @return {object} The parameters
 * @throws {SyntaxError} When the JSON text cannot be read
 */
function parametersOf(parameters) {
	if (!parameters) {
		return {}
	}
	if (typeof parameters === 'string') {
		return JSON.parse(parameters)
	}
	return typeof parameters === 'object' ? parameters : {}
}

/**
 * The query of the search page that reruns a search trail: its term, register
 * and schema, overridden by its readable parameters.
 *
 * @param {object} searchTrail The search trail entry
 * @return {object} The query
 */
function rerunQuery(searchTrail) {
	const query = {
		q: searchTrail.searchTerm,
		register: searchTrail.register,
		schema: searchTrail.schema,
	}
	try {
		Object.assign(query, parametersOf(searchTrail.parameters))
	} catch (error) {
		console.error('Error parsing search parameters:', error)
	}
	return query
}

/**
 * The fetch options that delete the given search trails.
 *
 * @param {Array<string|number>} ids The ids to delete
 * @return {object} The request options, with the request token
 */
function bulkDeleteInit(ids) {
	return withRequestToken({
		method: 'DELETE',
		headers: { 'Content-Type': 'application/json' },
		body: JSON.stringify({ ids }),
	})
}

export default {
	name: 'SearchTrailIndex',
	components: {
		ActionMenu,
		ListActionsBar,
		NcAppContent,
		NcEmptyContent,
		NcLoadingIcon,
		NcDateTime,
		NcCheckboxRadioSwitch,
		MagnifyPlus,
		PaginationComponent,
	},

	mixins: [
		storePaging({
			fetch: (options) => searchTrailStore.fetchSearchTrails(options),
			limit: () => searchTrailStore.searchTrailPagination.limit,
			selection: 'selectedSearchTrails',
		}),
	],

	data() {
		return {
			itemsPerPage: 50,
			selectedSearchTrails: [],
		}
	},

	computed: {
		/**
		 * The entries of the bar above the list.
		 *
		 * @spec exclude Client-side menu composition.
		 * @return {Array<object>} The ActionMenu entries
		 */
		headerActions() {
			return [
				this.bulkDeleteAction(),
				{
					label: t('openregister', 'Cleanup old trails'),
					icon: Broom,
					run: () => this.cleanupSearchTrails(),
				},
				refreshAction(() => this.refreshSearchTrails()),
			]
		},

		/**
		 * @spec exclude list-view active-filter detection helper (computed)
		 */
		hasActiveFilters() {
			return Object.keys(searchTrailStore.searchTrailFilters || {}).some(
				(key) =>
					searchTrailStore.searchTrailFilters[key] !== null
					&& searchTrailStore.searchTrailFilters[key] !== undefined
					&& searchTrailStore.searchTrailFilters[key] !== '',
			)
		},

		/**
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
		 */
		paginatedSearchTrails() {
			// Ensure we always return a clean array
			try {
				return Array.isArray(searchTrailStore.searchTrailList)
					? searchTrailStore.searchTrailList
					: []
			} catch (error) {
				console.error('Error accessing searchTrailList:', error)
				return []
			}
		},

		/**
		 * @spec exclude list-view select-all checkbox state (computed)
		 */
		allSelected() {
			return (
				this.paginatedSearchTrails.length > 0
				&& this.paginatedSearchTrails.every((searchTrail) =>
					this.selectedSearchTrails.includes(searchTrail.id),
				)
			)
		},

		/**
		 * @spec exclude list-view indeterminate-selection checkbox state (computed)
		 */
		someSelected() {
			return this.selectedSearchTrails.length > 0 && !this.allSelected
		},
	},

	watch: {
		paginatedSearchTrails: recountOnChange,
	},

	/**
	 * @spec exclude list-view lifecycle; loads trails and registers sidebar listeners on mount
	 */
	mounted() {
		// Initialize with safe defaults
		try {
			this.loadSearchTrails()
		} catch (error) {
			console.error('Error in mounted loadSearchTrails:', error)
		}

		// Listen for filter changes from sidebar
		eventBus.on('search-trail-filters-changed', this.handleFiltersChanged)
		eventBus.on('search-trail-refresh', this.refreshSearchTrails)

		// Emit counts to sidebar with delay to ensure store is ready
		this.$nextTick(() => {
			this.updateCounts()
		})
	},

	/**
	 * @spec exclude list-view lifecycle; tears down sidebar listeners on destroy
	 */
	beforeUnmount() {
		eventBus.off('search-trail-filters-changed')
		eventBus.off('search-trail-refresh')
	},

	methods: {
		/**
		 * The row menu of a search trail.
		 *
		 * @spec exclude Client-side menu composition.
		 * @param {object} searchTrail The search trail
		 * @return {Array<object>} The ActionMenu entries
		 */
		searchTrailActions(searchTrail) {
			return [
				...this.inspectActions(searchTrail),
				...this.changeActions(searchTrail),
			]
		},

		/**
		 * The bulk delete entry of the bar, hidden without a selection.
		 *
		 * @spec exclude Client-side menu composition.
		 * @return {object} The ActionMenu entry
		 */
		bulkDeleteAction() {
			const selected = this.selectedSearchTrails.length
			return {
				label: t('openregister', 'Delete ({count})', {
					count: selected,
				}),

				icon: Delete,
				run: () => this.bulkDeleteSearchTrails(),
				hidden: selected === 0,
			}
		},

		/**
		 * The row menu entries that show a search trail.
		 *
		 * @spec exclude Client-side menu composition.
		 * @param {object} searchTrail The search trail
		 * @return {Array<object>} The ActionMenu entries
		 */
		inspectActions(searchTrail) {
			return [
				{
					label: t('openregister', 'View details'),
					icon: Eye,
					run: () => this.viewDetails(searchTrail),
				},
				{
					label: t('openregister', 'View parameters'),
					icon: Cog,
					run: () => this.viewParameters(searchTrail),
					hidden: !this.hasParameters(searchTrail),
				},
			]
		},

		/**
		 * The row menu entries that rerun or delete a search trail.
		 *
		 * @spec exclude Client-side menu composition.
		 * @param {object} searchTrail The search trail
		 * @return {Array<object>} The ActionMenu entries
		 */
		changeActions(searchTrail) {
			return [
				{
					label: t('openregister', 'Rerun search'),
					icon: Refresh,
					run: () => this.rerunSearch(searchTrail),
					hidden: !searchTrail.searchTerm,
				},
				this.deleteAction(searchTrail),
			]
		},

		/**
		 * The row menu entry that deletes a search trail.
		 *
		 * @spec exclude Client-side menu composition.
		 * @param {object} searchTrail The search trail
		 * @return {object} The ActionMenu entry
		 */
		deleteAction(searchTrail) {
			return {
				label: t('openregister', 'Delete'),
				icon: Delete,
				run: () => this.deleteSearchTrail(searchTrail),
				class: 'deleteAction',
			}
		},

		/**
		 * Load search trails from API
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
		 */
		async loadSearchTrails() {
			try {
				await searchTrailStore.refreshSearchTrailList()
			} catch (error) {
				console.error('Error loading search trails:', error)
				showError(this.t('openregister', 'Error loading search trails'))
			}
		},

		/**
		 * Handle filter changes from sidebar
		 *
		 * @spec exclude list-view filter-change handler; sets store filters and reloads (zoeken-filteren contract)
		 * @param {object} filters - Filter object from sidebar
		 * @return {void}
		 */
		handleFiltersChanged(filters) {
			searchTrailStore.setSearchTrailFilters(filters)
			// Refresh with new filters
			this.loadSearchTrails()
		},

		/**
		 * View detailed information for a search trail entry
		 *
		 * @param {object} searchTrail - Search trail entry to view
		 * @return {void}
		 *
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
		 */
		viewDetails(searchTrail) {
			// Create a formatted details message
			const details = [
				...searchSummaryLines(searchTrail),
				`Execution Time: ${this.formatExecutionTime(searchTrail.responseTime)}`,
				...parameterLines(searchTrail.parameters),
			]

			// Show details in a dialog
			OC.dialogs.info(
				details.join('\n'),
				this.t('openregister', 'Search trail details'),
				null,
				true,
			)
		},

		/**
		 * View parameters information for a search trail entry
		 *
		 * @param {object} searchTrail - Search trail entry with parameters
		 * @return {void}
		 *
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
		 */
		viewParameters(searchTrail) {
			// Set the search trail item and open the specialized parameters modal
			searchTrailStore.setSearchTrailItem(searchTrail)
			navigationStore.setDialog('searchTrailParameters')
		},

		/**
		 * Rerun a search based on the search trail parameters
		 *
		 * @spec exclude list-view row-action; router-navigates to the search page with the trail's params (zoeken-filteren contract)
		 * @param {object} searchTrail - Search trail entry to rerun
		 * @return {void}
		 */
		rerunSearch(searchTrail) {
			const searchParams = rerunQuery(searchTrail)

			// Navigate to search page with parameters
			this.$router.push({
				name: 'search',
				query: searchParams,
			})

			// Show notification
			showInfo(
				this.t('openregister', 'Rerunning search: {searchTerm}', {
					searchTerm: searchTrail.searchTerm,
				}),
			)
		},

		/**
		 * Delete a single search trail using the new modal
		 *
		 * @spec exclude list-view row-action dialog-open plumbing
		 * @param {object} searchTrail - Search trail to delete
		 * @return {void}
		 */
		deleteSearchTrail(searchTrail) {
			// Set the search trail item in the store
			searchTrailStore.setSearchTrailItem(searchTrail)
			// Open the delete modal
			navigationStore.setDialog('deleteSearchTrail')
		},

		/**
		 * Clean up old search trails
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
		 */
		async cleanupSearchTrails() {
			const question = this.t(
				'openregister',
				'Are you sure you want to cleanup old search trails? This will delete entries older than 30 days.',
			)
			if (!confirm(question)) {
				return
			}
			try {
				await this.cleanedUp(await this.requestCleanup())
			} catch (error) {
				this.cleanupFailed(error)
			}
		},

		/**
		 * Report a cleanup that failed.
		 *
		 * @param {Error} error The failure
		 * @return {void}
		 *
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
		 */
		cleanupFailed(error) {
			console.error('Error during cleanup:', error)
			showError(
				this.t('openregister', 'Cleanup failed: {error}', {
					error: error.message,
				}),
			)
		},

		/**
		 * Ask the store to delete search trails older than 30 days.
		 *
		 * @return {Promise<object>} The answer when it reports success
		 * @throws {Error} When the cleanup reports a failure
		 *
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
		 */
		async requestCleanup() {
			const result = await searchTrailStore.cleanupSearchTrails(30)
			if (!result.success) {
				throw new Error(result.message || 'Cleanup failed')
			}
			return result
		},

		/**
		 * Tell the user how many entries the cleanup deleted and reload the list.
		 *
		 * @param {object} result The cleanup's answer
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
		 */
		async cleanedUp(result) {
			showSuccess(
				this.t(
					'openregister',
					'Cleanup completed successfully. Deleted {count} entries.',
					{ count: result.deletedCount || 0 },
				),
			)
			await this.loadSearchTrails()
		},

		/**
		 * Refresh search trails list
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
		 */
		async refreshSearchTrails() {
			await this.loadSearchTrails()
		},

		/**
		 * Update counts for sidebar
		 *
		 * @spec exclude list-view count-emit plumbing for the sidebar
		 * @return {void}
		 */
		updateCounts() {
			try {
				const count = Array.isArray(searchTrailStore.searchTrailList)
					? searchTrailStore.searchTrailList.length
					: 0
				eventBus.emit('search-trail-filtered-count', count)
			} catch (error) {
				console.error('Error updating counts:', error)
				eventBus.emit('search-trail-filtered-count', 0)
			}
		},

		/**
		 * Check if search trail has parameters
		 *
		 * @spec exclude list-view parameter-presence display helper
		 * @param {object} searchTrail - The search trail item
		 * @return {boolean} Whether the search trail has parameters
		 */
		hasParameters(searchTrail) {
			try {
				return Object.keys(parametersOf(searchTrail?.parameters)).length > 0
			} catch (error) {
				console.error('Error checking parameters:', error)
				return false
			}
		},

		/**
		 * Format execution time for display
		 *
		 * @spec exclude list-view execution-time formatting display helper
		 * @param {number} executionTime - Execution time in milliseconds
		 * @return {string} Formatted execution time
		 */
		formatExecutionTime(executionTime) {
			if (!executionTime) return '-'

			if (executionTime < 1000) {
				return `${executionTime}ms`
			}

			return `${(executionTime / 1000).toFixed(2)}s`
		},

		formatBytes,
		/**
		 * @param {boolean} checked
		 * @spec exclude list-view select-all checkbox plumbing
		 */
		toggleSelectAll(checked) {
			if (checked) {
				this.selectedSearchTrails = this.paginatedSearchTrails.map(
					(searchTrail) => searchTrail.id,
				)
			} else {
				this.selectedSearchTrails = []
			}
		},

		/**
		 * @param {string|number} id
		 * @param {boolean} checked
		 * @spec exclude list-view single-row selection toggle plumbing
		 */
		toggleSearchTrailSelection(id, checked) {
			if (checked) {
				this.selectedSearchTrails.push(id)
			} else {
				this.selectedSearchTrails = this.selectedSearchTrails.filter(
					(i) => i !== id,
				)
			}
		},

		/**
		 * Delete selected search trails using bulk operation
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
		 */
		async bulkDeleteSearchTrails() {
			if (this.selectedSearchTrails.length === 0) return
			const question = this.t(
				'openregister',
				'Are you sure you want to delete the selected search trails? This action cannot be undone.',
			)
			if (!confirm(question)) {
				return
			}
			try {
				await this.bulkDeleted(await this.requestBulkDelete())
			} catch (error) {
				this.bulkDeleteFailed(error)
			}
		},

		/**
		 * Report a bulk delete that failed.
		 *
		 * @param {Error} error The failure
		 * @return {void}
		 *
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
		 */
		bulkDeleteFailed(error) {
			console.error('Error deleting search trails:', error)
			showError(
				this.t('openregister', 'Error deleting search trails: {error}', {
					error: error.message,
				}),
			)
		},

		/**
		 * Tell the user the selected search trails are gone, clear the
		 * selection and reload the list.
		 *
		 * @param {object} result The server's answer
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
		 */
		async bulkDeleted(result) {
			showSuccess(
				result.message
					|| this.t(
						'openregister',
						'Selected search trails deleted successfully',
					),
			)
			this.selectedSearchTrails = []
			await this.loadSearchTrails()
		},

		/**
		 * Ask the server to delete the selected search trails.
		 *
		 * @return {Promise<object>} The server's answer when it reports success
		 * @throws {Error} When the server reports a failure
		 *
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
		 */
		async requestBulkDelete() {
			// The list read after the deletion must not share a read sent before it.
			forgetReadsInFlight()
			const response = await fetch(
				'/index.php/apps/openregister/api/v1/search-trails',
				bulkDeleteInit(this.selectedSearchTrails),
			)
			const result = await response.json()
			if (!result.success) {
				throw new Error(result.error || 'Deletion failed')
			}
			return result
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/views.scss' as *;

/* Specific column widths for search trail table */
.searchTermColumn {
	width: 200px;
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.timestampColumn {
	width: 180px;
}

/* Success/failed row styling */
.viewTableRow.success {
	border-left: 4px solid var(--color-success);
}

.viewTableRow.failed {
	border-left: 4px solid var(--color-error);
}

/* Search term styling */
.searchTermText {
	font-weight: 500;
	color: var(--color-main-text);
}

.searchResultsBadge {
	display: inline-block;
	padding: 2px 6px;
	border-radius: 10px;
	font-size: 0.75rem;
	font-weight: 500;
	color: var(--color-primary-text);
	background: var(--color-primary-light);
}

/* Execution time styling */
.executionTime {
	font-family: 'Courier New', monospace;
	font-size: 0.9rem;
	color: var(--color-text-maxcontrast);
}

/* Success/error text styling */
.success-text {
	color: var(--color-success);
	font-weight: 500;
}

.error-text {
	color: var(--color-error);
	font-weight: 500;
}

/* Component-specific styling */
:deep(.v-select) {
	margin-bottom: 8px;
}

:deep(.deleteAction) {
	color: var(--color-error) !important;
}

:deep(.deleteAction:hover) {
	background-color: var(--color-error) !important;
	color: var(--color-main-background) !important;
}
</style>
