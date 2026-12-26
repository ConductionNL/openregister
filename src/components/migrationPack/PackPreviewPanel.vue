<!--
  Test the pack as it stands in the editor, saved or not, against one sample
  row: type a value per source column and see the fields the import would
  write, or the row's errors.

  Runs on the server's own mapping engine (POST /api/migration-packs/preview),
  so what it shows is what an import does. Runs 400 ms after the last change;
  an answer to an older request is dropped when a newer one is on its way.

  @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
  SPDX-License-Identifier: EUPL-1.2
  SPDX-FileCopyrightText: 2026 Conduction B.V.
-->
<template>
	<section class="pack-preview" :aria-labelledby="headingId">
		<h3 :id="headingId">
			{{ t('openregister', 'Test with a sample row') }}
		</h3>
		<p class="pack-preview__intro">
			{{
				t(
					'openregister',
					'Type values as they appear in the source. The result uses the mapping above, including changes you have not saved.',
				)
			}}
		</p>

		<p v-if="columns.length === 0" class="pack-preview__empty">
			{{
				t(
					'openregister',
					'Add a field mapping with a source column to test it.',
				)
			}}
		</p>
		<CnDataTable
			v-else
			class="pack-preview__table"
			:columns="sampleColumns"
			:rows="sampleRows">
			<template #column-value="{ row }">
				<input
					:value="sample[row.id] || ''"
					type="text"
					:aria-label="
						t('openregister', 'Sample value for {column}', {
							column: row.id,
						})
					"
					@input="setValue(row.id, $event.target.value)" />
			</template>
		</CnDataTable>

		<div class="pack-preview__actions">
			<NcButton :disabled="!definition || columns.length === 0" @click="run">
				{{ t('openregister', 'Test') }}
			</NcButton>
			<NcLoadingIcon v-if="running" :size="20" />
		</div>

		<NcNoteCard v-if="!definition" type="warning">
			{{
				blockedText
				|| t(
					'openregister',
					'Fix the problems in the pack first; then it can be tested.',
				)
			}}
		</NcNoteCard>

		<div aria-live="polite">
			<NcNoteCard v-if="runError" type="error">
				<p>{{ runError.message }}</p>
				<ul v-if="runError.details.length > 0">
					<li v-for="detail in runError.details" :key="detail">
						{{ detail }}
					</li>
				</ul>
			</NcNoteCard>

			<template v-if="result">
				<h4>{{ t('openregister', 'Fields the import would write') }}</h4>
				<CnDataTable
					v-if="resultFields.length > 0"
					class="pack-preview__table"
					:columns="fieldColumns"
					:rows="resultFields"
					rowKey="name">
					<template #column-value="{ value }">
						<code>{{ value }}</code>
					</template>
				</CnDataTable>
				<p v-else class="pack-preview__empty">
					{{
						t(
							'openregister',
							'No fields: every mapping was empty or failed.',
						)
					}}
				</p>

				<template v-if="result.errors.length > 0">
					<h4>{{ t('openregister', 'Problems in this row') }}</h4>
					<CnDataTable
						class="pack-preview__table"
						:columns="problemColumns"
						:rows="problemRows">
						<template #column-source="{ value }">
							{{ value || '-' }}
						</template>
						<template #column-target="{ value }">
							{{ value || '-' }}
						</template>
						<template #column-message="{ value }">
							{{ value }}
						</template>
					</CnDataTable>
				</template>
			</template>
		</div>
	</section>
</template>

<script>
import { CnDataTable } from '@conduction/nextcloud-vue'
import { NcButton, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import { explainError, previewPack } from '../../services/migrationPacks.js'
import { t } from '../../views/migrationPack/l10n.js'
import { sampleRowFrom } from '../../views/migrationPack/packDraft.js'

/** Milliseconds between the last change and the automatic test run. */
export const PREVIEW_DEBOUNCE_MS = 400

let panelCounter = 0

export default {
	name: 'PackPreviewPanel',
	components: { CnDataTable, NcButton, NcLoadingIcon, NcNoteCard },
	props: {
		/** The definition to test, or null while the editor holds problems. */
		definition: { type: Object, default: null },
		/** The source columns to ask a value for. */
		columns: { type: Array, default: () => [] },
		/** Why there is no definition to test, when it is not a problem in the pack. */
		blockedText: { type: String, default: '' },
	},

	data() {
		panelCounter += 1
		return {
			sample: {},
			result: null,
			runError: null,
			running: false,
			runSequence: 0,
			timer: null,
			headingId: `migration-pack-preview-${panelCounter}`,
		}
	},

	computed: {
		/**
		 * The sample table's columns: the source column and its value.
		 *
		 * @return {Array<object>} The CnDataTable columns.
		 */
		sampleColumns() {
			return [
				{
					key: 'id',
					label: t('openregister', 'Source column'),
					cellClass: 'cn-cell--wrap',
				},
				{ key: 'value', label: t('openregister', 'Sample value') },
			]
		},

		/**
		 * One sample row per source column, keyed by the column.
		 *
		 * @return {Array<{id: string}>} The rows.
		 */
		sampleRows() {
			return this.columns.map((column) => ({ id: column }))
		},

		/**
		 * The written fields table's columns.
		 *
		 * @return {Array<object>} The CnDataTable columns.
		 */
		fieldColumns() {
			return [
				{
					key: 'name',
					label: t('openregister', 'Field'),
					cellClass: 'cn-cell--wrap',
				},
				{
					key: 'value',
					label: t('openregister', 'Value'),
					cellClass: 'cn-cell--wrap',
				},
			]
		},

		/**
		 * The row problems table's columns.
		 *
		 * @return {Array<object>} The CnDataTable columns.
		 */
		problemColumns() {
			return [
				['source', t('openregister', 'Source column')],
				['target', t('openregister', 'Target field')],
				['message', t('openregister', 'Problem')],
			].map(([key, label]) => ({ key, label, cellClass: 'cn-cell--wrap' }))
		},

		/**
		 * The row problems, keyed by their position.
		 *
		 * @return {Array<object>} The rows.
		 */
		problemRows() {
			return (this.result?.errors || []).map((problem, id) => ({
				...problem,
				id,
			}))
		},

		/**
		 * The mapped fields of the result, values shown as JSON.
		 *
		 * @return {Array<{name: string, value: string}>} The fields.
		 *
		 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
		 */
		resultFields() {
			return Object.entries(this.result?.data || {}).map(([name, value]) => ({
				name,
				value: JSON.stringify(value),
			}))
		},
	},

	watch: {
		/**
		 * Test again shortly after the pack changes in the editor.
		 *
		 * Without a definition, the last result belonged to an older pack: it
		 * is cleared, and an answer still on its way is dropped.
		 *
		 * @param {object|null} definition The new definition.
		 *
		 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
		 */
		definition(definition) {
			if (definition === null) {
				this.clear()
				return
			}
			this.schedule()
		},
	},

	beforeUnmount() {
		clearTimeout(this.timer)
	},

	methods: {
		t,
		/**
		 * Forget the last result and drop any request still on its way.
		 *
		 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
		 */
		clear() {
			clearTimeout(this.timer)
			this.runSequence += 1
			this.result = null
			this.runError = null
			this.running = false
		},

		/**
		 * Set one sample value and test again shortly.
		 *
		 * @param {string} column The source column.
		 * @param {string} value The value.
		 *
		 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
		 */
		setValue(column, value) {
			this.sample = { ...this.sample, [column]: value }
			this.schedule()
		},

		/**
		 * Test once the user stops typing, if there is anything to test.
		 *
		 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
		 */
		schedule() {
			clearTimeout(this.timer)
			if (
				!this.definition
				|| Object.values(this.sample).every((v) => v === '')
			) {
				return
			}
			this.timer = setTimeout(() => this.run(), PREVIEW_DEBOUNCE_MS)
		},

		/**
		 * Map the sample row with the current definition.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
		 */
		async run() {
			clearTimeout(this.timer)
			if (!this.definition) {
				return
			}
			const sequence = this.startRun()
			try {
				const rows = await previewPack(this.definition, [sampleRowFrom(this.columns, this.sample)])
				this.showResult(sequence, rows)
			} catch (error) {
				this.showRunError(sequence, error)
			} finally {
				this.endRun(sequence)
			}
		},

		/**
		 * Number a new test and mark the panel busy.
		 *
		 * @return {number} The new test's sequence number.
		 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
		 */
		startRun() {
			this.runSequence += 1
			this.running = true
			return this.runSequence
		},

		/**
		 * Clear the busy mark, unless a newer test has started since.
		 *
		 * @param {number} sequence The test that finished.
		 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
		 */
		endRun(sequence) {
			if (sequence === this.runSequence) {
				this.running = false
			}
		},

		/**
		 * Show the mapped first row, unless a newer test has started since.
		 *
		 * @param {number} sequence The test this result belongs to.
		 * @param {Array<object>} rows The mapped rows.
		 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
		 */
		showResult(sequence, rows) {
			if (sequence !== this.runSequence) {
				return
			}
			const first = rows[0] || {}
			this.result = {
				data: first.data || {},
				errors: Array.isArray(first.errors) ? first.errors : [],
			}
			this.runError = null
		},

		/**
		 * Show why the test failed, unless a newer test has started since.
		 *
		 * @param {number} sequence The test this failure belongs to.
		 * @param {Error} error The failure.
		 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
		 */
		showRunError(sequence, error) {
			if (sequence !== this.runSequence) {
				return
			}
			this.result = null
			this.runError = explainError(error, {
				fallback: t('openregister', 'The test could not run.'),
			})
		},
	},
}
</script>

<style scoped>
.pack-preview__intro,
.pack-preview__empty {
	color: var(--color-text-maxcontrast);
}

.pack-preview__table {
	margin-block: 8px;
}

.pack-preview__table input {
	width: 100%;
	margin: 0;
}

.pack-preview__actions {
	display: flex;
	align-items: center;
	gap: 8px;
}
</style>
