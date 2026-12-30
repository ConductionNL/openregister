<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -->
<template>
	<CnDialog
		:name="t('openregister', 'Resolve conflicts')"
		size="large"
		:noClose="saving"
		@closing="$emit('close')">
		<!-- eslint-disable @nextcloud/no-deprecated-library-props -- NcRadioGroup migration is a separate change -->
		<div class="conflictResolution">
			<template v-if="conflicts.length === 0">
				<NcEmptyContent
					:name="t('openregister', 'No conflicts to resolve')"
					:description="
						t(
							'openregister',
							'Every attribute across the linked sources already agrees, or has only one source.',
						)
					">
					<template #icon>
						<CheckCircleOutline :size="48" />
					</template>
				</NcEmptyContent>
			</template>

			<template v-else>
				<NcNoteCard type="info">
					{{
						t(
							'openregister',
							'Choose the authoritative value for each conflicting attribute, then save.',
						)
					}}
				</NcNoteCard>

				<div
					v-for="conflict in conflicts"
					:key="conflict.attribute"
					class="conflictRow"
					data-testid="conflict-row">
					<h4>{{ conflict.attribute }}</h4>

					<NcSelect
						v-model="selections[conflict.attribute]"
						data-testid="mdm-conflict-source-select"
						:options="conflict.options"
						:inputLabel="
							t('openregister', 'Winning source for {attribute}', {
								attribute: conflict.attribute,
							})
						"
						:clearable="false"
						label="label"
						@update:modelValue="handleSelectionChange" />

					<div class="conflictRow__outcome">
						<NcCheckboxRadioSwitch
							v-model="outcomes[conflict.attribute]"
							:buttonVariant="true"
							value="persistent"
							:name="'outcome_' + conflict.attribute"
							type="radio"
							buttonVariantGrouped="horizontal">
							{{ t('openregister', 'Persistent (trust rule)') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							v-model="outcomes[conflict.attribute]"
							:buttonVariant="true"
							value="one-off"
							:name="'outcome_' + conflict.attribute"
							type="radio"
							buttonVariantGrouped="horizontal">
							{{ t('openregister', 'One-off (this record only)') }}
						</NcCheckboxRadioSwitch>
					</div>
				</div>

				<NcTextField
					v-model="rationale"
					:label="t('openregister', 'Rationale (optional)')"
					:placeholder="
						t('openregister', 'Why is this the authoritative value?')
					" />

				<NcNoteCard v-if="error" type="error">
					{{ error }}
				</NcNoteCard>
			</template>
		</div>

		<template #actions>
			<NcButton :disabled="saving" @click="$emit('close')">
				{{ t('openregister', 'Cancel') }}
			</NcButton>
			<NcButton
				v-if="conflicts.length > 0"
				variant="primary"
				data-testid="mdm-conflict-save"
				:disabled="!canSave"
				@click="save">
				<template #icon>
					<NcLoadingIcon v-if="saving" :size="20" />
				</template>
				{{ t('openregister', 'Save') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcEmptyContent,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import CheckCircleOutline from 'vue-material-design-icons/CheckCircleOutline.vue'
import { qualityStore } from '../../store/store.js'

/**
 * The first list on an object whose entries are all source records.
 *
 * @param {object} object The master object
 * @return {Array<object>} The list, or none
 */
function firstSourceList(object) {
	for (const value of Object.values(object)) {
		if (isSourceList(value)) {
			return value
		}
	}
	return []
}

/**
 * Whether a value is a non-empty list of source records.
 *
 * @param {*} value The value
 * @return {boolean} True when every entry names its source system
 */
function isSourceList(value) {
	return (
		Array.isArray(value)
		&& value.length > 0
		&& value.every(
			(entry) => entry && typeof entry === 'object' && 'sourceSystem' in entry,
		)
	)
}

/**
 * The filled-in attribute values a source record gives, with its source.
 *
 * @param {object} record The source record
 * @return {Array<{attribute: string, value: *, sourceSystem: string}>} The values
 */
function filledValuesOf(record) {
	const sourceSystem = record.sourceSystem ?? ''
	const values = attributeValuesOf(record)
	if (!values) return []
	return Object.entries(values)
		.filter(([, value]) => isFilled(value))
		.map(([attribute, value]) => ({ attribute, value, sourceSystem }))
}

/**
 * The attribute values a source record carries, its values else its mapped
 * attributes; null when that is not an object.
 *
 * @param {object} record The source record
 * @return {object|null} The values by attribute
 */
function attributeValuesOf(record) {
	const values = record.values ?? record.mappedAttributes ?? {}
	return values && typeof values === 'object' ? values : null
}

/**
 * Whether an attribute value is filled in.
 *
 * @param {*} value The value
 * @return {boolean} False for null, undefined and the empty string
 */
function isFilled(value) {
	return value !== null && value !== undefined && value !== ''
}

/**
 * Stringify a source value for the select option label.
 *
 * @param {*} value Raw attribute value.
 * @return {string} The text.
 */
function displayValue(value) {
	if (typeof value === 'object') return JSON.stringify(value)
	return String(value)
}

/**
 * Add a source's value to its attribute's options, once per distinct value;
 * the first source to give a value names it.
 *
 * @param {object} perAttribute The options per attribute, by value key
 * @param {{attribute: string, value: *, sourceSystem: string}} candidate The value
 * @return {void}
 */
function addConflictOption(perAttribute, { attribute, value, sourceSystem }) {
	if (!perAttribute[attribute]) perAttribute[attribute] = new Map()
	const key = JSON.stringify(value)
	if (!perAttribute[attribute].has(key)) {
		perAttribute[attribute].set(key, {
			id: `${attribute}::${sourceSystem}::${key}`,
			label: `${displayValue(value)} (${sourceSystem})`,
			value,
			sourceSystem,
		})
	}
}

/**
 * The attributes the sources give more than one value for, with those values.
 *
 * @param {object} perAttribute The options per attribute, by value key
 * @return {Array<{attribute: string, options: Array<object>}>} The conflicts
 */
function disagreeing(perAttribute) {
	return Object.entries(perAttribute)
		.filter(([, options]) => options.size > 1)
		.map(([attribute, options]) => ({
			attribute,
			options: Array.from(options.values()),
		}))
}

/**
 * A field of an object's metadata, else the same field on the object itself.
 *
 * @param {object|null} object The object
 * @param {string} field 'register' or 'schema'
 * @return {string|number|undefined} The value
 */
function objectField(object, field) {
	return object?.['@self']?.[field] ?? object?.[field]
}

/**
 * Steward-facing conflict-resolution modal (ADR-045 #E). Computes, per
 * attribute, the set of DISAGREEING values across the master object's linked
 * source records (attributes with a single value, or full agreement, are
 * never listed). For each conflict the steward picks the authoritative
 * source/value and an outcome:
 *   - persistent: writes a `trustConfiguration` row via the generic
 *     `/api/objects` CRUD surface (no bespoke endpoint) so future
 *     resolutions for the same tuple honour the rule.
 *   - one-off: calls the survivorship override endpoint to pin just this
 *     object's attribute, leaving trust rules untouched.
 *
 * Generalises pipelinq's `MdmConflictResolutionModal.vue` conflict-detection
 * logic (group source values per attribute, keep >1 distinct value) onto
 * OpenRegister's object/source shape, and adds the one-off outcome pipelinq
 * did not have (design.md).
 */
export default {
	name: 'MdmConflictResolutionModal',

	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		CnDialog,
		NcEmptyContent,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		NcTextField,
		CheckCircleOutline,
	},

	props: {
		/**
		 * The master object (golden record) being resolved. Must carry an id;
		 * its linked source records are read from `object.sources` (or the
		 * first array-valued field whose entries look like source records —
		 * `{sourceSystem, values|mappedAttributes}` — mirroring the
		 * resolver's own tolerance for the configurable `sourceLinkField`).
		 */
		object: {
			type: Object,
			required: true,
		},

		/**
		 * Entity type used when persisting a trust-configuration row. Falls
		 * back to `object.entityType` / `object['@self']?.schema` when omitted.
		 */
		entityType: {
			type: String,
			default: '',
		},
	},

	emits: ['close', 'saved'],

	data() {
		return {
			selections: {},
			outcomes: {},
			rationale: '',
			saving: false,
			error: '',
		}
	},

	computed: {
		/**
		 * Resolve the linked source records defensively from the object
		 * payload: an explicit `sources` array, or the first array-valued
		 * field whose entries look like source records.
		 *
		 * @spec openspec/specs/mdm-conflict-resolution-ui/spec.md#requirement-conflict-resolution-modal-surfaces-disagreeing-sources-per-attribute
		 * @return {Array<object>}
		 */
		sourceRecords() {
			if (!this.object || typeof this.object !== 'object') return []
			if (Array.isArray(this.object.sources))
				return this.object.sources.filter(
					(entry) => entry && typeof entry === 'object',
				)

			return firstSourceList(this.object)
		},

		/**
		 * Compute, per attribute, the set of distinct non-empty values
		 * supplied by the linked sources. Only attributes with MORE THAN ONE
		 * distinct value are conflicts.
		 *
		 * @spec openspec/specs/mdm-conflict-resolution-ui/spec.md#scenario-only-disagreeing-attributes-are-listed
		 * @return {Array<{attribute: string, options: Array<{id: string, label: string, value: *, sourceSystem: string}>}>}
		 */
		conflicts() {
			const perAttribute = {}

			for (const record of this.sourceRecords) {
				for (const candidate of filledValuesOf(record)) {
					addConflictOption(perAttribute, candidate)
				}
			}

			return disagreeing(perAttribute)
		},

		/**
		 * Save is enabled once every listed conflict has a selected winner.
		 *
		 * @spec openspec/specs/mdm-conflict-resolution-ui/spec.md#scenario-selecting-a-winning-source-enables-save
		 * @return {boolean}
		 */
		canSave() {
			if (this.saving) return false
			if (this.conflicts.length === 0) return false
			return this.conflicts.every((conflict) =>
				Boolean(this.selections[conflict.attribute]),
			)
		},
	},

	watch: {
		conflicts: {
			immediate: true,
			handler(list) {
				for (const conflict of list) {
					if (!(conflict.attribute in this.selections))
						this.selections[conflict.attribute] = null
					if (!(conflict.attribute in this.outcomes))
						this.outcomes[conflict.attribute] = 'persistent'
				}
			},
		},
	},

	methods: {
		/**
		 * No-op change handler kept for template symmetry with other
		 * NcSelect usages in this store's modals; `canSave` already reacts
		 * to `selections` via Vue's reactivity.
		 *
		 * @spec exclude UI plumbing — reactivity is handled by v-model
		 * @return {void}
		 */
		handleSelectionChange() {},

		/**
		 * Resolve the entity type used for a persistent trust rule.
		 *
		 * @spec exclude UI plumbing — reads already-available props/object fields
		 * @return {string}
		 */
		resolveEntityType() {
			return (
				this.entityType
				|| this.object?.entityType
				|| this.object?.['@self']?.schema
				|| ''
			)
		},

		/**
		 * Save every resolved conflict. A persistent outcome writes a
		 * `trustConfiguration` row for the winning `(entityType, attribute,
		 * sourceSystem)` tuple — no per-object override is set, so the
		 * golden record recomputes from tier resolution alone once the new
		 * trust row is honoured. A one-off outcome sets a per-object
		 * override, pinning just this object's attribute without touching
		 * any trust rule. Once every conflict is applied, the master object
		 * is touch-saved (only needed when at least one persistent outcome
		 * was chosen — an override save already recomputes on its own) so
		 * `SurvivorshipRecomputeListener` recomputes against the
		 * newly-persisted trust rows, then the golden record is refreshed
		 * and `saved` is emitted. On failure, shows an error and keeps the
		 * modal open.
		 *
		 * @spec openspec/specs/mdm-conflict-resolution-ui/spec.md#scenario-persistent-choice-writes-a-trust-configuration-row
		 * @spec openspec/specs/mdm-conflict-resolution-ui/spec.md#scenario-one-off-choice-sets-a-per-object-override
		 * @spec openspec/specs/mdm-conflict-resolution-ui/spec.md#scenario-save-failure-surfaces-an-error-and-keeps-the-modal-open
		 * @return {Promise<void>}
		 */
		async save() {
			if (!this.canSave) return
			this.saving = true
			this.error = ''
			try {
				await this.writeResolution()
				this.$emit('saved')
				this.$emit('close')
			} catch (e) {
				this.error = this.saveErrorMessage(e)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Write the chosen winners, then touch the object when a trust rule changed.
		 *
		 * @return {Promise<void>}
		 */
		async writeResolution() {
			if (await this.saveConflictChoices()) {
				await this.touchResolvedObject()
			}
		},

		/**
		 * The message shown when saving failed: the server's own error, else a generic one.
		 *
		 * @param {Error} e The failure
		 * @return {string} The message
		 */
		saveErrorMessage(e) {
			return (
				e.response?.data?.error
				|| t('openregister', 'The conflict resolution could not be saved.')
			)
		},

		/**
		 * Write every conflict's chosen winner, as a per-object override or a trust rule.
		 *
		 * @return {Promise<boolean>} True when at least one persistent trust rule was written.
		 */
		async saveConflictChoices() {
			let wrotePersistentRule = false
			for (const conflict of this.conflicts) {
				const outcome = this.outcomes[conflict.attribute] ?? 'persistent'
				await this.saveConflictChoice(conflict, outcome)
				wrotePersistentRule = wrotePersistentRule || outcome !== 'one-off'
			}
			return wrotePersistentRule
		},

		/**
		 * Write one conflict's chosen winner.
		 *
		 * @param {object} conflict The conflict being resolved.
		 * @param {string} outcome 'one-off' for a per-object override, otherwise a persistent trust rule.
		 * @return {Promise<void>}
		 */
		async saveConflictChoice(conflict, outcome) {
			const winner = this.selections[conflict.attribute]
			const rationale = this.rationale || undefined
			if (outcome === 'one-off') {
				await qualityStore.setAttributeOverride(this.object.id, {
					attribute: conflict.attribute,
					value: winner.value,
					rationale,
				})
				return
			}
			await qualityStore.persistTrustRule(this.trustRule(conflict, winner))
		},

		/**
		 * The persistent trust rule that makes the winner's source system gold for the attribute.
		 *
		 * @param {object} conflict The conflict being resolved.
		 * @param {object} winner The chosen source value.
		 * @return {object} The trust rule
		 */
		trustRule(conflict, winner) {
			return {
				entityType: this.resolveEntityType(),
				attribute: conflict.attribute,
				sourceSystem: winner.sourceSystem,
				trustTier: 'gold',
				rationale: this.rationale || undefined,
			}
		},

		/**
		 * Touch the object so its golden record is recomputed under the new trust rules.
		 *
		 * @return {Promise<void>}
		 */
		async touchResolvedObject() {
			const register = objectField(this.object, 'register')
			const schema =
				objectField(this.object, 'schema') ?? this.resolveEntityType()
			if (register && schema) {
				await qualityStore.touchObject({
					register,
					schema,
					id: this.object.id,
				})
			}
		},
	},
}
</script>

<style scoped>
.conflictResolution {
	min-height: 120px;
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.conflictRow {
	border-bottom: 1px solid var(--color-border);
	padding-bottom: 12px;
}

.conflictRow h4 {
	margin: 0 0 8px 0;
}

.conflictRow__outcome {
	display: flex;
	gap: 8px;
	margin-top: 8px;
}
</style>
