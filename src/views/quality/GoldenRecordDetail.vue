<template>
	<div class="goldenRecordPanel">
		<div class="goldenRecordHeader">
			<h2>{{ t('openregister', 'Golden record') }}</h2>
			<div class="goldenRecordHeader__actions">
				<NcButton
					v-if="object"
					variant="secondary"
					data-testid="mdm-resolve-conflicts"
					@click="openConflicts">
					{{ t('openregister', 'Resolve conflicts') }}
				</NcButton>
				<NcButton variant="tertiary" @click="$emit('close')">
					{{ t('openregister', 'Close') }}
				</NcButton>
			</div>
		</div>

		<template v-if="!object">
			<NcEmptyContent :name="t('openregister', 'No master entity selected')">
				<template #icon>
					<AccountBoxOutline :size="48" />
				</template>
			</NcEmptyContent>
		</template>

		<template v-else>
			<div class="goldenRecordMeta">
				<span
					><strong>{{ t('openregister', 'Id') }}:</strong>
					{{ object.id }}</span
				>
				<span
					><strong>{{ t('openregister', 'Quality score') }}:</strong>
					{{ object.qualityScore ?? '—' }}</span
				>
				<span
					><strong>{{ t('openregister', 'Quality status') }}:</strong>
					{{ object.qualityStatus ?? '—' }}</span
				>
			</div>

			<template v-if="provenanceEntries.length === 0">
				<NcEmptyContent
					:name="t('openregister', 'No golden-record provenance')"
					:description="
						t(
							'openregister',
							'This object has no materialised attribute-provenance map.',
						)
					">
					<template #icon>
						<AccountBoxOutline :size="48" />
					</template>
				</NcEmptyContent>
			</template>

			<CnDataTable
				v-else
				class="provenanceTable"
				data-testid="provenance-table"
				:columns="provenanceColumns"
				:rows="provenanceEntries"
				rowKey="attribute">
				<template #column-source="{ value }">
					{{ value }}
				</template>
				<template #column-confidence="{ value }">
					{{ value ?? '—' }}
				</template>
			</CnDataTable>
		</template>

		<MdmConflictResolutionModal
			v-if="showConflictResolution && object"
			:object="objectForModal"
			@close="showConflictResolution = false"
			@saved="handleConflictsResolved" />
	</div>
</template>

<script>
import { CnDataTable } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcEmptyContent } from '@nextcloud/vue'
import AccountBoxOutline from 'vue-material-design-icons/AccountBoxOutline.vue'
import MdmConflictResolutionModal from '../../modals/mdm/MdmConflictResolutionModal.vue'
import { qualityStore } from '../../store/store.js'

/**
 * Golden-record detail panel — NOT a modal/dialog (hydra-gate-modal-isolation).
 * Renders the object's materialised `attributeProvenance` map defensively:
 * whatever provenance keys the merged survivorship engine produced are
 * rendered, and a missing map degrades to an explicit empty state rather
 * than erroring.
 */
/**
 * The provenance row of one attribute: a manual override names its actor, a
 * recorded source names its source, and a plain value is the source itself.
 *
 * @param {Array} entry The attribute and its provenance value
 * @param {*} entry."0" Element of the destructured array.
 * @param {*} entry."1" Element of the destructured array.
 * @return {object} The row
 */
function provenanceEntry([attribute, value]) {
	if (value && typeof value === 'object') {
		return value.override === true
			? overrideEntry(attribute, value)
			: recordedEntry(attribute, value)
	}
	return {
		attribute,
		source: value,
		confidence: undefined,
		timestamp: undefined,
	}
}

/**
 * The row of an attribute a steward overrode by hand, with its rationale.
 *
 * @param {string} attribute The attribute
 * @param {object} value Its override record
 * @return {object} The row
 */
function overrideEntry(attribute, value) {
	return {
		attribute,
		source: t('openregister', 'Manual override ({actor})', {
			actor: value.overriddenBy || t('openregister', 'unknown'),
		}),
		confidence: value.rationale,
		timestamp: undefined,
	}
}

/**
 * The row of an attribute a source supplied: the first source name the
 * record carries, its confidence and when.
 *
 * @param {string} attribute The attribute
 * @param {object} value Its provenance record
 * @return {object} The row
 */
function recordedEntry(attribute, value) {
	return {
		attribute,
		source: value.source ?? value.winningSource ?? value.sourceSystem ?? '—',
		confidence: value.confidence,
		timestamp: value.timestamp ?? value.at,
	}
}

/**
 * The register or schema an object belongs to: its `@self` metadata first,
 * then the plain property; undefined when it names neither.
 *
 * @param {object|null} object The golden record
 * @param {string} key 'register' or 'schema'
 * @return {string|number|undefined} The register or schema
 */
function scopeOf(object, key) {
	return object?.['@self']?.[key] ?? object?.[key]
}

/**
 * The register, schema and id to re-read a golden record by: the record's own
 * scope first, then the quality store's selection; null when one is missing.
 *
 * @param {object|null} object The golden record
 * @return {{register: string|number, schema: string|number, id: string|number}|null} The reference
 */
function goldenRecordRef(object) {
	const ref = {
		register: scopeOf(object, 'register') ?? qualityStore.selectedRegister,
		schema: scopeOf(object, 'schema') ?? qualityStore.selectedSchema,
		id: object?.id,
	}
	return Object.values(ref).every(Boolean) ? ref : null
}

/**
 * A provenance table column whose cells wrap.
 *
 * @spec exclude UI plumbing — column definition for the provenance table
 * @param {string} key The row field
 * @param {string} label The header text
 * @return {object} The CnDataTable column
 */
function wrappedColumn(key, label) {
	return { key, label, cellClass: 'cn-cell--wrap' }
}

export default {
	name: 'GoldenRecordDetail',

	components: {
		CnDataTable,
		NcButton,
		NcEmptyContent,
		AccountBoxOutline,
		MdmConflictResolutionModal,
	},

	props: {
		object: {
			type: Object,
			default: null,
		},
	},

	emits: ['close'],

	data() {
		return {
			showConflictResolution: false,
			resolvedSources: [],
		}
	},

	computed: {
		/**
		 * The object handed to the conflict-resolution modal, augmented with the
		 * server-resolved `sources` (embedded or reverse-FK). The modal computes
		 * per-attribute conflicts from `object.sources`; a reverse-FK master has
		 * no embedded source array, so we attach the fetched sources here.
		 *
		 * @return {object|null}
		 */
		objectForModal() {
			if (!this.object) return null
			return { ...this.object, sources: this.resolvedSources }
		},

		/**
		 * @spec exclude UI plumbing — static column definitions for the provenance table
		 * @return {Array<object>}
		 */
		provenanceColumns() {
			return [
				wrappedColumn('attribute', t('openregister', 'Attribute')),
				wrappedColumn('source', t('openregister', 'Winning source')),
				wrappedColumn('confidence', t('openregister', 'Confidence')),
				{ key: 'timestamp', label: t('openregister', 'Timestamp') },
			]
		},

		/**
		 * Defensive read of `attributeProvenance` — tolerates absence,
		 * non-object shapes, and per-attribute entries that are either a
		 * plain source string or a `{source, confidence, timestamp}` object.
		 * An overridden attribute (`override: true`) is labelled with its
		 * `overriddenBy` actor rather than a trust-tier source, so a steward
		 * reading the golden record sees WHY an attribute took a manual value
		 * (design.md D3).
		 *
		 * @spec openspec/specs/mdm-frontend/spec.md#requirement-master-entity-list-with-golden-record-detail
		 * @spec openspec/specs/mdm-survivorship/spec.md#requirement-per-object-attribute-overrides-are-materialised-and-preserved
		 * @return {Array<object>}
		 */
		provenanceEntries() {
			const provenance = this.object?.attributeProvenance
			if (!provenance || typeof provenance !== 'object') return []
			return Object.entries(provenance).map(provenanceEntry)
		},
	},

	methods: {
		/**
		 * Fetch the master's resolved source records, then open the
		 * conflict-resolution modal. The modal derives per-attribute conflicts
		 * from `object.sources`; a reverse-FK master carries none inline, so we
		 * resolve them server-side first (embedded masters resolve to their own
		 * inline sources, so this is correct for both modes).
		 *
		 * @return {Promise<void>}
		 */
		async openConflicts() {
			const id = this.object?.id
			this.resolvedSources = id
				? await qualityStore.fetchMasterSources(id)
				: []
			this.showConflictResolution = true
		},

		/**
		 * Refresh the golden record after the conflict-resolution modal saves.
		 *
		 * @spec openspec/specs/mdm-conflict-resolution-ui/spec.md#requirement-steward-chooses-persistent-rule-or-one-off-outcome
		 * @return {Promise<void>}
		 */
		async handleConflictsResolved() {
			this.showConflictResolution = false
			const ref = goldenRecordRef(this.object)
			if (ref) {
				await qualityStore.fetchGoldenRecord(ref)
			}
		},
	},
}
</script>

<style scoped>
.goldenRecordPanel {
	border-left: 1px solid var(--color-border);
	padding: 16px;
	flex: 0 1 480px;
	min-width: 320px;
}

.goldenRecordHeader {
	display: flex;
	justify-content: space-between;
	align-items: center;
}

.goldenRecordHeader__actions {
	display: flex;
	gap: 8px;
}

.goldenRecordMeta {
	display: flex;
	flex-direction: column;
	gap: 4px;
	margin: 12px 0;
}

.provenanceTable {
	margin-top: 12px;
}
</style>
