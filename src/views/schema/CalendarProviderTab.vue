<script setup>
import { translate as t } from '@nextcloud/l10n'
</script>

<template>
	<div class="calendarProviderTab">
		<h3>{{ t('openregister', 'Calendar provider configuration') }}</h3>
		<p class="description">
			{{
				t(
					'openregister',
					'Configure this schema to surface objects as events in the Nextcloud Calendar app.',
				)
			}}
		</p>

		<!-- Enable toggle -->
		<div class="fieldRow">
			<NcCheckboxRadioSwitch
				:modelValue="localConfig.enabled"
				type="switch"
				@update:modelValue="localConfig.enabled = $event">
				{{ t('openregister', 'Enable calendar provider') }}
			</NcCheckboxRadioSwitch>
		</div>

		<template v-if="localConfig.enabled">
			<!-- Display name -->
			<div class="fieldRow">
				<label for="cal-displayName">{{
					t('openregister', 'Display name')
				}}</label>
				<NcTextField
					id="cal-displayName"
					v-model="localConfig.displayName"
					:placeholder="
						schema?.title || t('openregister', 'Calendar name')
					"
					:labelOutside="true" />
			</div>

			<!-- Color picker -->
			<div class="fieldRow">
				<label for="cal-color">{{ t('openregister', 'Color') }}</label>
				<NcColorPicker v-model="localConfig.color">
					<NcButton>
						<template #icon>
							<CircleIcon
								:size="20"
								:fillColor="localConfig.color || '#0082C9'" />
						</template>
						{{ localConfig.color || '#0082C9' }}
					</NcButton>
				</NcColorPicker>
			</div>

			<!-- DTSTART field -->
			<div class="fieldRow">
				<label for="cal-dtstart"
					>{{ t('openregister', 'Start date field') }} *</label
				>
				<NcSelect
					id="cal-dtstart"
					v-model="localConfig.dtstart"
					:inputLabel="t('openregister', 'Start date field')"
					:options="datePropertyOptions"
					:placeholder="t('openregister', 'Select a date property')" />
			</div>

			<!-- DTEND field -->
			<div class="fieldRow">
				<label for="cal-dtend">{{
					t('openregister', 'End date field')
				}}</label>
				<NcSelect
					id="cal-dtend"
					v-model="localConfig.dtend"
					:inputLabel="t('openregister', 'End date field')"
					:options="datePropertyOptions"
					:placeholder="t('openregister', 'Optional end date property')" />
			</div>

			<!-- Title template -->
			<div class="fieldRow">
				<label for="cal-title"
					>{{ t('openregister', 'Title template') }} *</label
				>
				<NcTextField
					id="cal-title"
					v-model="localConfig.titleTemplate"
					:placeholder="t('openregister', '{property} - {other}')" />
				<small class="hint">
					{{ t('openregister', 'Available placeholders:') }}
					<span
						v-for="prop in propertyNames"
						:key="prop"
						class="placeholder">
						{{ '{' + prop + '}' }}
					</span>
				</small>
			</div>

			<!-- Description template -->
			<div class="fieldRow">
				<label for="cal-desc">{{
					t('openregister', 'Description template')
				}}</label>
				<textarea
					id="cal-desc"
					v-model="localConfig.descriptionTemplate"
					class="ncTextarea"
					rows="3"
					:placeholder="
						t('openregister', 'Optional event description template')
					" />
			</div>

			<!-- Location field -->
			<div class="fieldRow">
				<label for="cal-location">{{
					t('openregister', 'Location field')
				}}</label>
				<NcSelect
					id="cal-location"
					v-model="localConfig.locationField"
					:inputLabel="t('openregister', 'Location field')"
					:options="stringPropertyOptions"
					:placeholder="t('openregister', 'Optional location property')" />
			</div>

			<!-- All day toggle -->
			<div class="fieldRow">
				<NcCheckboxRadioSwitch
					:modelValue="localConfig.allDay"
					:indeterminate="
						localConfig.allDay === null
						|| localConfig.allDay === undefined
					"
					type="switch"
					@update:modelValue="localConfig.allDay = $event">
					{{ t('openregister', 'All-day events') }}
				</NcCheckboxRadioSwitch>
				<small class="hint">
					{{
						t(
							'openregister',
							'Leave off for auto-detection from property format.',
						)
					}}
				</small>
			</div>

			<!-- Save button -->
			<div class="fieldRow actions">
				<SaveButton
					:saving="saving"
					:disabled="!isValid || saving"
					@click="save" />
			</div>
		</template>
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcColorPicker,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import CircleIcon from 'vue-material-design-icons/Circle.vue'
import SaveButton from '../../components/shared/SaveButton.vue'
import { schemaStore } from '../../store/store.js'

/**
 * The calendar provider configuration of a schema that has none: off, with
 * the default colour and no fields mapped.
 *
 * @return {object} A fresh configuration
 */
function emptyCalendarProvider() {
	return {
		enabled: false,
		displayName: '',
		color: '#0082C9',
		dtstart: null,
		dtend: null,
		titleTemplate: '',
		descriptionTemplate: '',
		locationField: null,
		allDay: null,
	}
}

export default {
	name: 'CalendarProviderTab',
	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		NcColorPicker,
		NcSelect,
		NcTextField,
		CircleIcon,
		SaveButton,
	},

	props: {
		schema: {
			type: Object,
			required: true,
		},
	},

	data() {
		return {
			saving: false,
			localConfig: emptyCalendarProvider(),
		}
	},

	computed: {
		/**
		 * Property names available for placeholders
		 *
		 * @spec exclude UI plumbing — derived select-option list
		 * @return {string[]}
		 */
		propertyNames() {
			if (!this.schema?.properties) {
				return []
			}
			return Object.keys(this.schema.properties)
		},

		/**
		 * Date/datetime properties for dtstart/dtend selectors
		 *
		 * @spec exclude UI plumbing — derived select-option list
		 * @return {string[]}
		 */
		datePropertyOptions() {
			if (!this.schema?.properties) {
				return []
			}
			return Object.entries(this.schema.properties)
				.filter(([, def]) => {
					const format = def?.format || ''
					const type = def?.type || ''
					return (
						format === 'date'
						|| format === 'date-time'
						|| type === 'date'
					)
				})
				.map(([key]) => key)
		},

		/**
		 * String properties for location selector
		 *
		 * @spec exclude UI plumbing — derived select-option list
		 * @return {string[]}
		 */
		stringPropertyOptions() {
			if (!this.schema?.properties) {
				return []
			}
			return Object.entries(this.schema.properties)
				.filter(([, def]) => def?.type === 'string')
				.map(([key]) => key)
		},

		/**
		 * Validation: dtstart and titleTemplate required when enabled
		 *
		 * @spec exclude UI plumbing — derived form-validity flag for display
		 * @return {boolean}
		 */
		isValid() {
			if (!this.localConfig.enabled) {
				return true
			}
			return !!this.localConfig.dtstart && !!this.localConfig.titleTemplate
		},
	},

	watch: {
		schema: {
			/**
			 * Reload the calendar config when the schema prop changes.
			 *
			 * @param {object} newSchema The new schema.
			 * @spec exclude UI plumbing — prop watch handler
			 * @return {void}
			 */
			handler(newSchema) {
				if (newSchema) {
					this.loadConfig(newSchema)
				}
			},

			immediate: true,
		},
	},

	methods: {
		/**
		 * Load calendar provider config from schema configuration
		 *
		 * @param {object} schema The schema object
		 * @spec openspec/specs/calendar-integration/spec.md
		 */
		loadConfig(schema) {
			const config = schema?.configuration?.calendarProvider || {}
			this.localConfig = {
				...filledOrDefault(config, providerDefaults()),
				allDay: config.allDay ?? null,
			}
		},

		/**
		 * Save the calendar provider configuration via schema update and tell the admin how it went
		 *
		 * @spec openspec/specs/calendar-provider/spec.md#scenario-saving-configuration-updates-schema
		 * @return {Promise<void>}
		 */
		async save() {
			this.saving = true
			try {
				await schemaStore.saveSchema(this.schemaWithProvider())
				showSuccess(t('openregister', 'Configuration saved'))
			} catch (error) {
				this.reportSaveFailure(error)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Log a failed save and tell the admin why it failed
		 *
		 * @spec openspec/specs/calendar-provider/spec.md#scenario-saving-configuration-updates-schema
		 * @param {Error} error The failure
		 * @return {void}
		 */
		reportSaveFailure(error) {
			console.error('Failed to save calendar provider config:', error)
			showError(
				t('openregister', 'Failed to save configuration: {error}', {
					error: error?.message ?? String(error),
				}),
			)
		},

		/**
		 * The schema with the edited calendar provider configuration merged
		 * into its configuration.
		 *
		 * @spec exclude UI plumbing — calendar provider save payload
		 * @return {object} The schema to save
		 */
		schemaWithProvider() {
			return {
				...this.schema,
				configuration: {
					...(this.schema.configuration || {}),
					calendarProvider: { ...this.localConfig },
				},
			}
		},
	},
}

/**
 * The calendar provider settings a schema starts from, without `allDay`
 * (which keeps an explicit false).
 *
 * @return {object} The default per setting
 */
function providerDefaults() {
	return {
		enabled: false,
		displayName: '',
		color: '#0082C9',
		dtstart: null,
		dtend: null,
		titleTemplate: '',
		descriptionTemplate: '',
		locationField: null,
	}
}

/**
 * Each default's setting from the stored config when it is truthy, else
 * the default.
 *
 * @param {object} config The stored settings
 * @param {object} defaults The default per setting
 * @return {object} The settings
 */
function filledOrDefault(config, defaults) {
	return Object.fromEntries(
		Object.entries(defaults).map(([key, fallback]) => [
			key,
			config[key] || fallback,
		]),
	)
}
</script>

<style lang="scss" scoped>
.calendarProviderTab {
	padding: 20px;
	max-width: 700px;

	.description {
		color: var(--color-text-maxcontrast);
		margin-bottom: 20px;
	}

	.fieldRow {
		margin-bottom: 16px;

		label {
			display: block;
			font-weight: bold;
			margin-bottom: 4px;
		}

		&.actions {
			margin-top: 24px;
		}
	}

	.hint {
		display: block;
		margin-top: 4px;
		color: var(--color-text-maxcontrast);
		font-size: 0.9em;
	}

	.placeholder {
		display: inline-block;
		background: var(--color-background-dark);
		border-radius: 3px;
		padding: 1px 4px;
		margin: 2px;
		font-family: monospace;
		font-size: 0.85em;
	}

	.ncTextarea {
		width: 100%;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius);
		padding: 8px;
		font-family: inherit;
		resize: vertical;
	}
}
</style>
