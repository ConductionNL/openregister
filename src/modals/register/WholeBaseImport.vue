<template>
	<div class="wholeBase">
		<p class="wholeBaseIntro">
			{{
				t(
					'openregister',
					'Choose the product, read the base, see what it becomes and import everything as one task.',
				)
			}}
		</p>

		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<div
			class="wholeBaseTiles"
			role="group"
			:aria-label="t('openregister', 'Source product')">
			<button
				v-for="option in products"
				:key="option.id"
				type="button"
				class="wholeBaseTile"
				:class="{ 'wholeBaseTile--active': option.id === product }"
				:aria-pressed="option.id === product ? 'true' : 'false'"
				:disabled="job !== null"
				:data-test="'base-product-' + option.id"
				@click="pickProduct(option.id)">
				{{ option.label }}
			</button>
			<button
				type="button"
				class="wholeBaseTile"
				:disabled="job !== null"
				data-test="base-product-file"
				@click="$emit('chooseFile')">
				{{ t('openregister', 'File (CSV, Excel, JSON)') }}
			</button>
		</div>

		<!-- Step 1: read the base -->
		<section
			v-if="job === null"
			class="wholeBaseStep"
			data-test="base-step-read">
			<h3>{{ t('openregister', 'Step 1: connect') }}</h3>
			<NcNoteCard v-if="!productReads" type="info">
				<p>
					{{
						t(
							'openregister',
							'A base from {product} cannot be read yet. Export its tables as CSV or Excel and choose the file tile.',
							{ product: productLabel },
						)
					}}
				</p>
			</NcNoteCard>
			<template v-else>
				<template v-if="connects">
					<label class="wholeBaseField">
						<span>{{ t('openregister', 'URL') }}</span>
						<input
							v-model="address"
							type="url"
							autocomplete="off"
							data-test="base-address"
							@input="plan = null" />
					</label>
					<label class="wholeBaseField">
						<span>{{ t('openregister', 'Base ID') }}</span>
						<input
							v-model="baseId"
							type="text"
							autocomplete="off"
							data-test="base-id"
							@input="plan = null" />
					</label>
					<label class="wholeBaseField">
						<span>{{ t('openregister', 'Personal token') }}</span>
						<input
							v-model="token"
							type="password"
							autocomplete="off"
							data-test="base-token"
							@input="plan = null" />
					</label>
					<p class="wholeBaseHint">
						{{
							t(
								'openregister',
								'Only used for this import and forgotten afterwards.',
							)
						}}
					</p>
				</template>
				<label class="wholeBaseField">
					<span>{{
						connects
							? t('openregister', 'Or the export of the base')
							: t('openregister', 'Export of the base')
					}}</span>
					<input
						type="file"
						accept=".json,.zip"
						data-test="base-file"
						@change="pickFile" />
				</label>
				<div class="wholeBaseRead">
					<NcButton
						:disabled="!canRead || busy"
						data-test="base-read"
						@click="readBase">
						{{ t('openregister', 'Read base') }}
					</NcButton>
					<span
						v-if="plan"
						class="wholeBaseSummary"
						data-test="base-summary">
						{{
							t(
								'openregister',
								'Read at {time}. Tables: {tables}, rows: {rows}, link fields: {links}',
								readSummary,
							)
						}}
					</span>
				</div>
			</template>
		</section>

		<!-- Step 2: what is created -->
		<section
			v-if="plan && job === null"
			class="wholeBaseStep"
			data-test="base-proposal">
			<h3>{{ t('openregister', 'Step 2: what is created') }}</h3>
			<table class="wholeBaseTable">
				<thead>
					<tr>
						<th scope="col">
							{{
								t('openregister', 'Table in {product}', {
									product: productLabel,
								})
							}}
						</th>
						<th scope="col">
							{{ t('openregister', 'Becomes type') }}
						</th>
						<th scope="col" class="wholeBaseNumber">
							{{ t('openregister', 'Rows') }}
						</th>
						<th scope="col">
							{{ t('openregister', 'Remarks') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="row in rows"
						:key="row.table"
						:data-test="'base-table-' + row.table">
						<td>{{ row.table }}</td>
						<td v-if="row.historyOf">
							{{ t('openregister', 'skipped') }}
						</td>
						<td v-else>
							{{
								row.isNew
									? t('openregister', '{type} (new)', {
											type: row.type,
										})
									: row.type
							}}
						</td>
						<td class="wholeBaseNumber">
							{{ row.rows.toLocaleString() }}
						</td>
						<td>
							<span
								v-for="field in row.links"
								:key="field"
								class="wholeBaseRemark">
								{{
									t(
										'openregister',
										'link field {field} becomes a relation',
										{ field },
									)
								}}
							</span>
							<span
								v-if="row.historyOf"
								class="wholeBaseRemark"
								:data-test="'base-history-' + row.table">
								{{
									t(
										'openregister',
										'becomes audit trail on {type}',
										{ type: row.historyOf },
									)
								}}
							</span>
							<span
								v-if="row.attachments.count > 0"
								class="wholeBaseRemark"
								:data-test="'base-attachments-' + row.table">
								{{
									t(
										'openregister',
										'attachments become files ({size})',
										{
											size: readableSize(
												row.attachments.bytes,
											),
										},
									)
								}}
							</span>
						</td>
					</tr>
				</tbody>
			</table>

			<NcNoteCard v-if="danglingLinks.length > 0" type="warning">
				<p>
					{{
						t('openregister', 'Links to rows that are not in the export')
					}}
				</p>
				<ul>
					<li
						v-for="link in danglingLinks"
						:key="link.table + link.row + link.missing">
						{{ link.message }}
					</li>
				</ul>
			</NcNoteCard>

			<NcCheckboxRadioSwitch
				v-if="viewCount > 0"
				:modelValue="takeViews"
				type="checkbox"
				data-test="base-take-views"
				@update:modelValue="takeViews = $event">
				{{
					t(
						'openregister',
						'Take over the views from {product} as saved views ({count})',
						{ product: productLabel, count: viewCount },
					)
				}}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch
				:modelValue="updateExisting"
				type="checkbox"
				data-test="base-update-existing"
				@update:modelValue="updateExisting = $event">
				{{
					t(
						'openregister',
						'Update existing records with the same key instead of creating duplicates',
					)
				}}
			</NcCheckboxRadioSwitch>
			<div class="wholeBaseScope">
				<NcCheckboxRadioSwitch
					:modelValue="scope"
					value="all"
					name="wholeBaseScope"
					type="radio"
					data-test="base-scope-all"
					@update:modelValue="scope = $event">
					{{ t('openregister', 'Import everything at once') }}
				</NcCheckboxRadioSwitch>
				<NcCheckboxRadioSwitch
					:modelValue="scope"
					value="trial"
					name="wholeBaseScope"
					type="radio"
					data-test="base-scope-trial"
					@update:modelValue="scope = $event">
					{{ t('openregister', 'First a trial import of 100 rows') }}
				</NcCheckboxRadioSwitch>
			</div>

			<div class="wholeBaseActions">
				<NcButton
					variant="primary"
					:disabled="busy"
					data-test="base-confirm"
					@click="confirmBase">
					{{ t('openregister', 'Import base') }}
				</NcButton>
			</div>
		</section>

		<!-- The import task, per table -->
		<section v-if="job !== null" class="wholeBaseStep" data-test="base-outcome">
			<h3>
				{{
					t('openregister', 'Import task: base {name}', { name: baseName })
				}}
			</h3>
			<p class="wholeBaseProgress" data-test="base-progress">
				<span
					class="wholeBaseBadge"
					:class="'wholeBaseBadge--' + jobStatus"
					>{{ statusLabel(jobStatus) }}</span
				>
				{{
					t(
						'openregister',
						'Started {time} by {user}. Tables: {tablesDone} of {tablesTotal}. Rows: {rowsDone} of {rowsTotal}.',
						progressLine,
					)
				}}
			</p>

			<NcNoteCard v-if="finished && job.state !== 'completed'" type="error">
				<p>
					{{
						t('openregister', 'Import failed: {reason}', {
							reason:
								job.report && job.report.error
									? job.report.error
									: job.state,
						})
					}}
				</p>
			</NcNoteCard>

			<table class="wholeBaseTable">
				<thead>
					<tr>
						<th scope="col">
							{{ t('openregister', 'Table') }}
						</th>
						<th scope="col">
							{{ t('openregister', 'Outcome') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="row in tableStates"
						:key="row.table"
						:data-test="'base-outcome-' + row.table">
						<td>{{ row.table }}</td>
						<td>
							<span
								class="wholeBaseBadge"
								:class="'wholeBaseBadge--' + row.status"
								>{{ statusLabel(row.status) }}</span
							>
							<template v-if="row.status === 'done'">
								{{
									n(
										'openregister',
										'%n record',
										'%n records',
										row.records,
									)
								}}
								<template v-if="row.historyOf">
									·
									{{
										t(
											'openregister',
											'becomes audit trail on {type}',
											{ type: row.historyOf },
										)
									}}
								</template>
								<template v-if="row.files > 0">
									·
									{{
										n(
											'openregister',
											'%n file',
											'%n files',
											row.files,
										)
									}}
								</template>
								<template v-if="row.filesTooLarge > 0">
									·
									{{
										n(
											'openregister',
											'%n attachment too large (skipped)',
											'%n attachments too large (skipped)',
											row.filesTooLarge,
										)
									}}
								</template>
								<template v-if="row.filesNotWritten > 0">
									·
									{{
										n(
											'openregister',
											'%n attachment not written',
											'%n attachments not written',
											row.filesNotWritten,
										)
									}}
								</template>
								<template v-if="row.failed > 0">
									·
									{{
										t('openregister', 'Not imported: {count}', {
											count: row.failed,
										})
									}}
								</template>
							</template>
						</td>
					</tr>
				</tbody>
			</table>

			<p
				v-if="finished && job.report && job.report.views"
				class="wholeBaseSummary"
				data-test="base-views-saved">
				{{
					t('openregister', 'Saved views: {count}', {
						count: job.report.views.saved,
					})
				}}
			</p>

			<NcNoteCard v-if="finished && jobLinks.length > 0" type="warning">
				<p>
					{{
						t('openregister', 'Links to rows that are not in the export')
					}}
				</p>
				<ul>
					<li
						v-for="link in jobLinks"
						:key="link.table + link.row + link.missing">
						{{ link.message }}
					</li>
				</ul>
			</NcNoteCard>

			<NcNoteCard v-if="rolledBack" type="success">
				<p data-test="base-rolled-back">
					{{
						t(
							'openregister',
							'The import was rolled back. Records removed: {count}',
							{ count: rolledBack.deleted },
						)
					}}
				</p>
			</NcNoteCard>

			<p class="wholeBaseFootnote">
				{{ t('openregister', 'The task runs in the background.') }}
				<template v-if="rollbackPossible">
					{{
						t(
							'openregister',
							'Rolling back is possible until 7 days after the task finished.',
						)
					}}
				</template>
			</p>

			<p
				v-if="confirmingRollback"
				class="wholeBaseConfirmRollback"
				data-test="base-rollback-confirm">
				{{
					t(
						'openregister',
						'Remove the records this import created? Updated records, the register and its types stay.',
					)
				}}
			</p>

			<div class="wholeBaseActions">
				<template v-if="rollbackPossible">
					<NcButton
						v-if="!confirmingRollback"
						:disabled="busy"
						data-test="base-rollback"
						@click="confirmingRollback = true">
						{{ t('openregister', 'Roll back') }}
					</NcButton>
					<template v-else>
						<NcButton
							:disabled="busy"
							@click="confirmingRollback = false">
							{{ t('openregister', 'Cancel') }}
						</NcButton>
						<NcButton
							variant="error"
							:disabled="busy"
							data-test="base-rollback-do"
							@click="rollBack">
							{{ t('openregister', 'Roll back') }}
						</NcButton>
					</template>
				</template>
				<NcButton :disabled="!finished" @click="$emit('close')">
					{{ t('openregister', 'Close') }}
				</NcButton>
			</div>
		</section>
	</div>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
/**
 * The "Whole base" option of the import screen, as its board draws it: pick
 * the product, read the base, see what each table becomes, choose the
 * options and follow the import task per table.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
import axios from '@nextcloud/axios'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcCheckboxRadioSwitch, NcNoteCard } from '@nextcloud/vue'
import {
	BASE_PRODUCTS,
	canRollBack,
	isFinished,
	jobProgress,
	jobTables,
	planRows,
	policyFor,
	readableSize,
	viewCount,
} from './wholeBase.js'

/**
 * How often the running import is asked for its progress, in ms.
 */
const POLL_EVERY = 2000

/**
 * The state of the source form: the product, its file or address, base and token.
 *
 * @return {object} The initial source state
 */
function initialSourceState() {
	return {
		product: BASE_PRODUCTS[0].id,
		file: null,
		address: 'https://app.nocodb.com',
		baseId: '',
		token: '',
	}
}

/**
 * The state of the import plan: what was read and the choices made on it.
 *
 * @return {object} The initial plan state
 */
function initialPlanState() {
	return {
		plan: null,
		readAt: null,
		updateExisting: true,
		takeViews: true,
		scope: 'all',
	}
}

/**
 * The state of the import job: its progress, a pending rollback and errors.
 *
 * @return {object} The initial job state
 */
function initialJobState() {
	return {
		job: null,
		startedAt: null,
		confirmingRollback: false,
		busy: false,
		error: null,
		timer: null,
	}
}

export default {
	name: 'WholeBaseImport',
	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		NcNoteCard,
	},

	emits: ['close', 'chooseFile'],

	/**
	 * Component data properties
	 *
	 * @return {object}
	 */
	data() {
		return {
			...initialSourceState(),
			...initialPlanState(),
			...initialJobState(),
		}
	},

	computed: {
		/**
		 * The product tiles.
		 *
		 * @return {Array<object>} Id, label and whether it can be read
		 */
		products() {
			return BASE_PRODUCTS
		},

		/**
		 * The chosen product.
		 *
		 * @return {object} The tile
		 */
		chosen() {
			return (
				BASE_PRODUCTS.find((option) => option.id === this.product)
				|| BASE_PRODUCTS[0]
			)
		},

		/**
		 * Whether the chosen product can be read over its connection (base id and personal token).
		 *
		 * @return {boolean}
		 */
		connects() {
			return this.chosen.connects === true
		},

		/**
		 * Whether there is something to read: an export, or a base id with a token.
		 *
		 * @return {boolean}
		 */
		canRead() {
			if (this.file) {
				return true
			}
			return (
				this.connects
				&& this.baseId.trim() !== ''
				&& this.token.trim() !== ''
				&& this.address.trim() !== ''
			)
		},

		/**
		 * The chosen product's name.
		 *
		 * @return {string}
		 */
		productLabel() {
			return this.chosen.label
		},

		/**
		 * Whether a base from the chosen product can be read.
		 *
		 * @return {boolean}
		 */
		productReads() {
			return this.chosen.reads
		},

		/**
		 * One row per source table: the type it becomes, rows, remarks.
		 *
		 * @return {Array<object>} The rows
		 */
		rows() {
			return planRows(this.plan)
		},

		/**
		 * The values of the read summary line.
		 *
		 * @return {object} time, tables, rows and links
		 */
		readSummary() {
			return {
				time: this.clock(this.readAt),
				tables: this.rows.length,
				rows: this.rows
					.reduce((sum, row) => sum + row.rows, 0)
					.toLocaleString(),

				links: this.plan?.proposal?.relations?.length || 0,
			}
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
		 * The name of the base being imported.
		 *
		 * @return {string}
		 */
		baseName() {
			return this.plan?.proposal?.register?.title || ''
		},

		/**
		 * The status of every table of the job.
		 *
		 * @return {Array<object>} One row per table
		 */
		tableStates() {
			return jobTables(this.plan, this.job)
		},

		/**
		 * The values of the job's progress line.
		 *
		 * @return {object} time, user and the counts
		 */
		progressLine() {
			const progress = jobProgress(this.plan, this.job)
			const user = getCurrentUser()
			return {
				time: this.clock(this.startedAt),
				user: user?.displayName || user?.uid || this.job?.startedBy || '',
				tablesDone: progress.tablesDone,
				tablesTotal: progress.tablesTotal,
				rowsDone: progress.rowsDone.toLocaleString(),
				rowsTotal: progress.rowsTotal.toLocaleString(),
			}
		},

		/**
		 * The job's own status: running, done or failed.
		 *
		 * @return {string}
		 */
		jobStatus() {
			if (!this.finished) {
				return 'running'
			}
			return this.job.state === 'completed' ? 'done' : 'failed'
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
		 * Whether the finished import can still be rolled back.
		 *
		 * @return {boolean}
		 */
		rollbackPossible() {
			return canRollBack(this.job)
		},

		/**
		 * The rollback the job records, or null.
		 *
		 * @return {object|null} at, by, deleted and skipped
		 */
		rolledBack() {
			return this.job?.report?.rolledBack || null
		},

		/**
		 * Whether the import has stopped.
		 *
		 * @return {boolean}
		 */
		finished() {
			return isFinished(this.job)
		},

		/**
		 * How many record views the read base holds.
		 *
		 * @return {number}
		 */
		viewCount() {
			return viewCount(this.plan)
		},
	},

	beforeUnmount() {
		this.stopPolling()
	},

	methods: {
		t,
		n,
		readableSize,

		/**
		 * Choose the source product; a read base of another product is dropped.
		 *
		 * @param {string} id The product id
		 */
		pickProduct(id) {
			if (id === this.product) {
				return
			}
			this.product = id
			this.plan = null
			this.error = null
		},

		/**
		 * Keep the export the administrator picked.
		 *
		 * @param {Event} event The change event of the file input
		 */
		pickFile(event) {
			this.file = event.target.files?.[0] || null
			this.plan = null
			this.error = null
		},

		/**
		 * The form data both calls send: the export and its product.
		 *
		 * @return {FormData}
		 */
		baseForm() {
			const form = new FormData()
			if (this.file) {
				form.append('file', this.file)
			} else {
				form.append('address', this.address.trim())
				form.append('baseId', this.baseId.trim())
				form.append('token', this.token.trim())
			}
			form.append('format', this.product)
			return form
		},

		/**
		 * Read the export and show what it becomes; nothing is written.
		 */
		async readBase() {
			await this.call(async () => {
				const response = await axios.post(
					generateUrl('/apps/openregister/api/import-previews/base'),
					this.baseForm(),
				)
				this.plan = response.data
				this.readAt = new Date()
			})
		},

		/**
		 * Confirm the import with the chosen options, and follow the job.
		 */
		async confirmBase() {
			await this.call(async () => {
				const response = await axios.post(
					generateUrl(
						'/apps/openregister/api/import-previews/base/confirm',
					),
					this.confirmForm(),
				)
				this.job = response.data
				this.startedAt = new Date()
				this.startPolling()
			})
		},

		/**
		 * The confirm request: the base form with the chosen policy, whether
		 * the views come along, and whether this is a trial.
		 *
		 * @return {FormData} The form.
		 */
		confirmForm() {
			const form = this.baseForm()
			form.append('policy', policyFor(this.updateExisting))
			form.append(
				'views',
				this.takeViews && this.viewCount > 0 ? 'true' : 'false',
			)
			form.append('trial', this.scope === 'trial' ? 'true' : 'false')
			return form
		},

		/**
		 * Roll the finished import back: the objects it created are removed.
		 */
		async rollBack() {
			await this.call(async () => {
				const response = await axios.post(
					generateUrl(
						'/apps/openregister/api/import-previews/base/{id}/rollback',
						{ id: this.job.id },
					),
				)
				this.job = response.data
				this.confirmingRollback = false
			})
		},

		/**
		 * Ask the bulk job for its progress.
		 */
		async refreshJob() {
			const response = await axios.get(
				generateUrl('/apps/openregister/api/bulk-jobs/{id}', {
					id: this.job.id,
				}),
			)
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
			if (isFinished(this.job)) {
				return
			}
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
		 * The label of a table or job status.
		 *
		 * @param {string} status done, running, waiting or failed
		 * @return {string} The label
		 */
		statusLabel(status) {
			return (
				{
					done: t('openregister', 'Completed'),
					running: t('openregister', 'Running'),
					waiting: t('openregister', 'Waiting'),
					failed: t('openregister', 'Failed'),
				}[status] || status
			)
		},

		/**
		 * A time of day as hours and minutes.
		 *
		 * @param {Date|null} date The moment
		 * @return {string} The time, or empty
		 */
		clock(date) {
			if (!(date instanceof Date)) {
				return ''
			}
			return date.toLocaleTimeString([], {
				hour: '2-digit',
				minute: '2-digit',
			})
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
	gap: 14px;
}

.wholeBaseIntro,
.wholeBaseFootnote {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.wholeBaseTiles {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
}

.wholeBaseTile {
	height: 30px;
	padding: 0 12px;
	margin: 0;
	border-radius: 15px;
	border: 1px solid var(--color-border-maxcontrast);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 13px;
	font-weight: 600;
	white-space: nowrap;
	cursor: pointer;
}

.wholeBaseTile--active {
	border-color: var(--color-primary-element);
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.wholeBaseStep {
	display: flex;
	flex-direction: column;
	gap: 10px;
}

.wholeBaseStep h3 {
	margin: 0;
	font-size: 15px;
	font-weight: 700;
}

.wholeBaseField {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.wholeBaseField input:not([type='file']) {
	width: 100%;
	max-width: 480px;
}

.wholeBaseHint {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.wholeBaseRead {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 12px;
}

.wholeBaseSummary {
	color: var(--color-text-maxcontrast);
}

.wholeBaseTable {
	width: 100%;
	border-collapse: collapse;
}

.wholeBaseTable th,
.wholeBaseTable td {
	padding: 6px 8px;
	text-align: start;
	border-bottom: 1px solid var(--color-border);
}

.wholeBaseTable th {
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.wholeBaseNumber {
	text-align: end !important;
	font-variant-numeric: tabular-nums;
}

.wholeBaseRemark {
	display: block;
	color: var(--color-text-maxcontrast);
}

.wholeBaseScope {
	display: flex;
	flex-wrap: wrap;
	gap: 16px;
}

.wholeBaseProgress {
	margin: 0;
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
}

.wholeBaseBadge {
	display: inline-block;
	border: 1px solid transparent;
	padding: 0 8px;
	margin-inline-end: 6px;
	border-radius: var(--border-radius-pill);
	font-size: 12px;
	font-weight: 600;
	background: var(--color-background-dark);
}

.wholeBaseBadge--done {
	background: var(--color-main-background);
	border: 1px solid var(--color-success);
	color: var(--color-success-text);
}

.wholeBaseBadge--running {
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.wholeBaseBadge--failed {
	background: var(--color-main-background);
	border: 1px solid var(--color-error);
	color: var(--color-error-text);
}

.wholeBaseConfirmRollback {
	margin: 0;
	font-weight: 600;
}

.wholeBaseActions {
	display: flex;
	gap: 8px;
	justify-content: flex-end;
}
</style>
