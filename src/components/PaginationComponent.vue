<template>
	<div v-if="totalPages > 1 || totalItems > minItemsToShow" class="viewPagination">
		<!-- Page info first -->
		<div class="viewPaginationInfo">
			<span class="viewPageInfo">
				{{
					t('openregister', 'Page {current} of {total}', {
						current: currentPage,
						total: totalPages,
					})
				}}
			</span>
		</div>

		<!-- Page navigation in middle -->
		<div v-if="totalPages > 1" class="viewPaginationNav">
			<!-- First page button -->
			<NcButton :disabled="currentPage === 1" @click="changePage(1)">
				{{ t('openregister', 'First') }}
			</NcButton>

			<!-- Previous page button -->
			<NcButton
				:disabled="currentPage === 1"
				@click="changePage(currentPage - 1)">
				{{ t('openregister', 'Previous') }}
			</NcButton>

			<!-- Page number buttons -->
			<div class="viewPaginationNumbers">
				<template v-for="page in visiblePages" :key="page">
					<span v-if="page === '...'" class="viewPaginationEllipsis"
						>...</span
					>
					<NcButton
						v-else
						:variant="page === currentPage ? 'primary' : 'secondary'"
						:disabled="page === currentPage"
						@click="changePage(page)">
						{{ page }}
					</NcButton>
				</template>
			</div>

			<!-- Next page button -->
			<NcButton
				:disabled="currentPage === totalPages"
				@click="changePage(currentPage + 1)">
				{{ t('openregister', 'Next') }}
			</NcButton>

			<!-- Last page button -->
			<NcButton
				:disabled="currentPage === totalPages"
				@click="changePage(totalPages)">
				{{ t('openregister', 'Last') }}
			</NcButton>
		</div>

		<!-- Page size selector last -->
		<div class="viewPaginationPageSize">
			<label for="pageSize">{{ t('openregister', 'Items per page:') }}</label>
			<NcSelect
				id="pageSize"
				class="pagination-page-size-select"
				:modelValue="currentPageSizeOption"
				:options="pageSizeOptions"
				:clearable="false"
				:inputLabel="t('openregister', 'Items per page:')"
				@option:selected="changePageSize" />
		</div>
	</div>
</template>

<script>
import { NcButton, NcSelect } from '@nextcloud/vue'

/**
 * Reusable pagination component for OpenRegister views
 *
 * @package
 * @author Ruben Linde <ruben@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license EUPL-1.2
 * @version 1.0.0
 */
/**
 * The page numbers from first to last, both included.
 *
 * @param {number} first The first page number
 * @param {number} last The last page number
 * @return {Array<number>} The page numbers
 */
function pageRange(first, last) {
	const pages = []
	for (let i = first; i <= last; i++) {
		pages.push(i)
	}
	return pages
}

export default {
	name: 'PaginationComponent',
	components: {
		NcButton,
		NcSelect,
	},

	props: {
		/**
		 * Current page number
		 *
		 * @type {number}
		 * @default 1
		 */
		currentPage: {
			type: Number,
			default: 1,
		},

		/**
		 * Total number of pages
		 *
		 * @type {number}
		 * @default 1
		 */
		totalPages: {
			type: Number,
			default: 1,
		},

		/**
		 * Total number of items
		 *
		 * @type {number}
		 * @default 0
		 */
		totalItems: {
			type: Number,
			default: 0,
		},

		/**
		 * Current page size/limit
		 *
		 * @type {number}
		 * @default 20
		 */
		currentPageSize: {
			type: Number,
			default: 20,
		},

		/**
		 * Available page size options
		 *
		 * @type {Array<object>}
		 * @default Standard options array
		 */
		pageSizeOptions: {
			type: Array,
			default: () => [
				{ value: 10, label: '10' },
				{ value: 20, label: '20' },
				{ value: 50, label: '50' },
				{ value: 100, label: '100' },
				{ value: 250, label: '250' },
				{ value: 500, label: '500' },
				{ value: 1000, label: '1000' },
			],
		},

		/**
		 * Minimum items needed to show pagination
		 *
		 * @type {number}
		 * @default 10
		 */
		minItemsToShow: {
			type: Number,
			default: 10,
		},
	},

	computed: {
		/**
		 * Get current page size option object
		 *
		 * @return {object} Current page size option object
		 * @spec exclude computed lookup of current page-size option, UI plumbing
		 */
		currentPageSizeOption() {
			return (
				this.pageSizeOptions.find(
					(option) => option.value === this.currentPageSize,
				) || this.pageSizeOptions[1]
			)
		},

		/**
		 * Calculate visible page numbers for pagination
		 *
		 * @return {Array} Array of page numbers and ellipsis
		 * @spec exclude computed ellipsis-aware page-number list for display, UI plumbing
		 */
		visiblePages() {
			const current = this.currentPage
			const total = this.totalPages
			if (total <= 7) {
				// Show all pages if 7 or fewer
				return pageRange(1, total)
			}
			if (current <= 4) {
				// Current page is near the beginning
				return [1, ...pageRange(2, 5), '...', total]
			}
			if (current >= total - 3) {
				// Current page is near the end
				return [1, '...', ...pageRange(total - 4, total)]
			}
			// Current page is in the middle
			return [1, '...', ...pageRange(current - 1, current + 1), '...', total]
		},
	},

	methods: {
		/**
		 * Change to a specific page
		 *
		 * @param {number} page - The page number to change to
		 * @return {void}
		 * @spec openspec/specs/shared-ui-components/spec.md
		 */
		changePage(page) {
			if (page !== this.currentPage && page >= 1 && page <= this.totalPages) {
				/**
				 * Emitted when page changes
				 *
				 * @event page-changed
				 * @type {number} The new page number
				 */
				this.$emit('page-changed', page)
			}
		},

		/**
		 * Change page size
		 *
		 * @param {object} option - Selected page size option
		 * @return {void}
		 * @spec exclude emit page-size-changed UI plumbing
		 */
		changePageSize(option) {
			if (option.value !== this.currentPageSize) {
				/**
				 * Emitted when page size changes
				 *
				 * @event page-size-changed
				 * @type {number} The new page size
				 */
				this.$emit('page-size-changed', option.value)
			}
		},
	},
}
</script>

<style scoped>
/* All pagination styles are in main.css - no component-specific styles needed */
</style>
