<template>
	<CnDialog
		:name="dialogTitle"
		size="large"
		:noClose="saving"
		@closing="$emit('close')">
		<form class="avgEditForm" @submit.prevent="onSave">
			<NcTextField
				v-model="form.name"
				:label="t('openregister', 'Name *')"
				required />

			<NcTextField
				v-model="form.code"
				:label="
					t('openregister', 'Code (short readable key, e.g. v-2026-001)')
				" />

			<label class="avgField">
				<span>{{ t('openregister', 'Description') }}</span>
				<textarea v-model="form.description" rows="3" class="avgTextarea" />
			</label>

			<label class="avgField">
				<span>{{ t('openregister', 'Purpose limitation *') }}</span>
				<textarea
					v-model="form.purpose"
					rows="3"
					class="avgTextarea"
					required />
			</label>

			<NcSelect
				v-model="form.legalBasis"
				:options="legalBasisOptions"
				:labelOutside="false"
				:inputLabel="t('openregister', 'Legal basis *')"
				:reduce="(o) => o.value"
				required />

			<NcTextField
				v-model="form.retentionPeriod"
				:label="
					t(
						'openregister',
						'Retention period (ISO-8601 duration, e.g. P10Y, P30D)',
					)
				" />

			<NcSelect
				v-model="form.status"
				:options="statusOptions"
				:labelOutside="false"
				:inputLabel="t('openregister', 'Status')"
				:reduce="(o) => o.value" />

			<label class="avgField">
				<span>{{
					t('openregister', 'Categories of data subjects (one per line)')
				}}</span>
				<textarea
					v-model="dataSubjectCategoriesText"
					rows="3"
					class="avgTextarea" />
			</label>

			<label class="avgField">
				<span>{{
					t('openregister', 'Categories of personal data (one per line)')
				}}</span>
				<textarea
					v-model="personalDataCategoriesText"
					rows="3"
					class="avgTextarea" />
			</label>

			<label class="avgField">
				<span>{{ t('openregister', 'Technical measures') }}</span>
				<textarea
					v-model="form.technicalMeasures"
					rows="3"
					class="avgTextarea" />
			</label>

			<label class="avgField">
				<span>{{ t('openregister', 'Organisational measures') }}</span>
				<textarea
					v-model="form.organisationalMeasures"
					rows="3"
					class="avgTextarea" />
			</label>

			<AvgFormFooter
				:error="error"
				:saving="saving"
				:submitLabel="
					editedActivity()
						? t('openregister', 'Save changes')
						: t('openregister', 'Create')
				"
				@close="$emit('close')" />
		</form>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { NcSelect, NcTextField } from '@nextcloud/vue'
import AvgFormFooter from './AvgFormFooter.vue'
import {
	LEGAL_BASIS_VOCABULARY,
	STATUS_VOCABULARY,
} from '../../store/modules/avg.js'
import { avgStore } from '../../store/store.js'

/**
 * The Art-30 defaults of a new processing activity, one fresh copy per call.
 *
 * @return {object} The default value per form field
 */
function activityDefaults() {
	return {
		name: '',
		code: '',
		description: '',
		purpose: '',
		legalBasis: 'public_task',
		retentionPeriod: '',
		status: 'concept',
		dataSubjectCategories: [],
		personalDataCategories: [],
		technicalMeasures: '',
		organisationalMeasures: '',
	}
}

export default {
	name: 'EditActivityDialog',

	components: {
		AvgFormFooter,
		CnDialog,
		NcTextField,
		NcSelect,
	},

	props: {
		/**
		 * The activity to edit; null to create one.
		 */
		activity: {
			type: Object,
			default: null,
		},

		/**
		 * The activity to edit as a record-list row action passes it, when
		 * the dialog is opened from the declared AVG page (`open-modal`).
		 */
		row: {
			type: Object,
			default: null,
		},
	},

	emits: ['close', 'saved'],

	data() {
		return {
			form: this.makeForm(this.editedActivity()),
			saving: false,
			error: null,
		}
	},

	computed: {
		/**
		 * @spec exclude Presentation glue: edit-vs-create dialog title string; no standalone behavioural contract.
		 */
		dialogTitle() {
			return this.editedActivity()
				? t('openregister', 'Edit processing activity')
				: t('openregister', 'New processing activity')
		},

		/**
		 * @spec exclude Presentation glue: maps the legalBasis vocabulary to select options; no standalone behavioural contract.
		 */
		legalBasisOptions() {
			return LEGAL_BASIS_VOCABULARY.map((v) => ({
				value: v,
				label: v.replace(/_/g, ' '),
			}))
		},

		/**
		 * @spec exclude Presentation glue: maps the status vocabulary to select options; no standalone behavioural contract.
		 */
		statusOptions() {
			return STATUS_VOCABULARY.map((v) => ({ value: v, label: v }))
		},

		dataSubjectCategoriesText: {
			/**
			 * @spec exclude Presentation glue: textarea getter joining a string array into newline-separated text; no standalone behavioural contract.
			 */
			get() {
				return Array.isArray(this.form.dataSubjectCategories)
					? this.form.dataSubjectCategories.join('\n')
					: ''
			},

			/**
			 * @param value
			 * @spec exclude Presentation glue: textarea setter splitting newline text into a trimmed string array; no standalone behavioural contract.
			 */
			set(value) {
				this.form.dataSubjectCategories = (value ?? '')
					.split('\n')
					.map((s) => s.trim())
					.filter((s) => s !== '')
			},
		},

		personalDataCategoriesText: {
			/**
			 * @spec exclude Presentation glue: textarea getter joining a string array into newline-separated text; no standalone behavioural contract.
			 */
			get() {
				return Array.isArray(this.form.personalDataCategories)
					? this.form.personalDataCategories.join('\n')
					: ''
			},

			/**
			 * @param value
			 * @spec exclude Presentation glue: textarea setter splitting newline text into a trimmed string array; no standalone behavioural contract.
			 */
			set(value) {
				this.form.personalDataCategories = (value ?? '')
					.split('\n')
					.map((s) => s.trim())
					.filter((s) => s !== '')
			},
		},
	},

	methods: {
		/**
		 * The activity being edited: the `activity` prop, else the record-list
		 * `row`; null when a new activity is created.
		 *
		 * @return {object|null} The activity, or null
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		editedActivity() {
			return this.activity ?? this.row ?? null
		},

		/**
		 * Seed the form from an existing activity or with Art-30 defaults.
		 *
		 * @param activity
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		makeForm(activity) {
			return Object.fromEntries(
				Object.entries(activityDefaults()).map(([field, fallback]) => [
					field,
					activity?.[field] ?? fallback,
				]),
			)
		},

		/**
		 * Strip empty optional fields before writing the activity.
		 *
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		buildPayload() {
			const payload = { ...this.form }
			// Strip empty optional fields so we don't override server-side defaults.
			Object.keys(payload).forEach((k) => {
				if (payload[k] === '' || payload[k] === null) delete payload[k]
			})
			return payload
		},

		/**
		 * Dispatch create vs update of the processing activity against avgStore.
		 *
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		async onSave() {
			this.saving = true
			this.error = null
			try {
				await this.storeActivity()
				this.$emit('saved')
				// The declared AVG page's record lists reload on this channel,
				// and the app root closes a modal it mounted on `close`.
				emit('cn:page:refresh', {})
				this.$emit('close')
			} catch (e) {
				this.error = avgStore.getError ?? e.message ?? 'Save failed'
			} finally {
				this.saving = false
			}
		},

		/**
		 * Update the activity being edited, or create a new one.
		 *
		 * @return {Promise<object>} The store's answer
		 * @spec openspec/specs/avg-verwerkingsregister/spec.md
		 */
		storeActivity() {
			const edited = this.editedActivity()
			if (edited) {
				return avgStore.updateActivity(
					edited.uuid,
					this.buildPayload(),
				)
			}
			return avgStore.createActivity(this.buildPayload())
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/dialogs.scss' as *;

.avgEditForm {
	display: flex;
	flex-direction: column;
	gap: 12px;
	padding: 16px;
}

.avgField {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.avgField span {
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.avgTextarea {
	width: 100%;
	min-height: 60px;
	padding: 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	font: inherit;
	resize: vertical;
}
</style>
