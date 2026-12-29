<template>
	<CnDialog
		v-if="navigationStore.modal === 'editWebhook'"
		:name="
			webhookItem?.id
				? t('openregister', 'Edit webhook')
				: t('openregister', 'Create webhook')
		"
		size="large"
		:open="true"
		@update:open="closeModal">
		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<div class="tabContainer">
			<AppTabs v-model="activeTab" contentClass="mt-3" justified>
				<!-- Settings Tab -->
				<SettingsTab>
					<div class="form-editor">
						<NcTextField
							:label="t('openregister', 'Name') + ' *'"
							:placeholder="t('openregister', 'Enter webhook name')"
							:modelValue="webhookItem?.name || ''"
							:error="!webhookItem?.name?.trim?.()"
							@update:modelValue="updateName" />

						<NcTextField
							:label="t('openregister', 'URL') + ' *'"
							placeholder="https://example.com/webhook"
							:modelValue="webhookItem?.url || ''"
							type="url"
							:error="!webhookItem?.url?.trim?.()"
							@update:modelValue="updateUrl">
							<template #helper-text-message>
								<p>
									{{
										t(
											'openregister',
											'The URL where webhook events will be sent',
										)
									}}
								</p>
							</template>
						</NcTextField>

						<FormSelectField
							v-model="selectedMethod"
							:title="t('openregister', 'HTTP method')"
							:hint="
								t(
									'openregister',
									'HTTP method used to send webhook requests',
								)
							"
							:inputLabel="t('openregister', 'HTTP method')"
							:options="httpMethodOptions"
							label="label"
							trackBy="value"
							:labelOutside="true"
							:placeholder="t('openregister', 'Select HTTP method')"
							@update:modelValue="updateMethod" />

						<FormCheckboxField
							:modelValue="webhookItem?.enabled !== false"
							:hint="
								t('openregister', 'Enable or disable this webhook')
							"
							@update:modelValue="updateEnabled">
							{{ t('openregister', 'Enabled') }}
						</FormCheckboxField>
					</div>
				</SettingsTab>

				<!-- Events Tab -->
				<AppTab>
					<template #title>
						<Webhook :size="16" />
						<span>{{ t('openregister', 'Events') }}</span>
					</template>

					<div class="form-editor">
						<FormSelectField
							v-model="selectedEvent"
							:title="t('openregister', 'Event')"
							:hint="
								t(
									'openregister',
									'Select the event this webhook should listen to',
								)
							"
							:inputLabel="t('openregister', 'Event')"
							:options="eventOptions"
							label="label"
							trackBy="value"
							:labelOutside="true"
							:filterable="true"
							:placeholder="
								t('openregister', 'Select event to listen to...')
							"
							@searchChange="searchEvents"
							@update:modelValue="updateEvent">
							<template
								#option="{ label, description, category, type }">
								<SelectOption
									:title="label"
									:description="description">
									<span class="option-meta">
										{{ category }} •
										{{
											type === 'before'
												? t('openregister', 'Before')
												: t('openregister', 'After')
										}}
									</span>
								</SelectOption>
							</template>
							<template #noOptions>
								<span v-if="loadingEvents">{{
									t('openregister', 'Loading events...')
								}}</span>
								<span v-else>{{
									t('openregister', 'No events found')
								}}</span>
							</template>
						</FormSelectField>

						<FormSelectField
							v-if="selectedEvent"
							v-model="selectedEventProperty"
							:title="t('openregister', 'Event property for payload')"
							:hint="
								t(
									'openregister',
									'Select which property from the event should be used as the webhook payload data',
								)
							"
							:inputLabel="
								t('openregister', 'Event property for payload')
							"
							:options="eventPropertyOptions"
							label="label"
							trackBy="value"
							:labelOutside="true"
							:placeholder="
								t(
									'openregister',
									'Select property to send as payload',
								)
							"
							@update:modelValue="updateEventProperty" />

						<template v-if="ownerView">
							<FormSelectField
								:modelValue="selectedRegisterOption"
								:title="t('openregister', 'Register') + ' *'"
								:inputLabel="t('openregister', 'Register')"
								:options="registerOptions"
								label="label"
								trackBy="value"
								:labelOutside="true"
								:placeholder="t('openregister', 'Select a register')"
								@update:modelValue="updateScopeRegister" />

							<FormSelectField
								:modelValue="selectedSchemaOptions"
								:title="t('openregister', 'Schemas') + ' *'"
								:inputLabel="t('openregister', 'Schemas')"
								:options="schemaOptions"
								label="label"
								trackBy="value"
								:multiple="true"
								:labelOutside="true"
								:placeholder="
									t('openregister', 'Select one or more schemas')
								"
								@update:modelValue="updateScopeSchemas" />
						</template>
					</div>
				</AppTab>

				<!-- Configuration Tab -->
				<AppTab>
					<template #title>
						<Database :size="16" />
						<span>{{ t('openregister', 'Configuration') }}</span>
					</template>

					<div class="form-editor">
						<FormCheckboxField
							:modelValue="configuration.sendCloudEvent !== false"
							:hint="
								t(
									'openregister',
									'Wrap webhook payload in CloudEvents format for better interoperability',
								)
							"
							@update:modelValue="updateSendCloudEvent">
							{{ t('openregister', 'Send as CloudEvent') }}
						</FormCheckboxField>

						<FormCheckboxField
							v-if="!ownerView"
							:modelValue="configuration.waitForResponse === true"
							:hint="
								t(
									'openregister',
									'Wait for webhook response before continuing (required for request/response flows)',
								)
							"
							@update:modelValue="updateWaitForResponse">
							{{ t('openregister', 'Wait for response') }}
						</FormCheckboxField>

						<FormCheckboxField
							v-if="!ownerView"
							:modelValue="configuration.allowPrivateTargets === true"
							:hint="
								t(
									'openregister',
									'Disable the SSRF guard for this webhook so it can deliver to private, loopback or link-local addresses (e.g. http://localhost:8000). Only enable this for local testing.',
								)
							"
							@update:modelValue="updateAllowPrivateTargets">
							{{ t('openregister', 'Allow private/loopback targets') }}
						</FormCheckboxField>

						<FormSelectField
							v-model="selectedRetryPolicy"
							:title="t('openregister', 'Retry policy')"
							:hint="
								t(
									'openregister',
									'How to handle retries for failed webhook deliveries',
								)
							"
							:inputLabel="t('openregister', 'Retry policy')"
							:options="retryPolicyOptions"
							label="label"
							trackBy="value"
							:labelOutside="true"
							:placeholder="t('openregister', 'Select retry policy')"
							@update:modelValue="updateRetryPolicy" />

						<div class="selectField">
							<label class="dialog-label">{{
								t('openregister', 'Payload mapping')
							}}</label>
							<NcSelect
								v-model="selectedMapping"
								:inputLabel="t('openregister', 'Payload mapping')"
								:options="mappingOptions"
								label="label"
								trackBy="value"
								:labelOutside="true"
								:clearable="true"
								:loading="loadingMappings"
								:placeholder="
									t(
										'openregister',
										'No mapping: send the standard payload',
									)
								"
								@update:modelValue="updateMapping" />
							<NcButton :disabled="previewing" @click="previewPayload">
								{{ t('openregister', 'Preview payload') }}
							</NcButton>
							<p v-if="previewError" class="field-hint">
								{{ previewError }}
							</p>
							<p
								v-if="
									preview && !preview.mapped && webhookItem.mapping
								"
								class="field-hint">
								{{
									t(
										'openregister',
										'The mapping could not be applied, so a delivery sends the standard payload shown below.',
									)
								}}
							</p>
							<pre v-if="preview" class="payload-preview">{{
								JSON.stringify(preview.payload, null, 2)
							}}</pre>
						</div>

						<NcTextField
							:label="t('openregister', 'Max retries')"
							placeholder="3"
							:modelValue="webhookItem?.maxRetries?.toString() || '3'"
							type="number"
							min="0"
							max="10"
							@update:modelValue="updateMaxRetries">
							<template #helper-text-message>
								<p>
									{{
										t(
											'openregister',
											'Maximum number of retry attempts for failed deliveries',
										)
									}}
								</p>
							</template>
						</NcTextField>

						<NcTextField
							:label="t('openregister', 'Timeout (seconds)')"
							placeholder="30"
							:modelValue="webhookItem?.timeout?.toString() || '30'"
							type="number"
							min="1"
							max="300"
							@update:modelValue="updateTimeout">
							<template #helper-text-message>
								<p>
									{{
										t(
											'openregister',
											'Request timeout in seconds',
										)
									}}
								</p>
							</template>
						</NcTextField>
					</div>
				</AppTab>

				<!-- Advanced Tab -->
				<AppTab>
					<template #title>
						<Tune :size="16" />
						<span>{{ t('openregister', 'Advanced') }}</span>
					</template>

					<div class="form-editor">
						<NcTextField
							:label="t('openregister', 'Secret')"
							:placeholder="
								t(
									'openregister',
									'Optional webhook secret for signature verification',
								)
							"
							:modelValue="webhookItem?.secret || ''"
							type="password"
							@update:modelValue="updateSecret">
							<template #helper-text-message>
								<p>
									{{
										t(
											'openregister',
											'Secret key for HMAC signature generation (optional)',
										)
									}}
								</p>
							</template>
						</NcTextField>

						<div class="selectField">
							<label class="dialog-label">{{
								t('openregister', 'Headers')
							}}</label>
							<NcTextArea
								:modelValue="headersText"
								:placeholder="headersPlaceholder"
								rows="4"
								@update:modelValue="updateHeaders" />
							<p class="field-hint">
								{{
									t(
										'openregister',
										'Custom HTTP headers (one per line, format: Header-Name: value)',
									)
								}}
							</p>
						</div>

						<div class="selectField">
							<label class="dialog-label">{{
								t('openregister', 'Filters')
							}}</label>
							<NcTextArea
								:modelValue="filtersText"
								:placeholder="filtersPlaceholder"
								rows="4"
								@update:modelValue="updateFilters" />
							<p class="field-hint">
								{{
									t(
										'openregister',
										'Filter webhook triggers by payload properties (one per line, format: key: value)',
									)
								}}
							</p>
						</div>
					</div>
				</AppTab>
			</AppTabs>
		</div>

		<template #actions>
			<CloseCancelButton @click="closeModal" />
			<NcButton
				:disabled="loading || !isValid"
				variant="primary"
				@click="saveWebhook">
				<template #icon>
					<NcLoadingIcon v-if="loading" :size="20" />
					<ContentSave v-else :size="20" />
				</template>
				{{ t('openregister', 'Save') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { showSuccess } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcTextArea,
	NcTextField,
} from '@nextcloud/vue'
import ContentSave from 'vue-material-design-icons/ContentSave.vue'
import Database from 'vue-material-design-icons/Database.vue'
import Tune from 'vue-material-design-icons/Tune.vue'
import Webhook from 'vue-material-design-icons/Webhook.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'
import FormCheckboxField from '../../components/shared/FormCheckboxField.vue'
import FormSelectField from '../../components/shared/FormSelectField.vue'
import SelectOption from '../../components/shared/SelectOption.vue'
import AppTab from '../../components/tabs/AppTab.vue'
import AppTabs from '../../components/tabs/AppTabs.vue'
import SettingsTab from '../../components/tabs/SettingsTab.vue'
import {
	defaultMethodOption,
	storedSelections,
	webhookPayload,
} from '../../services/webhookForm.js'
import {
	navigationStore,
	registerStore,
	schemaStore,
	webhookStore,
} from '../../store/store.js'
import {
	defaultWebhookConfiguration,
	defaultWebhookItem,
	emptyEventCatalogue,
	emptyWebhookSelections,
	httpMethodOptions,
	idleMappingPreview,
	retryPolicyOptions,
} from './webhookDefaults.js'

/**
 * The events a webhook owned by a person may subscribe to (webhooks-for-owners).
 *
 * @type {Array<string>}
 */
export const OWNED_WEBHOOK_EVENTS = [
	'OCA\\OpenRegister\\Event\\ObjectCreatedEvent',
	'OCA\\OpenRegister\\Event\\ObjectUpdatedEvent',
	'OCA\\OpenRegister\\Event\\ObjectDeletedEvent',
]

/**
 * Whether an owned webhook names its scope: at least one event, a register and
 * at least one schema.
 *
 * @param {object|null} webhookItem The webhook being edited
 * @return {boolean} True when the scope is complete
 */
export function ownedScopeComplete(webhookItem) {
	const filters = webhookItem?.filters || {}
	return (
		(webhookItem?.events || []).length > 0
		&& Boolean(filters.register)
		&& schemaListOf(filters).length > 0
	)
}

/**
 * The schemas a webhook's filters name.
 *
 * @param {object} filters The webhook's filters
 * @return {Array} The schemas, or none when the filter is not a list
 */
function schemaListOf(filters) {
	return Array.isArray(filters.schema) ? filters.schema : []
}

/**
 * The id of a register or schema, whether given as an id or as the entity.
 *
 * @param {string|number|object} item The id or the entity
 * @return {string} The id as a string
 */
function scopeId(item) {
	return String(item && typeof item === 'object' ? item.id : item)
}

/**
 * Make sure the form has a webhook to write into.
 *
 * @param {object} vm The modal
 * @return {void}
 */
function ensureWebhookItem(vm) {
	if (!vm.webhookItem) {
		vm.webhookItem = {}
	}
}

/**
 * The event class a select option stands for.
 *
 * @param {object|string|null} value The chosen option or class
 * @return {string|null} The class, or null when nothing is chosen
 */
function eventClassOf(value) {
	return value ? value.value || value : null
}

/**
 * Reset the event property when the event changes.
 *
 * @param {object} vm The modal
 * @return {void}
 */
function resetEventProperty(vm) {
	vm.selectedEventProperty = null
	if (!vm.webhookItem.configuration) {
		vm.webhookItem.configuration = {}
	}
	vm.webhookItem.configuration.eventProperty = null
}

/**
 * The register id of a select option.
 *
 * @param {object|string|null} option The chosen register option
 * @return {string|null} The id, or null when none is chosen
 */
function registerIdOf(option) {
	return option ? String(option.value ?? option) : null
}

/**
 * The webhook's filters scoped to a register; the schemas are chosen again
 * when the register changes.
 *
 * @param {object} webhookItem The webhook being edited
 * @param {string|null} registerId The chosen register id
 * @return {object} The new filters
 */
function scopedFilters(webhookItem, registerId) {
	const filters = { ...(webhookItem.filters || {}) }
	if (registerId === null) {
		delete filters.register
	} else {
		filters.register = registerId
	}
	if (registerChanged(webhookItem, registerId)) {
		filters.schema = []
	}
	return filters
}

/**
 * Whether a register id differs from the one the webhook is scoped to.
 *
 * @param {object} webhookItem The webhook being edited
 * @param {string|null} registerId The chosen register id
 * @return {boolean} True when the register changes
 */
function registerChanged(webhookItem, registerId) {
	return String(webhookItem.filters?.register ?? '') !== String(registerId ?? '')
}

/**
 * The events a webhook may subscribe to: an owner's webhook only to object events.
 *
 * @param {Array<object>} events Every event
 * @param {boolean} ownerView Whether an owner edits the webhook
 * @return {Array<object>} The events to offer
 */
function subscribableEvents(events, ownerView) {
	return ownerView
		? events.filter((event) => OWNED_WEBHOOK_EVENTS.includes(event.class))
		: events
}

/**
 * Fetch the events a webhook can subscribe to.
 *
 * @return {Promise<Array<object>|undefined>} The events
 */
async function fetchWebhookEvents() {
	const response = await axios.get(
		generateUrl('/apps/openregister/api/v1/webhooks/events'),
	)
	return response.data.events
}

/**
 * The select option of a subscribable event.
 *
 * @param {object} event The event
 * @return {object} The option
 */
function eventOption(event) {
	return {
		value: event.class,
		label: `${event.name} (${event.category})`,
		description: event.description,
		category: event.category,
		type: event.type,
		properties: event.properties,
	}
}

export default {
	name: 'EditWebhook',
	components: {
		CnDialog,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		NcTextField,
		NcTextArea,
		AppTabs,
		FormCheckboxField,
		FormSelectField,
		SelectOption,
		AppTab,
		SettingsTab,
		CloseCancelButton,
		ContentSave,
		Database,
		Tune,
		Webhook,
	},

	data() {
		return {
			loading: false,
			error: null,
			activeTab: 0,
			webhookItem: null,
			...emptyWebhookSelections(),
			...idleMappingPreview(),
			configuration: defaultWebhookConfiguration(),
			...emptyEventCatalogue(),
			httpMethodOptions: httpMethodOptions(),
			retryPolicyOptions: retryPolicyOptions(),
		}
	},

	computed: {
		/**
		 * @spec exclude UI accessor — exposes the navigation store to the template.
		 */
		navigationStore() {
			return navigationStore
		},

		/**
		 * Whether the caller is not an administrator, so the webhook is their own:
		 * object events in one register and its schemas, and no interception or
		 * private targets. An unknown user keeps the administrator's form; the
		 * server decides either way.
		 *
		 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
		 * @return {boolean}
		 */
		ownerView() {
			return getCurrentUser()?.isAdmin === false
		},

		isValid() {
			const basics = Boolean(
				this.webhookItem?.name?.trim() && this.webhookItem?.url?.trim(),
			)
			if (!this.ownerView) {
				return basics
			}
			return basics && ownedScopeComplete(this.webhookItem)
		},

		/**
		 * The registers an owner may scope a webhook to.
		 *
		 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
		 * @return {Array<{value: string, label: string}>}
		 */
		registerOptions() {
			return (registerStore?.registerList || []).map((register) => ({
				value: scopeId(register),
				label: register.title || register.name || scopeId(register),
			}))
		},

		/**
		 * The schemas of the chosen register.
		 *
		 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
		 * @return {Array<{value: string, label: string}>}
		 */
		schemaOptions() {
			const registerId = this.webhookItem?.filters?.register
			const register = (registerStore?.registerList || []).find(
				(item) => scopeId(item) === String(registerId),
			)
			if (!register) {
				return []
			}

			const inRegister = (register.schemas || []).map(scopeId)
			return (schemaStore?.schemaList || [])
				.filter((schema) => inRegister.includes(scopeId(schema)))
				.map((schema) => ({
					value: scopeId(schema),
					label: schema.title || schema.name || scopeId(schema),
				}))
		},

		/**
		 * @spec exclude UI accessor — the chosen register as a select option.
		 * @return {object|null}
		 */
		selectedRegisterOption() {
			const registerId = this.webhookItem?.filters?.register
			return (
				this.registerOptions.find(
					(option) => option.value === String(registerId),
				) || null
			)
		},

		/**
		 * @spec exclude UI accessor — the chosen schemas as select options.
		 * @return {Array<object>}
		 */
		selectedSchemaOptions() {
			const chosen = (this.webhookItem?.filters?.schema || []).map(String)
			return this.schemaOptions.filter((option) =>
				chosen.includes(option.value),
			)
		},

		/**
		 * @spec exclude UI display helper — builds event-property select options for the selected event.
		 */
		eventPropertyOptions() {
			if (!this.selectedEvent) {
				return []
			}

			// Get properties from the selected event.
			const event = this.availableEvents.find(
				(e) => e.class === this.selectedEvent,
			)
			if (!event || !event.properties) {
				return []
			}

			return event.properties.map((prop) => ({
				value: prop,
				label: prop,
			}))
		},

		/**
		 * @spec exclude UI display helper — serializes headers object to editable text.
		 */
		headersText() {
			if (
				!this.webhookItem?.headers
				|| typeof this.webhookItem.headers !== 'object'
			) {
				return ''
			}
			return Object.entries(this.webhookItem.headers)
				.map(([key, value]) => `${key}: ${value}`)
				.join('\n')
		},

		// Placeholder strings are defined in script (not in the template attribute
		// expression) because a literal `\n` inside a Vue template expression is
		// compiled into an actual newline character inside a single-quoted JS
		// string in the render function output, producing an "Invalid or
		// unexpected token" SyntaxError that breaks the entire bundle.
		/**
		 * @spec exclude UI display helper — placeholder text for the headers field.
		 */
		headersPlaceholder() {
			return 'X-Custom-Header: value\nAuthorization: Bearer token'
		},

		/**
		 * @spec exclude UI display helper — placeholder text for the filters field.
		 */
		filtersPlaceholder() {
			return 'objectType: object\naction: created'
		},

		/**
		 * @spec exclude UI display helper — serializes filters object to editable text.
		 */
		filtersText() {
			if (
				!this.webhookItem?.filters
				|| typeof this.webhookItem.filters !== 'object'
			) {
				return ''
			}
			return Object.entries(this.webhookItem.filters)
				.map(([key, value]) => {
					if (Array.isArray(value)) {
						return `${key}: ${value.join(', ')}`
					}
					return `${key}: ${value}`
				})
				.join('\n')
		},
	},

	watch: {
		'navigationStore.modal': function (newVal) {
			if (newVal === 'editWebhook') {
				// Modal opened, initialize webhook.
				this.initializeWebhook()
			}
		},
	},

	/**
	 * @spec exclude Vue lifecycle hook — loads events and initializes the webhook form.
	 */
	async created() {
		await Promise.all([
			this.loadAvailableEvents(),
			this.loadMappings(),
			this.loadScopeOptions(),
		])
		this.initializeWebhook()
	},

	methods: {
		/**
		 * @spec openspec/specs/entity-management-modals/spec.md
		 */
		initializeWebhook() {
			// Get webhook item from navigation store transferData or initialize new one.
			const transferData = navigationStore.getTransferData()
			if (transferData && transferData.webhook) {
				this.webhookItem = { ...transferData.webhook }
				this.loadExistingSelections()
			} else {
				this.webhookItem = defaultWebhookItem()
				// Default to POST (find it in options since GET is now first).
				this.selectedMethod = defaultMethodOption(this.httpMethodOptions)
				this.selectedRetryPolicy = this.retryPolicyOptions[0] // 'exponential'
				this.selectedEvent = null
				this.selectedEventProperty = null
			}
		},

		/**
		 * @param {string} value
		 * @spec exclude Form-field binding — sets the webhook name.
		 */
		updateName(value) {
			if (!this.webhookItem) {
				this.webhookItem = {}
			}
			this.webhookItem.name = value
		},

		/**
		 * @param {string} value
		 * @spec exclude Form-field binding — sets the webhook URL.
		 */
		updateUrl(value) {
			if (!this.webhookItem) {
				this.webhookItem = {}
			}
			this.webhookItem.url = value
		},

		/**
		 * @param {object|null} value
		 * @spec exclude Form-field binding — sets the HTTP method.
		 */
		updateMethod(value) {
			if (!this.webhookItem) {
				this.webhookItem = {}
			}
			this.webhookItem.method = value ? value.value : 'POST'
			this.selectedMethod = value
		},

		/**
		 * @param {boolean} value
		 * @spec exclude Form-field binding — sets the enabled flag.
		 */
		updateEnabled(value) {
			if (!this.webhookItem) {
				this.webhookItem = {}
			}
			this.webhookItem.enabled = value
		},

		/**
		 * @param {object|string|null} value
		 * @spec exclude Form-field binding — sets the subscribed event and resets event property.
		 */
		updateEvent(value) {
			ensureWebhookItem(this)
			// Store as array with single event for backend compatibility.
			const eventClass = eventClassOf(value)
			this.webhookItem.events = eventClass ? [eventClass] : []
			this.selectedEvent = eventClass
			if (eventClass) resetEventProperty(this)
		},

		/**
		 * @param {object|null} value
		 * @spec exclude Form-field binding — sets the selected event property.
		 */
		updateEventProperty(value) {
			this.ensureConfiguration().eventProperty = value ? value.value : null
			this.selectedEventProperty = value
		},

		/**
		 * @param {boolean} value
		 * @spec exclude Form-field binding — sets the sendCloudEvent configuration flag.
		 */
		updateSendCloudEvent(value) {
			this.setConfigurationFlag('sendCloudEvent', value)
		},

		/**
		 * @param {boolean} value
		 * @spec exclude Form-field binding — sets the waitForResponse configuration flag.
		 */
		updateWaitForResponse(value) {
			this.setConfigurationFlag('waitForResponse', value)
		},

		/**
		 * @param {boolean} value
		 * @spec exclude Form-field binding — sets the allowPrivateTargets configuration flag.
		 */
		updateAllowPrivateTargets(value) {
			this.setConfigurationFlag('allowPrivateTargets', value)
		},

		/**
		 * @param {string} key The configuration flag.
		 * @param {boolean} value Its new value.
		 * @spec exclude Form-field binding — sets one flag on both copies of the configuration.
		 */
		setConfigurationFlag(key, value) {
			this.configuration[key] = value
			this.ensureConfiguration()[key] = value
		},

		/**
		 * The stored webhook's configuration, created when the form has none yet.
		 *
		 * @return {object} The webhook item's configuration.
		 * @spec exclude Form-field binding — makes sure the webhook item has a configuration.
		 */
		ensureConfiguration() {
			if (!this.webhookItem) {
				this.webhookItem = {}
			}
			if (!this.webhookItem.configuration) {
				this.webhookItem.configuration = {}
			}
			return this.webhookItem.configuration
		},

		/**
		 * @spec openspec/specs/webhook-payload-mapping/spec.md
		 */
		async loadMappings() {
			this.loadingMappings = true
			try {
				const response = await axios.get(
					generateUrl('/apps/openregister/api/v1/mappings'),
					{ params: { _limit: 500 } },
				)
				const rows = response.data?.results || []
				this.mappingOptions = rows.map((mapping) => ({
					value: mapping.id,
					label: mapping.name || String(mapping.id),
				}))
			} catch {
				// No mappings to offer: the select stays empty and a delivery
				// sends the standard payload, which is what an empty select says.
				this.mappingOptions = []
			} finally {
				this.loadingMappings = false
			}
		},

		/**
		 * @param {{value: number}|null} value The chosen mapping, or null when cleared
		 * @spec openspec/specs/webhook-payload-mapping/spec.md
		 */
		updateMapping(value) {
			this.webhookItem.mapping = value ? value.value : null
			this.selectedMapping = value
			this.preview = null
		},

		/**
		 * Render the payload a delivery would send, through the same code path.
		 *
		 * @spec openspec/specs/webhook-payload-mapping/spec.md
		 */
		async previewPayload() {
			this.previewing = true
			this.previewError = null
			try {
				const response = await requestPreview(
					this.webhookItem,
					this.selectedEvent,
				)
				this.preview = response.data
			} catch {
				this.previewError = previewFailedText()
			} finally {
				this.previewing = false
			}
		},

		/**
		 * @param {object|null} value
		 * @spec exclude Form-field binding — sets the retry policy.
		 */
		updateRetryPolicy(value) {
			if (!this.webhookItem) {
				this.webhookItem = {}
			}
			this.webhookItem.retryPolicy = value ? value.value : 'exponential'
			this.selectedRetryPolicy = value
		},

		/**
		 * @param {string|number} value
		 * @spec exclude Form-field binding — sets the max-retries count.
		 */
		updateMaxRetries(value) {
			if (!this.webhookItem) {
				this.webhookItem = {}
			}
			this.webhookItem.maxRetries = parseInt(value) || 3
		},

		/**
		 * @param {string|number} value
		 * @spec exclude Form-field binding — sets the request timeout.
		 */
		updateTimeout(value) {
			if (!this.webhookItem) {
				this.webhookItem = {}
			}
			this.webhookItem.timeout = parseInt(value) || 30
		},

		/**
		 * @param {string} value
		 * @spec exclude Form-field binding — sets the webhook secret.
		 */
		updateSecret(value) {
			if (!this.webhookItem) {
				this.webhookItem = {}
			}
			this.webhookItem.secret = value || null
		},

		/**
		 * @param {string} value
		 * @spec exclude Form-field binding — parses header text into a headers object.
		 */
		updateHeaders(value) {
			if (!this.webhookItem) {
				this.webhookItem = {}
			}
			const headers = {}
			if (value && value.trim()) {
				value.split('\n').forEach((line) => {
					const [key, ...valueParts] = line.split(':')
					if (key && valueParts.length > 0) {
						headers[key.trim()] = valueParts.join(':').trim()
					}
				})
			}
			this.webhookItem.headers = headers
		},

		/**
		 * @param {string} value
		 * @spec exclude Form-field binding — parses filter text into a filters object.
		 */
		updateFilters(value) {
			if (!this.webhookItem) {
				this.webhookItem = {}
			}
			const filters = {}
			if (value && value.trim()) {
				value.split('\n').forEach((line) => {
					const [key, ...valueParts] = line.split(':')
					if (key && valueParts.length > 0) {
						const val = valueParts.join(':').trim()
						// Support comma-separated values for arrays.
						if (val.includes(',')) {
							filters[key.trim()] = val.split(',').map((v) => v.trim())
						} else {
							filters[key.trim()] = val
						}
					}
				})
			}
			this.webhookItem.filters = filters
		},

		/**
		 * Load the registers and schemas an owner scopes a webhook to.
		 *
		 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
		 * @return {Promise<void>}
		 */
		async loadScopeOptions() {
			if (!this.ownerView) {
				return
			}

			try {
				await Promise.all([
					registerStore.refreshRegisterList(),
					schemaStore.refreshSchemaList(),
				])
			} catch {
				// The pickers stay empty and saving stays disabled; the server checks the scope anyway.
			}
		},

		/**
		 * Scope the webhook to a register; its schemas are chosen again.
		 *
		 * @param {object|null} option The chosen register option
		 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
		 */
		updateScopeRegister(option) {
			ensureWebhookItem(this)
			this.webhookItem.filters = scopedFilters(
				this.webhookItem,
				registerIdOf(option),
			)
		},

		/**
		 * Scope the webhook to schemas of its register.
		 *
		 * @param {Array<object>|null} options The chosen schema options
		 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
		 */
		updateScopeSchemas(options) {
			if (!this.webhookItem) {
				this.webhookItem = {}
			}
			this.webhookItem.filters = {
				...(this.webhookItem.filters || {}),
				schema: (options || []).map((option) =>
					String(option.value ?? option),
				),
			}
		},

		/**
		 * @spec exclude Modal data-load plumbing — fetches subscribable webhook events.
		 */
		async loadAvailableEvents() {
			this.loadingEvents = true
			try {
				const all = await fetchWebhookEvents()
				if (all) {
					this.availableEvents = subscribableEvents(all, this.ownerView)
					this.eventOptions = this.availableEvents.map(eventOption)
				}
			} catch (error) {
				console.error('Failed to load available events:', error)
			} finally {
				this.loadingEvents = false
			}
		},

		/**
		 * @param {string} _query
		 * @spec exclude UI event handler — no-op search hook (NcSelect filters internally).
		 */
		searchEvents(_query) {
			// Filter events based on search query.
			// The NcSelect component handles filtering internally.
			// Empty query is handled by the component itself.
		},

		/**
		 * @spec exclude Modal hydration plumbing — maps stored webhook values onto select inputs.
		 */
		loadExistingSelections() {
			if (this.webhookItem) {
				Object.assign(
					this,
					storedSelections(this.webhookItem, {
						mappings: this.mappingOptions,
						methods: this.httpMethodOptions,
						retryPolicies: this.retryPolicyOptions,
					}),
				)
			}
		},

		/**
		 * @spec exclude Modal close plumbing — resets the webhook form and closes the modal.
		 */
		closeModal() {
			navigationStore.setModal(false)
			this.loading = false
			this.error = null
			this.webhookItem = null
			this.selectedMethod = null
			this.selectedEvent = null
			this.selectedEventProperty = null
			this.selectedRetryPolicy = null
			this.configuration = defaultWebhookConfiguration()
		},

		/**
		 * @spec exclude Modal save plumbing — assembles the payload and persists the webhook.
		 */
		async saveWebhook() {
			this.loading = true
			this.error = null

			try {
				await this.storeWebhook()
			} catch (error) {
				console.error('Failed to save webhook:', error)
				this.error =
					error.response?.data?.error
					|| t('openregister', 'Failed to save webhook')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Send the form to the store, say whether the webhook was created or
		 * updated, and close.
		 *
		 * @return {Promise<void>}
		 */
		async storeWebhook() {
			const payload = webhookPayload(this.webhookItem, this.selectedEvent)
			const isUpdate = Boolean(payload.id)

			// The store refreshes webhookStore.webhookList after persisting, so
			// every mounted view picks the change up reactively — no page reload.
			const { data } = await webhookStore.saveWebhook(payload)

			if (data) {
				showSuccess(savedText(isUpdate))
				this.closeModal()
			}
		},
	},
}

/**
 * The notice for a saved webhook.
 *
 * @param {boolean} isUpdate Whether an existing webhook was updated
 * @return {string} The notice
 */
function savedText(isUpdate) {
	return isUpdate
		? t('openregister', 'Webhook updated successfully')
		: t('openregister', 'Webhook created successfully')
}

/**
 * What the form says when the payload cannot be previewed.
 *
 * @return {string} The message
 */
function previewFailedText() {
	return t('openregister', 'Could not preview the payload')
}

/**
 * Ask the server what the webhook would send for its mapping, configuration
 * and event.
 *
 * @param {object} webhookItem The webhook being edited
 * @param {string|null} selectedEvent The chosen event
 * @return {Promise<object>} The axios response
 */
function requestPreview(webhookItem, selectedEvent) {
	return axios.post(generateUrl('/apps/openregister/api/v1/webhooks/preview'), {
		mapping: webhookItem.mapping ?? null,
		configuration: webhookItem.configuration || {},
		event: selectedEvent || undefined,
	})
}
</script>

<style lang="scss" scoped>
@use '../../styles/modals.scss' as *;
@include tab-container-column;

.payload-preview {
	max-height: 240px;
	overflow: auto;
	padding: 8px;
	border-radius: var(--border-radius);
	background: var(--color-background-dark);
	color: var(--color-main-text);
	font-size: 0.8125rem;
}

.option-meta {
	font-size: 0.75rem;
	color: var(--color-text-maxcontrast);
	font-style: italic;
}
</style>

<style lang="scss">
@use '../../styles/modals.scss' as *;

/* Tab styling - must be unscoped to affect Bootstrap Vue components */
@include nav-tabs-link;
</style>
