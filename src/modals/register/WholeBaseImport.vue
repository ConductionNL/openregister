<template>
	<div class="wholeBase">
		<p class="wholeBaseIntro">
			{{ t('openregister', 'Each table of a Baserow, Airtable or NocoDB base becomes a schema in a new register, and each link column becomes a relation.') }}
		</p>

		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<!-- Step 1: the export -->
		<div v-if="step === 'upload'" class="wholeBaseUpload">
			<label class="wholeBaseField">
				<span>{{ t('openregister', 'Source product') }}</span>
				<select v-model="format" data-test="base-format">
					<option v-for="option in formats" :key="option.id" :value="option.id">
						{{ option.label }}
					</option>
				</select>
			</label>
			<input
				type="file"
				accept=".json,.zip"
				data-test="base-file"
				@change="pickFile" />
			<NcButton
				variant="primary"
				:disabled="!file || busy"
				data-test="base-read"
				@click="readBase">
				{{ t('openregister', 'Read base') }}
			</NcButton>
		</div>

		<!-- Step 2: the proposal, to confirm or change -->
		<div v-else-if="step === 'confirm'" class="wholeBaseConfirm" data-test="base-proposal">
			<h3>{{ t('openregister', 'Register') }}</h3>
			<label class="wholeBaseField">
				<span>{{ t('openregister', 'Title') }}</span>
				<input v-model="names.register.title" type="text" data-test="base-register-title">
			</label>
			<label class="wholeBaseField">
				<span>{{ t('openregister', 'Slug') }}</span>
				<input v-model="names.register.slug" type="text">
			</label>

			<h3>{{ t('openregister', 'Tables') }}</h3>
			<table class="wholeBaseTable">
				<tbody>
					<tr v-for="table in plan.order" :key="table" :data-test="'base-table-' + table">
						<th>{{ table }}</th>
						<td><input v-model="names.schemas[table].title" type="text" :aria-label="t('openregister', 'Title')"></td>
						<td><input v-model="names.schemas[table].slug" type="text" :aria-label="t('openregister', 'Slug')"></td>
						<td>{{ plan.tables[table] || 0 }} {{ n('openregister', 'object', 'objects', plan.tables[table] || 0) }}</td>
					</tr>
				</tbody>
			</table>

			<template v-if="relations.length > 0">
				<h3>{{ t('openregister', 'Relations') }}</h3>
				<ul>
					<li v-for="line in relations" :key="line">
						{{ line }}
					</li>
				</ul>
			</template>

			<NcNoteCard v-if="danglingLinks.length > 0" type="warning">
				<p>{{ t('openregister', 'Links to rows that are not in the export') }}</p>
				<ul>
					<li v-for="link in danglingLinks" :key="link.table + link.row + link.missing">
						{{ link.message }}
					</li>
				</ul>
			</NcNoteCard>

			<label class="wholeBaseField">
				<span>{{ t('openregister', 'Conflict policy') }}</span>
				<select v-model="policy" data-test="base-policy">
					<option v-for="option in policies" :key="option" :value="option">
						{{ option }}
					</option>
				</select>
			</label>

			<div class="wholeBaseActions">
				<NcButton @click="reset">
					{{ t('openregister', 'Back') }}
				</NcButton>
				<NcButton
					variant="primary"
					:disabled="busy"
					data-test="base-confirm"
					@click="confirmBase">
					{{ t('openregister', 'Import base') }}
				</NcButton>
			</div>
		</div>

		<!-- Step 3: the outcome per table -->
		<div v-else class="wholeBaseOutcome" data-test="base-outcome">
			<NcNoteCard v-if="!finished" type="info">
				<p>{{ t('openregister', 'Importing the base') }}</p>
			</NcNoteCard>
			<NcNoteCard v-else-if="job.state === 'completed'" type="success">
				<p>{{ t('openregister', 'The base was imported.') }}</p>
			</NcNoteCard>
			<NcNoteCard v-else type="error">
				<p>{{ t('openregister', 'Import failed: {reason}', { reason: job.report && job.report.error ? job.report.error : job.state }) }}</p>
			</NcNoteCard>

			<ul v-if="outcomes.length > 0" class="wholeBaseOutcomes">
				<li v-for="row in outcomes" :key="row.table + row.pass" :data-test="'base-outcome-' + row.table">
					<strong>{{ row.table }}</strong>
					<small v-if="row.pass === 'links'">({{ t('openregister', 'Links') }})</small>:
					{{ t('openregister', 'Imported {imported}, skipped {skipped}, failed {failed}', { imported: row.created + row.updated, skipped: row.skipped, failed: row.refused + row.failed }) }}
				</li>
			</ul>

			<NcNoteCard v-if="finished && jobLinks.length > 0" type="warning">
				<p>{{ t('openregister', 'Links to rows that are not in the export') }}</p>
				<ul>
					<li v-for="link in jobLinks" :key="link.table + link.row + link.missing">
						{{ link.message }}
					</li>
				</ul>
			</NcNoteCard>

			<div class="wholeBaseActions">
				<NcButton :disabled="!finished" @click="$emit('close')">
					{{ t('openregister', 'Close') }}
				</NcButton>
			</div>
		</div>
	</div>
</template>

<script>
/**
 * The "Whole base" option of the import screen: upload a base export, confirm
 * or change the proposed register and schemas, then follow the import per table.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
import axios from '@nextcloud/axios'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcNoteCard } from '@nextcloud/vue'
import {
	BASE_FORMATS,
	BASE_POLICIES,
	editableNames,
	isFinished,
	proposalChanges,
	relationLines,
	tableOutcomes,
} from './wholeBase.js'

/**
 * How often the running import is asked for its progress, in ms.
 */
const POLL_EVERY = 2000

export default {
	name: 'WholeBaseImport',
	components: {
		NcButton,
		NcNoteCard,
	},

	emits: ['close'],

	/**
	 * Component data properties
	 *
	 * @return {object}
	 */
	data() {
		return {
			step: 'upload',
			format: BASE_FORMATS[0].id,
			policy: BASE_POLICIES[0],
			file: null,
			plan: null,
			names: { register: { title: '', slug: '' }, schemas: {} },
			job: null,
			busy: false,
			error: null,
			timer: null,
		}
	},

	computed: {
		/**
		 * The products a base can come from.
		 *
		 * @return {Array<object>} Id and label of each
		 */
		formats() {
			return BASE_FORMATS
		},

		/**
		 * The conflict policies.
		 *
		 * @return {Array<string>} The policy names
		 */
		policies() {
			return BASE_POLICIES
		},

		/**
		 * The proposed relations, one line each.
		 *
		 * @return {Array<string>} The lines
		 */
		relations() {
			return relationLines(this.plan)
		},

		/**
		 * The links the proposal found to rows outside the export.
		 *
		 * @return {Array<object>} The outcomes
		 */
		danglingLinks() {
			return this.plan?.proposal?.outcomes || []
		},

		/**
		 * The per-table outcome of the running or finished import.
		 *
		 * @return {Array<object>} The rows
		 */
		outcomes() {
			return tableOutcomes(this.job)
		},

		/**
		 * The links the finished import dropped.
		 *
		 * @return {Array<object>} The outcomes
		 */
		jobLinks() {
			return this.job?.report?.links || []
		},

		/**
		 * Whether the import has stopped.
		 *
		 * @return {boolean}
		 */
		finished() {
			return isFinished(this.job)
		},
	},

	beforeUnmount() {
		this.stopPolling()
	},

	methods: {
		t,
		n,

		/**
		 * Keep the export the administrator picked.
		 *
		 * @param {Event} event The change event of the file input
		 */
		pickFile(event) {
			this.file = event.target.files?.[0] || null
			this.error = null
		},

		/**
		 * The form data both calls send: the export and its product.
		 *
		 * @return {FormData}
		 */
		baseForm() {
			const form = new FormData()
			form.append('file', this.file)
			form.append('format', this.format)
			return form
		},

		/**
		 * Read the export and show the proposal; nothing is written.
		 */
		async readBase() {
			await this.call(async () => {
				const response = await axios.post(generateUrl('/apps/openregister/api/import-previews/base'), this.baseForm())
				this.plan = response.data
				this.names = editableNames(this.plan)
				this.step = 'confirm'
			})
		},

		/**
		 * Confirm the proposal with the changes made to it, and follow the import.
		 */
		async confirmBase() {
			await this.call(async () => {
				const form = this.baseForm()
				form.append('policy', this.policy)
				form.append('proposal', JSON.stringify(proposalChanges(this.plan, this.names)))
				const response = await axios.post(generateUrl('/apps/openregister/api/import-previews/base/confirm'), form)
				this.job = response.data
				this.step = 'outcome'
				this.startPolling()
			})
		},

		/**
		 * Ask the bulk job for its progress.
		 */
		async refreshJob() {
			const response = await axios.get(generateUrl('/apps/openregister/api/bulk-jobs/{id}', { id: this.job.id }))
			this.job = response.data
			if (isFinished(this.job)) {
				this.stopPolling()
			}
		},

		/**
		 * Poll the job until it finishes.
		 */
		startPolling() {
			this.stopPolling()
			this.timer = setInterval(() => {
				this.refreshJob().catch((error) => {
					this.error = this.messageOf(error)
					this.stopPolling()
				})
			}, POLL_EVERY)
		},

		/**
		 * Stop polling.
		 */
		stopPolling() {
			if (this.timer !== null) {
				clearInterval(this.timer)
				this.timer = null
			}
		},

		/**
		 * Back to the upload step.
		 */
		reset() {
			this.step = 'upload'
			this.plan = null
			this.error = null
		},

		/**
		 * Run a server call with the busy flag, showing the server's reason on failure.
		 *
		 * @param {() => Promise<void>} operation The call
		 */
		async call(operation) {
			this.busy = true
			this.error = null
			try {
				await operation()
			} catch (error) {
				this.error = this.messageOf(error)
			} finally {
				this.busy = false
			}
		},

		/**
		 * The reason a call failed, as the server gave it.
		 *
		 * @param {Error} error The failure
		 * @return {string} The reason
		 */
		messageOf(error) {
			return error?.response?.data?.error || error?.message || String(error)
		},
	},
}
</script>

<style scoped>
.wholeBase {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.wholeBaseField {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.wholeBaseTable {
	width: 100%;
	border-collapse: collapse;
}

.wholeBaseTable th,
.wholeBaseTable td {
	padding: 4px 8px;
	text-align: start;
	border-bottom: 1px solid var(--color-border);
}

.wholeBaseActions {
	display: flex;
	gap: 8px;
	justify-content: flex-end;
}
</style>
