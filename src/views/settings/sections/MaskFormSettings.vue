<!--
  The mask form per entity type of the anonymisation settings (REQ-PIS-010):
  per detected type, whether the anonymised copy shows the placeholder or a
  masked part of the value. Emits the whole `anonymisation.maskForms` map on
  every change; the parent saves it.

  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<div class="mask-forms" data-testid="mask-forms">
		<p class="mask-forms__description">
			{{
				t(
					'openregister',
					'How a detected value appears in the anonymised copy. A form that would show too much of a value falls back to the placeholder.',
				)
			}}
		</p>
		<div
			v-for="row in rows"
			:key="row.type"
			class="mask-forms__row"
			:data-testid="`mask-form-${row.type}`">
			<span class="mask-forms__type">{{ typeLabel(row.type) }}</span>
			<NcSelect
				:modelValue="optionFor(row)"
				:options="optionsFor(row.type)"
				:inputLabel="typeLabel(row.type)"
				:labelOutside="true"
				:clearable="false"
				:disabled="disabled"
				label="label"
				class="mask-forms__form"
				@update:modelValue="(option) => setForm(row, option)" />
			<NcTextField
				v-if="counted(row.form)"
				:modelValue="String(row.n)"
				:label="t('openregister', 'Characters to keep')"
				:disabled="disabled"
				type="number"
				min="1"
				class="mask-forms__keep"
				:data-testid="`mask-form-${row.type}-keep`"
				@update:modelValue="(value) => setKeep(row, value)" />
		</div>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcSelect, NcTextField } from '@nextcloud/vue'
import {
	COUNTED_FORMS,
	DEFAULT_KEEP,
	MASK_FORM_TYPES,
	maskFormsFromRows,
	rowsFromMaskForms,
} from './maskForms.js'

/**
 * Per detected type, the form the anonymised copy shows.
 *
 * @spec openspec/changes/archive/2026-12-07-anonymisation-placeholder-id-scope/tasks.md#task-9.5
 */
export default {
	name: 'MaskFormSettings',

	components: { NcSelect, NcTextField },

	props: {
		/** The stored `anonymisation.maskForms`; null until it is loaded. */
		value: { type: Object, default: null },
		/** Lock the controls, for example while the stored settings load. */
		disabled: { type: Boolean, default: false },
	},

	emits: ['change'],

	data() {
		return { rows: rowsFromMaskForms(this.value) }
	},

	watch: {
		/**
		 * Take over the stored mask forms when they change.
		 *
		 * @param {object} stored The stored mask forms
		 * @spec openspec/changes/archive/2026-12-07-anonymisation-placeholder-id-scope/tasks.md#task-9.5
		 */
		value(stored) {
			this.rows = rowsFromMaskForms(stored)
		},
	},

	methods: {
		t,

		/**
		 * The label of an entity type.
		 *
		 * @param {string} type The entity type
		 * @return {string} The label
		 * @spec openspec/changes/archive/2026-12-07-anonymisation-placeholder-id-scope/tasks.md#task-9.5
		 */
		typeLabel(type) {
			const entry = MASK_FORM_TYPES.find(
				(candidate) => candidate.type === type,
			)
			return entry.translate ? t('openregister', entry.label) : entry.label
		},

		/**
		 * The forms an entity type may take, as select options.
		 *
		 * @param {string} type The entity type
		 * @return {Array<{id: string, label: string}>} The options
		 * @spec openspec/changes/archive/2026-12-07-anonymisation-placeholder-id-scope/tasks.md#task-9.5
		 */
		optionsFor(type) {
			const labels = {
				placeholder: t('openregister', 'Placeholder only'),
				first: t('openregister', 'Keep the first characters'),
				last: t('openregister', 'Keep the last characters'),
				'email-local': t('openregister', 'Hide the part before the @'),
				generalise: t('openregister', 'Keep only the year or postcode area'),
			}
			return MASK_FORM_TYPES.find((entry) => entry.type === type).forms.map(
				(id) => ({ id, label: labels[id] }),
			)
		},

		/**
		 * The selected option of a row.
		 *
		 * @param {object} row The row
		 * @return {object} The option
		 * @spec openspec/changes/archive/2026-12-07-anonymisation-placeholder-id-scope/tasks.md#task-9.5
		 */
		optionFor(row) {
			return this.optionsFor(row.type).find((option) => option.id === row.form)
		},

		/**
		 * Whether a form keeps a number of characters.
		 *
		 * @param {string} form The form
		 * @return {boolean} True for first and last
		 * @spec openspec/changes/archive/2026-12-07-anonymisation-placeholder-id-scope/tasks.md#task-9.5
		 */
		counted(form) {
			return COUNTED_FORMS.includes(form)
		},

		/**
		 * Choose a row's form and emit the map.
		 *
		 * @param {object} row The row
		 * @param {object|null} option The chosen option
		 * @return {void}
		 * @spec openspec/changes/archive/2026-12-07-anonymisation-placeholder-id-scope/tasks.md#task-9.5
		 */
		setForm(row, option) {
			if (!option) {
				return
			}
			row.form = option.id
			if (this.counted(row.form) && !(row.n >= 1)) {
				row.n = DEFAULT_KEEP
			}
			this.emitChange()
		},

		/**
		 * Set how many characters a row keeps and emit the map.
		 *
		 * @param {object} row The row
		 * @param {string} value The typed count
		 * @return {void}
		 * @spec openspec/changes/archive/2026-12-07-anonymisation-placeholder-id-scope/tasks.md#task-9.5
		 */
		setKeep(row, value) {
			const keep = Number.parseInt(value, 10)
			if (!Number.isInteger(keep) || keep < 1) {
				return
			}
			row.n = keep
			this.emitChange()
		},

		/**
		 * Emit the map the rows describe.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-12-07-anonymisation-placeholder-id-scope/tasks.md#task-9.5
		 */
		emitChange() {
			/**
			 * The mask forms to save.
			 *
			 * @type {object}
			 */
			this.$emit('change', maskFormsFromRows(this.rows, this.value))
		},
	},
}
</script>

<style scoped>
.mask-forms__description {
	color: var(--color-text-maxcontrast);
	font-size: 12px;
	margin-top: 4px;
}

.mask-forms__row {
	display: flex;
	align-items: flex-end;
	gap: var(--default-grid-baseline, 4px)
		calc(var(--default-grid-baseline, 4px) * 3);
	margin-block: calc(var(--default-grid-baseline, 4px) * 2);
	flex-wrap: wrap;
}

.mask-forms__type {
	min-width: 140px;
	padding-block-end: calc(var(--default-grid-baseline, 4px) * 2);
	font-weight: bold;
}

.mask-forms__form {
	min-width: 260px;
}

.mask-forms__keep {
	max-width: 160px;
}
</style>
