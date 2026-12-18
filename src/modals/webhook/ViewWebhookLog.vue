<template>
	<CnDialog
		v-if="navigationStore.modal === 'viewWebhookLog'"
		:name="t('openregister', 'Webhook log details')"
		size="large"
		:open="true"
		@update:open="handleDialogClose">
		<div v-if="logItem" class="logDetailsContainer">
			<!-- Basic Information -->
			<div class="logSection">
				<h3>{{ t('openregister', 'Basic information') }}</h3>
				<table class="logDetailsTable">
					<tr>
						<th scope="row" class="logLabel">
							{{ t('openregister', 'Webhook') }}
						</th>
						<td class="logValue">
							{{ getWebhookName(logItem.webhookId) }}
						</td>
					</tr>
					<tr>
						<th scope="row" class="logLabel">
							{{ t('openregister', 'Event') }}
						</th>
						<td class="logValue">
							<code class="event-class">{{ logItem.eventClass }}</code>
						</td>
					</tr>
					<tr>
						<th scope="row" class="logLabel">
							{{ t('openregister', 'Status') }}
						</th>
						<td class="logValue">
							<span
								:class="
									logItem.success
										? 'status-success'
										: 'status-failed'
								">
								{{
									logItem.success
										? t('openregister', 'Success')
										: t('openregister', 'Failed')
								}}
							</span>
						</td>
					</tr>
					<tr>
						<th scope="row" class="logLabel">
							{{ t('openregister', 'Status code') }}
						</th>
						<td class="logValue">
							<span v-if="logItem.statusCode">{{
								logItem.statusCode
							}}</span>
							<span v-else class="text-muted">-</span>
						</td>
					</tr>
					<tr>
						<th scope="row" class="logLabel">
							{{ t('openregister', 'Attempt') }}
						</th>
						<td class="logValue">
							{{ logItem.attempt }}
						</td>
					</tr>
					<tr>
						<th scope="row" class="logLabel">
							{{ t('openregister', 'Created') }}
						</th>
						<td class="logValue">
							{{ formatDate(logItem.created) }}
						</td>
					</tr>
				</table>
			</div>

			<!-- Error Information (if failed) -->
			<div v-if="!logItem.success && logItem.errorMessage" class="logSection">
				<h3>{{ t('openregister', 'Error information') }}</h3>
				<div class="errorMessage">
					<strong>{{ t('openregister', 'Error message') }}:</strong>
					<p>{{ logItem.errorMessage }}</p>
				</div>
			</div>

			<!-- Request Details -->
			<div class="logSection">
				<h3>{{ t('openregister', 'Request details') }}</h3>
				<div v-if="logItem.requestBody" class="codeBlock">
					<strong>{{ t('openregister', 'Request body') }}:</strong>
					<pre><code>{{ formatJson(logItem.requestBody) }}</code></pre>
				</div>
				<div v-else class="text-muted">
					{{ t('openregister', 'No request body available') }}
				</div>
			</div>

			<!-- Response Details -->
			<div class="logSection">
				<h3>{{ t('openregister', 'Response details') }}</h3>
				<div v-if="logItem.responseBody" class="codeBlock">
					<strong>{{ t('openregister', 'Response body') }}:</strong>
					<pre><code>{{ formatJson(logItem.responseBody) }}</code></pre>
				</div>
				<div v-else class="text-muted">
					{{ t('openregister', 'No response body available') }}
				</div>
			</div>
		</div>

		<div v-else class="loadingContainer">
			<NcLoadingIcon :size="64" />
			<p>{{ t('openregister', 'Loading log details...') }}</p>
		</div>

		<template #actions>
			<NcButton @click="closeModal">
				{{ t('openregister', 'Close') }}
			</NcButton>
			<NcButton
				v-if="logItem && !logItem.success"
				variant="primary"
				:disabled="retrying"
				@click="retryWebhook">
				<template #icon>
					<Refresh v-if="!retrying" :size="20" />
					<NcLoadingIcon v-else :size="20" />
				</template>
				{{
					retrying
						? t('openregister', 'Retrying...')
						: t('openregister', 'Retry')
				}}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import { navigationStore } from '../../store/store.js'

/**
 * ViewWebhookLog modal component
 *
 * Displays detailed information about a webhook log entry.
 *
 * @module Modals/Webhook
 * @author Conduction
 * @copyright 2024 Conduction
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version 1.0.0
 */
/**
 * Ask the server to deliver a logged webhook call again.
 *
 * @param {number|string} logId The log entry id
 * @return {Promise<object>} The axios response
 */
function requestRetry(logId) {
	return axios.post(
		generateUrl(`/apps/openregister/api/v1/webhooks/logs/${logId}/retry`),
	)
}

/**
 * Say the retry was delivered, close the modal and tell the logs list to
 * refresh.
 *
 * @param {object} vm The modal
 * @return {void}
 */
function announceDelivered(vm) {
	showSuccess(t('openregister', 'Webhook retry delivered successfully'))
	// Close modal and refresh parent view.
	vm.closeModal()
	// Trigger a custom event to refresh logs list.
	window.dispatchEvent(new CustomEvent('webhook-log-retried'))
}

/**
 * Say how a retry went: delivered, or why not.
 *
 * @param {object} vm The modal
 * @param {object|undefined} data The retry answer
 * @return {void}
 */
function reportRetry(vm, data) {
	if (data && data.success === true) {
		announceDelivered(vm)
	} else {
		showError(undeliveredMessage(data))
	}
}

/**
 * Why a retry was not delivered: the answer's message or error, or a generic one.
 *
 * @param {object|undefined} data The retry answer
 * @return {string} The message
 */
function undeliveredMessage(data) {
	return (
		data?.message
		|| data?.error
		|| t('openregister', 'Webhook retry delivery failed')
	)
}

/**
 * A copy of a log entry with a request body: the payload, as text, stands in
 * when the entry has no request body of its own.
 *
 * @param {object} log The log entry
 * @return {object} The copy
 */
export function withRequestBody(log) {
	const item = { ...log }
	if (!item.requestBody && item.payload) {
		item.requestBody =
			typeof item.payload === 'string'
				? item.payload
				: JSON.stringify(item.payload)
	}
	return item
}

/**
 * Why a retry request failed: the server's error or message, or a generic one.
 *
 * @param {object} error What went wrong
 * @return {string} The message
 */
function retryErrorMessage(error) {
	return (
		error.response?.data?.error
		|| error.response?.data?.message
		|| t('openregister', 'Failed to retry webhook')
	)
}

export default {
	name: 'ViewWebhookLog',
	components: {
		NcButton,
		CnDialog,
		NcLoadingIcon,
		Refresh,
	},

	data() {
		return {
			logItem: null,
			webhooksList: [],
			retrying: false,
		}
	},

	computed: {
		/**
		 * Navigation store computed property for template access.
		 *
		 * @return {object} Navigation store instance
		 * @spec exclude Computed passthrough exposing navigationStore to the template; UI plumbing.
		 */
		navigationStore() {
			return navigationStore
		},
	},

	/**
	 * @spec exclude Vue mounted() hook loading log + webhook data on open; modal init plumbing.
	 */
	mounted() {
		this.loadLogData()
		this.loadWebhooks()
	},

	methods: {
		/**
		 * Load log data from navigation store transferData.
		 *
		 * @return {void}
		 * @spec openspec/specs/entity-management-modals/spec.md
		 */
		loadLogData() {
			const transferData = navigationStore.getTransferData()
			if (transferData && transferData.log) {
				this.logItem = withRequestBody(transferData.log)
			}
		},

		/**
		 * Load webhooks list for name lookup.
		 *
		 * @return {Promise<void>}
		 * @spec exclude Loads the webhook list for id-to-name lookup; UI form-loading plumbing.
		 */
		async loadWebhooks() {
			try {
				const { generateUrl } = await import('@nextcloud/router')
				const axios = (await import('@nextcloud/axios')).default
				const response = await axios.get(
					generateUrl('/apps/openregister/api/v1/webhooks'),
				)
				if (response.data && Array.isArray(response.data)) {
					this.webhooksList = response.data
				}
			} catch {
				// Silently fail - webhook name lookup is not critical.
			}
		},

		/**
		 * Get webhook name by ID.
		 *
		 * @param {number} webhookId - Webhook ID
		 * @return {string} Webhook name or ID
		 * @spec exclude Resolves a webhook id to its display name; UI presentation helper.
		 */
		getWebhookName(webhookId) {
			const webhook = this.webhooksList.find((w) => w.id === webhookId)
			return webhook ? webhook.name : `#${webhookId}`
		},

		/**
		 * Format date string.
		 *
		 * @param {string} dateString - Date string to format
		 * @return {string} Formatted date
		 * @spec exclude Locale date-string formatter for display; UI presentation helper.
		 */
		formatDate(dateString) {
			if (!dateString) {
				return '-'
			}
			try {
				const date = new Date(dateString)
				return date.toLocaleString()
			} catch {
				return dateString
			}
		},

		/**
		 * Format JSON string with indentation.
		 *
		 * @param {string} jsonString - JSON string to format
		 * @return {string} Formatted JSON or original string if invalid
		 * @spec exclude Pretty-prints a JSON payload string for display; UI presentation helper.
		 */
		formatJson(jsonString) {
			if (!jsonString) {
				return '-'
			}
			try {
				const parsed = JSON.parse(jsonString)
				return JSON.stringify(parsed, null, 2)
			} catch {
				// If not valid JSON, return as-is.
				return jsonString
			}
		},

		/**
		 * Handle dialog close.
		 *
		 * @param {boolean} open - Dialog open state
		 * @return {void}
		 * @spec exclude Dialog close-event handler closing the modal on dismiss; UI plumbing.
		 */
		handleDialogClose(open) {
			if (!open) {
				this.closeModal()
			}
		},

		/**
		 * Retry failed webhook delivery.
		 *
		 * @return {Promise<void>}
		 * @spec exclude Retry handler posting to the webhook-log retry endpoint and refreshing the parent; UI orchestration plumbing.
		 */
		async retryWebhook() {
			if (!this.logItem || !this.logItem.id) {
				return
			}

			this.retrying = true
			try {
				const response = await requestRetry(this.logItem.id)
				reportRetry(this, response.data)
			} catch (error) {
				showError(retryErrorMessage(error))
			} finally {
				this.retrying = false
			}
		},

		/**
		 * Close modal.
		 *
		 * @return {void}
		 * @spec exclude Modal close handler resetting navigationStore.modal/transferData; UI plumbing.
		 */
		closeModal() {
			navigationStore.setModal(false)
			navigationStore.clearTransferData()
			this.logItem = null
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/common.scss' as *;

.logDetailsContainer {
	padding: 20px;
}

.logSection {
	margin-bottom: 30px;
}

.logSection h3 {
	margin-bottom: 15px;
	font-size: 18px;
	font-weight: 600;
	color: var(--color-main-text);
}

.logDetailsTable {
	width: 100%;
	border-collapse: collapse;
}

.logDetailsTable tr {
	border-bottom: 1px solid var(--color-border);
}

.logDetailsTable td,
.logDetailsTable th {
	padding: 12px 0;
	vertical-align: top;
	text-align: left;
}

.logLabel {
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	width: 200px;
	min-width: 200px;
}

.logValue {
	color: var(--color-main-text);
	overflow-wrap: break-word;
}

.event-class {
	background: var(--color-background-dark);
	padding: 4px 8px;
	border-radius: 4px;
	font-family: monospace;
	font-size: 12px;
}

@include status-success-rules;

.text-muted {
	color: var(--color-text-maxcontrast);
	font-style: italic;
}

.errorMessage {
	background: var(--color-error-background);
	border-left: 4px solid var(--color-error);
	padding: 15px;
	border-radius: 4px;
}

.errorMessage strong {
	color: var(--color-error);
	display: block;
	margin-bottom: 8px;
}

.errorMessage p {
	margin: 0;
	color: var(--color-main-text);
	white-space: pre-wrap;
	overflow-wrap: break-word;
}

.codeBlock {
	margin-top: 10px;
}

.codeBlock strong {
	display: block;
	margin-bottom: 8px;
	color: var(--color-main-text);
}

.codeBlock pre {
	background: var(--color-background-dark);
	border: 1px solid var(--color-border);
	border-radius: 4px;
	padding: 15px;
	overflow-x: auto;
	margin: 0;
}

.codeBlock code {
	font-family:
		'Monaco', 'Menlo', 'Ubuntu Mono', 'Consolas', 'source-code-pro', monospace;
	font-size: 12px;
	line-height: 1.5;
	color: var(--color-main-text);
	white-space: pre;
	overflow-wrap: normal;
}

.loadingContainer {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	padding: 40px;
}

.loadingContainer p {
	margin-top: 20px;
	color: var(--color-text-maxcontrast);
}
</style>
