<template>
	<NcAppContent>
		<div class="viewContainer">
			<!-- Header -->
			<FilterToggleHeader
				:title="t('openregister', 'Webhooks')"
				:description="
					t(
						'openregister',
						'Manage webhooks for event-driven integrations',
					)
				"
				:sidebarOpen="sidebarOpen"
				@toggle="toggleSidebar" />

			<!-- Actions Bar -->
			<ListActionsBar
				:summary="
					webhooksList.length
						? t(
								'openregister',
								'Showing {showing} of {total} webhooks',
								{
									showing: webhooksList.length,
									total: totalWebhooks,
								},
							)
						: ''
				"
				:actions="[refreshAction(refreshWebhooks)]">
				<NcButton variant="primary" @click="openCreateDialog">
					<template #icon>
						<Plus :size="20" />
					</template>
					{{ t('openregister', 'Create webhook') }}
				</NcButton>
			</ListActionsBar>

			<!-- Webhooks Table -->
			<ListTableStates
				:loading="loading"
				:empty="!webhooksList.length"
				:emptyName="t('openregister', 'No webhooks found')"
				:emptyDescription="
					t('openregister', 'No webhooks have been configured yet')
				">
				<template #emptyIcon>
					<Webhook :size="64" />
				</template>

				<CnDataTable :columns="webhookColumns" :rows="webhooksList">
					<template #column-name="{ row }">
						<div class="webhook-name-cell">
							<Webhook :size="20" class="webhook-icon" />
							<span class="webhook-name">{{ row.name }}</span>
						</div>
					</template>
					<template #column-url="{ row }">
						<span class="webhook-url">{{ truncateUrl(row.url) }}</span>
					</template>
					<template #column-method="{ row }">
						<span class="badge badge-method">{{ row.method }}</span>
					</template>
					<template #column-enabled="{ row }">
						<span
							class="badge"
							:class="
								'badge-status-'
								+ (row.enabled ? 'enabled' : 'disabled')
							">
							{{
								row.enabled
									? t('openregister', 'Enabled')
									: t('openregister', 'Disabled')
							}}
						</span>
					</template>
					<template #column-lastTriggeredAt="{ row }">
						{{ formatDate(row.lastTriggeredAt) }}
					</template>
					<template #column-successRate="{ row }">
						{{ formatSuccessRate(row) }}
					</template>
					<template #actions-header>
						{{ t('openregister', 'Actions') }}
					</template>
					<template #row-actions="{ row }">
						<ActionMenu :actions="webhookActions(row)" />
					</template>
				</CnDataTable>

				<template #footer>
					<!-- Pagination -->
					<OffsetPager
						:offset="offset"
						:limit="limit"
						:total="totalWebhooks"
						@previous="previousPage"
						@next="nextPage" />
				</template>
			</ListTableStates>
		</div>

		<!--
			Search sidebar. NcAppContent (@nextcloud/vue 9) draws only its
			default and list slots, so a #details slot here was dropped and the
			filters never showed. The sidebar goes to NcContent's own level
			(#content-vue), where every right-rail sidebar of this app renders.
		-->
		<Teleport to="#content-vue">
			<NcAppSidebar
				v-if="sidebarOpen"
				class="webhooks-filter-sidebar"
				:name="t('openregister', 'Webhooks')"
				@update:open="sidebarOpen = $event">
				<WebhooksSidebar
					v-model:search="searchQuery"
					v-model:enabled="enabledFilter"
					@update:search="handleSearchUpdate"
					@update:enabled="handleEnabledUpdate" />
			</NcAppSidebar>
		</Teleport>
	</NcAppContent>
</template>

<script>
import { CnDataTable } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
/**
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
 */
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcAppContent, NcAppSidebar, NcButton } from '@nextcloud/vue'
import DeleteOutline from 'vue-material-design-icons/DeleteOutline.vue'
import FileDocumentOutline from 'vue-material-design-icons/FileDocumentOutline.vue'
import PauseCircleOutline from 'vue-material-design-icons/PauseCircleOutline.vue'
import PlayOutline from 'vue-material-design-icons/PlayOutline.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import Webhook from 'vue-material-design-icons/Webhook.vue'
import ActionMenu from '../../components/shared/ActionMenu.vue'
import FilterToggleHeader from '../../components/shared/FilterToggleHeader.vue'
import ListActionsBar from '../../components/shared/ListActionsBar.vue'
import OffsetPager from '../../components/shared/OffsetPager.vue'
import WebhooksSidebar from '../../components/WebhooksSidebar.vue'
import ListTableStates from '../ListTableStates.vue'
import { sidebarToggle } from '../../composables/sidebarToggle.js'
import { displayDateTime } from '../../services/displayDateTime.js'
import { editAction, refreshAction } from '../../services/menuActions.js'
import { navigationStore, webhookStore } from '../../store/store.js'
import { offsetPaging } from '../offsetPaging.js'

/**
 * Main view for managing webhooks
 */
/**
 * Report a test delivery the server answered: sent, or refused in the
 * answer's own words.
 *
 * @param {object|undefined} data The answer
 * @return {void}
 */
function showTestResult(data) {
	// Check if the test was successful based on response data.
	if (data && data.success === true) {
		showSuccess(t('openregister', 'Test webhook sent successfully'))
		return
	}
	const message =
		data?.message
		|| data?.error
		|| t('openregister', 'Test webhook delivery failed')
	showError(message)
}

/**
 * Log and report a test delivery that failed.
 *
 * @param {object} error The failure
 * @return {void}
 */
function showTestFailure(error) {
	console.error('Failed to test webhook:', error)
	const errorMessage =
		error.response?.data?.error
		|| error.response?.data?.message
		|| t('openregister', 'Failed to test webhook')
	showError(errorMessage)
}

/**
 * One column definition.
 *
 * @spec exclude UI plumbing — column definition for the webhooks table.
 * @param {string} key The column key
 * @param {string} label The translated header
 * @return {object} The column with its `column-<key>` class
 */
function column(key, label) {
	return { key, label, class: `column-${key}` }
}

/**
 * The columns of the webhooks table.
 *
 * @spec exclude UI plumbing — static column definitions for the webhooks table.
 * @return {Array<object>} The columns
 */
function webhookColumnList() {
	return [
		{ ...column('name', t('openregister', 'Name')), cellClass: 'cn-cell--wrap' },
		column('url', t('openregister', 'URL')),
		column('method', t('openregister', 'Method')),
		{ key: 'enabled', label: t('openregister', 'Status'), class: 'column-status' },
		{ key: 'lastTriggeredAt', label: t('openregister', 'Last triggered'), class: 'column-last-triggered' },
		{ key: 'successRate', label: t('openregister', 'Success rate'), class: 'column-success-rate' },
	]
}

export default {
	name: 'WebhooksIndex',
	components: {
		ActionMenu,
		CnDataTable,
		ListActionsBar,
		OffsetPager,
		FilterToggleHeader,
		NcAppContent,
		NcAppSidebar,
		NcButton,
		ListTableStates,
		Webhook,
		Plus,
		WebhooksSidebar,
	},

	mixins: [offsetPaging('totalWebhooks')],

	data() {
		return {
			limit: 50,
			offset: 0,
			sidebarOpen: false,
			searchQuery: '',
			enabledFilter: null,
		}
	},

	computed: {
		/**
		 * @spec exclude UI plumbing — static column definitions for the webhooks table
		 * @return {Array<object>}
		 */
		webhookColumns() {
			return webhookColumnList()
		},
				{ key: 'url', label: t('openregister', 'URL'), class: 'column-url' },
				{
					key: 'method',
					label: t('openregister', 'Method'),
					class: 'column-method',
				},
				{
					key: 'enabled',
					label: t('openregister', 'Status'),
					class: 'column-status',
				},
				{
					key: 'lastTriggeredAt',
					label: t('openregister', 'Last triggered'),
					class: 'column-last-triggered',
				},
				{
					key: 'successRate',
					label: t('openregister', 'Success rate'),
					class: 'column-success-rate',
				},
			]
		},

		/**
		 * Whether the webhook list is being fetched.
		 *
		 * @spec exclude UI plumbing — store loading flag passthrough.
		 * @return {boolean} True while a fetch is in flight
		 */
		loading() {
			return webhookStore.loading
		},

		/**
		 * The store's webhooks narrowed by the sidebar's search and enabled
		 * filters. Filtering is client-side because the list endpoint returns
		 * every webhook in one page.
		 *
		 * @spec exclude UI plumbing — client-side filter over the store list; webhook contract owned by webhook-payload-mapping.
		 * @return {Array} Filtered webhooks
		 */
		filteredWebhooks() {
			let webhooks = webhookStore.webhookList

			if (this.searchQuery) {
				const query = this.searchQuery.toLowerCase()
				webhooks = webhooks.filter(
					(w) =>
						w.name.toLowerCase().includes(query)
						|| w.url.toLowerCase().includes(query),
				)
			}

			if (this.enabledFilter !== null) {
				webhooks = webhooks.filter((w) => w.enabled === this.enabledFilter)
			}

			return webhooks
		},

		/**
		 * Number of webhooks matching the active filters (pre-pagination).
		 *
		 * @spec exclude UI plumbing — derived count for the actions bar.
		 * @return {number} Filtered webhook count
		 */
		totalWebhooks() {
			return this.filteredWebhooks.length
		},

		/**
		 * The webhooks shown on the current page.
		 *
		 * @spec exclude UI plumbing — client-side pagination slice; admin list contract owned by admin-list-views.
		 * @return {Array} Current page of webhooks
		 */
		webhooksList() {
			return this.filteredWebhooks.slice(this.offset, this.offset + this.limit)
		},

		/**
		 * Get properties for selected events
		 *
		 * @return {Array} Array of property options
		 *
		 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
		 */
		selectedEventProperties() {
			if (!this.newWebhook.events || this.newWebhook.events.length === 0) {
				return []
			}

			// Get unique properties from all selected events.
			const propertiesSet = new Set()
			this.newWebhook.events.forEach((eventClass) => {
				const event = this.availableEvents.find(
					(e) => e.class === eventClass,
				)
				if (event && event.properties) {
					event.properties.forEach((prop) => propertiesSet.add(prop))
				}
			})

			return Array.from(propertiesSet).map((prop) => ({
				value: prop,
				label: prop,
			}))
		},
	},

	mounted() {
		this.loadWebhooks()
	},

	methods: {
		refreshAction,

		/**
		 * The row menu of a webhook.
		 *
		 * @spec exclude Client-side menu composition.
		 * @param {object} webhook The webhook
		 * @return {Array<object>} The ActionMenu entries
		 */
		webhookActions(webhook) {
			return [
				editAction(() => this.editWebhook(webhook)),
				...this.deliveryActions(webhook),
				this.toggleAction(webhook),
				{
					label: t('openregister', 'Delete'),
					icon: DeleteOutline,
					run: () => this.deleteWebhook(webhook.id),
				},
			]
		},

		/**
		 * The menu entries that send a test delivery and show the deliveries.
		 *
		 * @spec exclude Client-side menu composition.
		 * @param {object} webhook The webhook
		 * @return {Array<object>} The ActionMenu entries
		 */
		deliveryActions(webhook) {
			return [
				{
					label: t('openregister', 'Test'),
					icon: PlayOutline,
					run: () => this.testWebhook(webhook.id),
				},
				{
					label: t('openregister', 'View logs'),
					icon: FileDocumentOutline,
					run: () => this.viewLogs(webhook.id),
				},
			]
		},

		/**
		 * The menu entry that disables an enabled webhook or enables a
		 * disabled one.
		 *
		 * @spec exclude Client-side menu composition.
		 * @param {object} webhook The webhook
		 * @return {object} The ActionMenu entry
		 */
		toggleAction(webhook) {
			return {
				label: webhook.enabled
					? t('openregister', 'Disable')
					: t('openregister', 'Enable'),

				icon: webhook.enabled ? PauseCircleOutline : PlayOutline,
				run: () => this.toggleWebhook(webhook),
			}
		},

		t,

		...sidebarToggle,

		/**
		 * Handle search query update
		 *
		 * @spec exclude UI plumbing — local filter state + reload; webhook contract owned by webhook-payload-mapping.
		 * @param {string} query - Search query
		 * @return {void}
		 */
		handleSearchUpdate(query) {
			this.searchQuery = query
			// Filtering is a computed over the store list — no refetch needed.
			this.offset = 0
		},

		/**
		 * Handle enabled filter update
		 *
		 * @spec exclude UI plumbing — local filter state + reload; webhook contract owned by webhook-payload-mapping.
		 * @param {boolean|null} enabled - Enabled filter
		 * @return {void}
		 */
		handleEnabledUpdate(enabled) {
			this.enabledFilter = enabled
			// Filtering is a computed over the store list — no refetch needed.
			this.offset = 0
		},

		/**
		 * Load webhooks into the store
		 *
		 * @spec exclude UI plumbing — delegates the list load to webhookStore.
		 * @return {Promise<void>}
		 */
		async loadWebhooks() {
			try {
				await webhookStore.refreshWebhookList()
			} catch (error) {
				console.error('Failed to load webhooks:', error)
				showError(t('openregister', 'Failed to load webhooks'))
			}
		},

		/**
		 * Refresh the webhooks list
		 *
		 * @spec exclude UI plumbing — delegates to loadWebhooks.
		 * @return {void}
		 */
		refreshWebhooks() {
			this.loadWebhooks()
		},

		/**
		 * Test a webhook
		 *
		 * @spec exclude UI plumbing — thin POST + toast + list refresh; delivery contract owned by webhook-payload-mapping.
		 * @param {number} webhookId - Webhook ID
		 * @return {Promise<void>}
		 */
		async testWebhook(webhookId) {
			try {
				const response = await axios.post(
					generateUrl(
						`/apps/openregister/api/v1/webhooks/${webhookId}/test`,
					),
				)
				showTestResult(response.data)
				// Always refresh webhook list to show updated statistics (last triggered, success rate).
				this.loadWebhooks()
			} catch (error) {
				showTestFailure(error)
				// Refresh even on error to show any partial updates.
				this.loadWebhooks()
			}
		},

		/**
		 * View logs for a webhook
		 *
		 * @spec exclude UI plumbing — transfer-data set + router navigation.
		 * @param {number} webhookId - Webhook ID
		 * @return {void}
		 */
		viewLogs(webhookId) {
			navigationStore.setTransferData({ webhookId })
			this.$router.push('/webhooks/logs')
		},

		/**
		 * Toggle webhook enabled status
		 *
		 * @spec exclude UI plumbing — thin PUT + toast + list refresh; webhook contract owned by webhook-payload-mapping.
		 * @param {object} webhook - Webhook object
		 * @return {Promise<void>}
		 */
		async toggleWebhook(webhook) {
			try {
				await webhookStore.toggleWebhookEnabled(webhook)
				showSuccess(t('openregister', 'Webhook updated'))
			} catch (error) {
				console.error('Failed to toggle webhook:', error)
				showError(t('openregister', 'Failed to update webhook'))
			}
		},

		/**
		 * Delete a webhook
		 *
		 * @spec exclude UI plumbing — thin DELETE + toast + list refresh; webhook contract owned by webhook-payload-mapping.
		 * @param {number} webhookId - Webhook ID
		 * @return {Promise<void>}
		 */
		async deleteWebhook(webhookId) {
			try {
				await webhookStore.deleteWebhook(webhookId)
				showSuccess(t('openregister', 'Webhook deleted'))
			} catch (error) {
				console.error('Failed to delete webhook:', error)
				showError(t('openregister', 'Failed to delete webhook'))
			}
		},

		/**
		 * Open create webhook dialog
		 *
		 * @spec exclude UI plumbing — transfer-data set + modal dispatch.
		 * @return {void}
		 */
		openCreateDialog() {
			navigationStore.setTransferData({ webhook: null })
			navigationStore.setModal('editWebhook')
		},

		/**
		 * Open edit webhook dialog
		 *
		 * @spec exclude UI plumbing — transfer-data set + modal dispatch.
		 * @param {object} webhook - Webhook object to edit
		 * @return {void}
		 */
		editWebhook(webhook) {
			navigationStore.setTransferData({ webhook })
			navigationStore.setModal('editWebhook')
		},

		/**
		 * Format success rate
		 *
		 * @spec exclude UI plumbing — pure display formatter, no observable contract.
		 * @param {object} webhook - Webhook object
		 * @return {string} Formatted success rate
		 */
		formatSuccessRate(webhook) {
			if (!webhook.totalDeliveries || webhook.totalDeliveries === 0) {
				return '-'
			}
			const rate =
				(webhook.successfulDeliveries / webhook.totalDeliveries) * 100
			return `${Math.round(rate)}%`
		},

		/**
		 * Truncate URL for display
		 *
		 * @spec exclude UI plumbing — pure display formatter, no observable contract.
		 * @param {string} url - Full URL
		 * @return {string} Truncated URL
		 */
		truncateUrl(url) {
			if (!url) return ''
			if (url.length <= 40) return url
			return url.substring(0, 37) + '...'
		},

		formatDate: displayDateTime,
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/views.scss' as *;

@include view-container-2;

@include table-container-2-rules;

.webhook-name-cell {
	display: flex;
	align-items: center;
	gap: 8px;
}

.webhook-icon {
	color: var(--color-primary-element);
	flex-shrink: 0;
}

.webhook-name {
	font-weight: 500;
}

.webhook-url {
	color: var(--color-text-maxcontrast);
	font-family: monospace;
	font-size: 12px;
}

@include badge;

.badge-method {
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
}

.badge-status-enabled {
	background: var(--color-success-light);
	color: var(--color-success);
}

.badge-status-disabled {
	background: var(--color-warning-light);
	color: var(--color-warning);
}

:deep(.column-name),
:deep(.column-url) {
	min-width: 200px;
}

:deep(.column-method) {
	width: 100px;
}

:deep(.column-status) {
	width: 120px;
}

:deep(.column-last-triggered) {
	width: 180px;
}

:deep(.column-success-rate) {
	width: 120px;
	text-align: center;
}
</style>
