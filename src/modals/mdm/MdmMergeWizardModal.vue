<!--
  - SPDX-License-Identifier: EUPL-1.2
  - SPDX-FileCopyrightText: 2026 Conduction B.V.
  -->
<template>
	<CnDialog
		:name="t('openregister', 'Merge objects')"
		size="large"
		:noClose="executing"
		@closing="$emit('close')">
		<div class="mergeWizard">
			<template v-if="loading">
				<NcLoadingIcon :size="32" />
			</template>

			<template v-else-if="error && !preview">
				<NcNoteCard type="error">
					{{ error }}
				</NcNoteCard>
			</template>

			<template v-else-if="preview">
				<NcNoteCard type="info">
					{{
						t(
							'openregister',
							'This is a preview only. No object or merge operation is written until you confirm.',
						)
					}}
				</NcNoteCard>

				<h3>{{ t('openregister', 'Post-merge golden record') }}</h3>
				<table class="mergeWizard__table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('openregister', 'Attribute') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Winning value') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Source') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="(value, key) in preview.postMergeGoldenRecord"
							:key="key"
							data-testid="mdm-merge-preview-row">
							<td>{{ key }}</td>
							<td>{{ displayValue(value) }}</td>
							<td>{{ provenanceFor(key) }}</td>
						</tr>
					</tbody>
				</table>

				<template v-if="previewReferences.length">
					<h3>{{ t('openregister', 'Referenced by') }}</h3>
					<table
						class="mergeWizard__table"
						data-testid="mdm-merge-references">
						<thead>
							<tr>
								<th scope="col">
									{{ t('openregister', 'Schema') }}
								</th>
								<th scope="col">
									{{ t('openregister', 'Count') }}
								</th>
							</tr>
						</thead>
						<tbody>
							<tr
								v-for="reference in previewReferences"
								:key="reference.schema"
								data-testid="mdm-merge-reference-row">
								<td>{{ reference.label }}</td>
								<td>{{ reference.count }}</td>
							</tr>
						</tbody>
					</table>
				</template>

				<NcNoteCard v-if="preview.reversalDeadline" type="info">
					{{
						t(
							'openregister',
							'This merge can be reversed until {date}.',
							{ date: preview.reversalDeadline },
						)
					}}
				</NcNoteCard>

				<div class="mergeWizard__reason">
					<NcSelect
						v-model="reasonModel"
						data-testid="mdm-merge-reason"
						:options="reasonOptions"
						:inputLabel="t('openregister', 'Merge reason')"
						:placeholder="t('openregister', 'Select a reason')"
						:clearable="false"
						label="label" />
				</div>

				<NcNoteCard v-if="error" type="error">
					{{ error }}
				</NcNoteCard>
			</template>
		</div>

		<template #actions>
			<NcButton :disabled="executing" @click="$emit('close')">
				{{ t('openregister', 'Cancel') }}
			</NcButton>
			<BusyButton
				:busy="executing"
				variant="primary"
				data-testid="mdm-merge-confirm"
				:disabled="!canConfirm"
				@click="confirm">
				{{ t('openregister', 'Confirm merge') }}
			</BusyButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon, NcNoteCard, NcSelect } from '@nextcloud/vue'
import BusyButton from '../../components/shared/BusyButton.vue'
import { qualityStore } from '../../store/store.js'

/**
 * The reasons a steward can give for a merge: a review, then a cleanup.
 *
 * @return {Array<{id: string, label: string}>} The reasons
 */
function mergeReasons() {
	return [...reviewReasons(), ...cleanupReasons()]
}

/**
 * The merge reasons that come out of a review.
 *
 * @return {Array<{id: string, label: string}>} The reasons
 */
function reviewReasons() {
	return [
		{
			id: 'duplicate-confirmed',
			label: t('openregister', 'Confirmed duplicate'),
		},
		{
			id: 'data-stewardship-review',
			label: t('openregister', 'Data stewardship review'),
		},
	]
}

/**
 * The merge reasons that come out of a cleanup.
 *
 * @return {Array<{id: string, label: string}>} The reasons
 */
function cleanupReasons() {
	return [
		{
			id: 'manual-bulk',
			label: t('openregister', 'Manual bulk cleanup'),
		},
		{ id: 'migration', label: t('openregister', 'Migration cleanup') },
	]
}

/**
 * A schema's title for the reference list, from the schemas the quality store
 * holds (the selected register's, and those each loaded register extends
 * with); the value itself when none matches.
 *
 * @param {string|number|null} schema The schema id the preview names
 * @return {string} The label
 */
function schemaLabel(schema) {
	const wanted = String(schema ?? '')
	const match = knownSchemas().find((item) => isSchema(item, wanted))
	return match?.title || match?.name || wanted
}

/**
 * The schemas the quality store holds: the selected register's, and those each
 * loaded register extends with.
 *
 * @return {Array<object>} The schemas
 */
function knownSchemas() {
	return [
		...(qualityStore.schemas || []),
		...(qualityStore.registers || []).flatMap(
			(register) => register?.schemas || [],
		),
	]
}

/**
 * Whether a store entry is the schema with this id, uuid or slug.
 *
 * @param {object} item A store entry
 * @param {string} wanted The id, uuid or slug
 * @return {boolean} True when it matches
 */
function isSchema(item, wanted) {
	if (!item || typeof item !== 'object') return false
	return String(item.id) === wanted || item.uuid === wanted || item.slug === wanted
}

/**
 * Why a merge failed: the server's error, else a general message.
 *
 * @param {Error} e What went wrong
 * @return {string} The message
 */
function mergeFailedText(e) {
	return (
		e.response?.data?.error
		|| t('openregister', 'The merge could not be completed.')
	)
}

/**
 * Pair-agnostic merge wizard: preview the projected post-merge golden
 * record + per-attribute provenance + the references that move onto the
 * survivor (by schema and count) + reversal deadline, capture a reason,
 * then execute. Launched from the duplicates index (a row action) with a candidate
 * pair (`object`) or two object ids (`{ from, into }`), so a
 * later manual-merge launch (e.g. from `MasterEntitiesIndex`) can reuse it
 * unchanged (design.md D3).
 *
 * All merge computation is server-authoritative (OpenRegister's
 * `MergeService`) — this modal renders the endpoint response and performs
 * no survivorship or conflict-resolution logic itself.
 */
export default {
	name: 'MdmMergeWizardModal',

	components: {
		BusyButton,
		NcButton,
		CnDialog,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
	},

	props: {
		/**
		 * Id of the merged-away object (loses on merge).
		 */
		from: {
			type: [String, Number],
			default: null,
		},

		/**
		 * Id of the surviving object (the merge target).
		 */
		into: {
			type: [String, Number],
			default: null,
		},

		/**
		 * A candidate pair (`{ objectA, objectB }`), as a row action of the
		 * duplicates index hands it: `objectA` survives (`into`) and
		 * `objectB` is merged away (`from`). `from` and `into` win.
		 */
		object: {
			type: Object,
			default: null,
		},
	},

	emits: ['close', 'merged'],

	data() {
		return {
			loading: true,
			executing: false,
			error: '',
			preview: null,
			reasonModel: null,
			reasonOptions: mergeReasons(),
		}
	},

	computed: {
		/**
		 * The merged-away object: `from`, else the pair's `objectB`.
		 *
		 * @return {string|number|null}
		 * @spec openspec/specs/mdm-merge-ui/spec.md#scenario-merge-action-is-offered-per-candidate-pair
		 */
		fromId() {
			return this.from ?? this.object?.objectB ?? null
		},

		/**
		 * The surviving object: `into`, else the pair's `objectA`.
		 *
		 * @return {string|number|null}
		 * @spec openspec/specs/mdm-merge-ui/spec.md#scenario-merge-action-is-offered-per-candidate-pair
		 */
		intoId() {
			return this.into ?? this.object?.objectA ?? null
		},

		/**
		 * Confirm is disabled until the preview has loaded successfully and
		 * a reason has been chosen.
		 *
		 * @spec openspec/specs/mdm-merge-ui/spec.md#scenario-reason-is-mandatory
		 * @return {boolean}
		 */
		canConfirm() {
			return (
				Boolean(this.preview) && Boolean(this.reasonModel) && !this.executing
			)
		},

		/**
		 * The references the merge will move onto the survivor, by schema and
		 * count, from the preview's `references`. Each schema is shown by its
		 * title when the quality store has it loaded, else as the server sent it.
		 *
		 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
		 * @return {Array<{schema: string, label: string, count: number}>}
		 */
		previewReferences() {
			const references = this.preview?.references
			if (!Array.isArray(references)) return []
			return references
				.filter((reference) => reference && Number(reference.count) > 0)
				.map((reference) => ({
					schema: String(reference.schema ?? ''),
					label: schemaLabel(reference.schema),
					count: Number(reference.count),
				}))
		},
	},

	/**
	 * @spec openspec/specs/mdm-merge-ui/spec.md#requirement-merge-wizard-previews-the-post-merge-golden-record-before-executing
	 */
	mounted() {
		this.fetchPreview()
	},

	methods: {
		/**
		 * Request a side-effect-free merge preview for the configured pair.
		 * On a 403/404 the confirm control stays disabled and the returned
		 * error message is shown.
		 *
		 * @spec openspec/specs/mdm-merge-ui/spec.md#scenario-preview-failure-surfaces-an-error-and-blocks-confirmation
		 */
		async fetchPreview() {
			this.loading = true
			this.error = ''
			this.preview = null
			try {
				this.preview = await qualityStore.previewMerge(this.fromId, this.intoId)
			} catch (e) {
				this.error =
					e.response?.data?.error
					|| t('openregister', 'The merge preview could not be generated.')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Resolve the winning source label for an attribute from the
		 * preview's `attributeProvenance` map.
		 *
		 * @param {string} key Attribute name.
		 * @spec exclude UI presentation helper — reads the already-fetched preview payload
		 * @return {string}
		 */
		provenanceFor(key) {
			const meta = this.preview?.attributeProvenance?.[key]
			if (!meta) return ''
			return meta.sourceSystem || meta.source || meta.winner || ''
		},

		/**
		 * Stringify a golden-record value for display.
		 *
		 * @param {*} value Raw attribute value.
		 * @spec exclude UI presentation helper
		 * @return {string}
		 */
		displayValue(value) {
			if (value === null || value === undefined)
				return t('openregister', 'N/A')
			if (typeof value === 'object') return JSON.stringify(value)
			return String(value)
		},

		/**
		 * Execute the merge with the chosen reason. On success emits
		 * `merged` (so the caller refreshes its list) then `close`. Any
		 * 403/404 error from the endpoint is surfaced inline and the
		 * modal stays open.
		 *
		 * @spec openspec/specs/mdm-merge-ui/spec.md#scenario-confirming-a-merge-executes-it-and-refreshes-candidates
		 */
		async confirm() {
			if (!this.canConfirm) return
			this.executing = true
			this.error = ''
			try {
				await this.executeMerge()
			} catch (e) {
				this.error = mergeFailedText(e)
			} finally {
				this.executing = false
			}
		},

		/**
		 * Merge the two objects for the chosen reason, then say so and close.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/mdm-merge-ui/spec.md#scenario-confirming-a-merge-executes-it-and-refreshes-candidates
		 */
		async executeMerge() {
			const result = await qualityStore.executeMerge({
				from: this.fromId,
				into: this.intoId,
				reason: this.reasonModel?.id,
			})
			this.$emit('merged', result)
			// The duplicates index reads its pairs again, so the merged pair leaves the list.
			emit('cn:page:refresh', {})
			this.$emit('close')
		},
	},
}
</script>

<style scoped>
.mergeWizard {
	min-height: 160px;
}

.mergeWizard__table {
	width: 100%;
	border-collapse: collapse;
	margin: 16px 0;
}

.mergeWizard__table th,
.mergeWizard__table td {
	text-align: left;
	padding: 6px 10px;
	border-bottom: 1px solid var(--color-border);
}

.mergeWizard__reason {
	margin-top: 16px;
	max-width: 360px;
}
</style>
