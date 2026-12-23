<template>
	<CnDialog
		:name="t('openregister', 'Import flows')"
		size="large"
		@closing="close">
		<div class="importFlows">
			<p>
				{{
					t(
						'openregister',
						'Choose a flow export file. You see what the import does before anything is written.',
					)
				}}
			</p>

			<label class="importFlows__file">
				<span>{{ t('openregister', 'Select file') }}</span>
				<input
					type="file"
					accept=".json,application/json"
					data-test="file"
					:disabled="loading"
					@change="onFile" />
			</label>

			<NcLoadingIcon v-if="loading" :size="32" />

			<NcNoteCard v-if="error" type="error">
				<p>{{ error }}</p>
			</NcNoteCard>

			<NcNoteCard v-if="done" type="success">
				<p>{{ doneText }}</p>
			</NcNoteCard>

			<table
				v-if="report && report.flows.length > 0"
				class="importFlows__table"
				data-test="preview">
				<thead>
					<tr>
						<th scope="col">{{ t('openregister', 'Flow') }}</th>
						<th scope="col">{{ t('openregister', 'Status') }}</th>
						<th scope="col">{{ t('openregister', 'Version') }}</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="flow in report.flows"
						:key="flow.index"
						:class="'importFlows__row--' + flow.action">
						<td>
							<strong>{{ flow.name || flow.slug }}</strong>
							<div class="importFlows__muted">
								{{ flow.app }} / {{ flow.slug }}
							</div>
						</td>
						<td>
							{{ actionLabel(flow) }}
							<div
								v-if="flow.changes && flow.changes.length > 0"
								class="importFlows__muted">
								{{ flow.changes.join(', ') }}
							</div>
						</td>
						<td>{{ versionOutcome(flow) }}</td>
					</tr>
				</tbody>
			</table>
		</div>

		<template #actions>
			<CloseCancelButton
				:label="
					done ? t('openregister', 'Close') : t('openregister', 'Cancel')
				"
				@click="close" />
			<NcButton
				v-if="!done"
				variant="primary"
				data-test="import"
				:disabled="loading || !canImport"
				@click="runImport">
				<template #icon>
					<NcLoadingIcon v-if="loading" :size="20" />
					<Upload v-else :size="20" />
				</template>
				{{ t('openregister', 'Import') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import Upload from 'vue-material-design-icons/Upload.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'
import {
	actionLabel,
	hasWork,
	importFlows,
	previewFlowImport,
	versionOutcome,
} from '../../services/flowTransfer.js'
import { navigationStore } from '../../store/store.js'

/**
 * The text of a failed request: the server's own reason when it sent one.
 *
 * @param {Error} error The failure.
 * @param {string} fallback The text when the server sent none.
 * @return {string} The text.
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
 */
function failureText(error, fallback) {
	return error?.response?.data?.error || fallback
}

/**
 * Import flows from an export file, after a preview of what the import does.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
 */
export default {
	name: 'ImportFlows',
	components: {
		CnDialog,
		CloseCancelButton,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		Upload,
	},

	data() {
		return {
			document: null,
			report: null,
			loading: false,
			error: null,
			done: false,
		}
	},

	computed: {
		/**
		 * @return {boolean} Whether the previewed import would write anything.
		 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
		 */
		canImport() {
			return this.document !== null && hasWork(this.report)
		},

		/**
		 * @return {string} What the import did, in words.
		 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
		 */
		doneText() {
			return t(
				'openregister',
				'Imported. Publish the new draft versions to put them to use.',
			)
		},
	},

	methods: {
		t,
		actionLabel,
		versionOutcome,

		/**
		 * Read the chosen file and preview its import.
		 *
		 * @param {Event} event The change event of the file input.
		 * @return {Promise<void>}
		 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
		 */
		async onFile(event) {
			const file = event?.target?.files?.[0]
			this.reset()
			if (!file) {
				return
			}

			try {
				this.document = JSON.parse(await file.text())
			} catch {
				this.error = t('openregister', 'This file is not valid JSON.')
				return
			}

			await this.runPreview()
		},

		/**
		 * Ask the server what the import would do.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
		 */
		async runPreview() {
			this.loading = true
			try {
				this.report = await previewFlowImport(this.document)
			} catch (error) {
				this.document = null
				this.error = failureText(
					error,
					t('openregister', 'The flows could not be imported.'),
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Import the previewed document.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
		 */
		async runImport() {
			this.loading = true
			this.error = null
			try {
				this.report = await importFlows(this.document)
				this.done = true
			} catch (error) {
				this.error = failureText(
					error,
					t('openregister', 'The flows could not be imported.'),
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Forget the previous file and its report.
		 *
		 * @return {void}
		 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
		 */
		reset() {
			this.document = null
			this.report = null
			this.error = null
			this.done = false
		},

		/**
		 * Close the dialog.
		 *
		 * @return {void}
		 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
		 */
		close() {
			navigationStore.setModal(false)
		},
	},
}
</script>

<style scoped>
.importFlows {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.importFlows__file {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.importFlows__table {
	width: 100%;
	border-collapse: collapse;
}

.importFlows__table th,
.importFlows__table td {
	text-align: start;
	vertical-align: top;
	padding: 6px 8px;
	border-bottom: 1px solid var(--color-border);
}

.importFlows__muted {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.importFlows__row--failed td {
	color: var(--color-error-text);
}
</style>
