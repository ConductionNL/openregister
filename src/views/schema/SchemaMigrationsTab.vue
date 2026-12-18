<template>
	<div class="schemaMigrationsTab">
		<NcAppContentDetails>
			<h2>{{ t('openregister', 'Migrations') }}</h2>
			<p class="lead">
				{{
					t(
						'openregister',
						'Renaming a field or the record type keeps every value. A preview comes first, and a run can be rolled back.',
					)
				}}
			</p>

			<form class="renameBuilder" @submit.prevent="preview">
				<div
					class="renameKinds"
					role="radiogroup"
					:aria-label="t('openregister', 'Type')">
					<NcCheckboxRadioSwitch
						v-model="kind"
						type="radio"
						name="renameKind"
						value="field"
						data-test="rename-kind-field">
						{{ t('openregister', 'Rename a field') }}
					</NcCheckboxRadioSwitch>
					<NcCheckboxRadioSwitch
						v-model="kind"
						type="radio"
						name="renameKind"
						value="schema"
						data-test="rename-kind-schema">
						{{ t('openregister', 'Rename the record type') }}
					</NcCheckboxRadioSwitch>
				</div>

				<div class="renameFields">
					<NcSelect
						v-if="kind === 'field'"
						v-model="from"
						:options="propertyNames"
						:inputLabel="t('openregister', 'Current name')"
						:clearable="false"
						data-test="rename-from" />
					<NcTextField
						v-else
						:modelValue="from"
						:label="t('openregister', 'Current name')"
						:disabled="true"
						data-test="rename-from" />
					<NcTextField
						v-model="to"
						:label="t('openregister', 'New name')"
						data-test="rename-to" />
				</div>

				<div class="renameActions">
					<NcButton
						variant="secondary"
						type="submit"
						:disabled="!planReady || busy"
						data-test="rename-preview">
						{{ t('openregister', 'Preview') }}
					</NcButton>
					<NcButton
						variant="primary"
						:disabled="!previewed || busy"
						data-test="rename-run"
						@click="run">
						{{ t('openregister', 'Run migration') }}
					</NcButton>
				</div>
			</form>

			<p v-if="error" class="refusal" role="alert">
				{{ error }}
			</p>

			<section
				v-if="previewed"
				class="renamePreview"
				data-test="rename-preview-result">
				<p class="previewCount">
					{{ previewSummary }}
				</p>
				<template v-if="warnings.length > 0">
					<p>
						{{ t('openregister', 'Still named here, not rewritten:') }}
					</p>
					<ul class="previewWarnings">
						<li v-for="(warning, index) in warnings" :key="index">
							{{ warning.name || warning.id }} ({{ warning.kind }}):
							{{ (warning.paths || []).join(', ') }}
						</li>
					</ul>
				</template>
			</section>

			<p v-if="started" class="started" role="status">
				{{
					t(
						'openregister',
						'Started, the objects are migrated in the background.',
					)
				}}
			</p>

			<h3>{{ t('openregister', 'Runs') }}</h3>
			<NcLoadingIcon v-if="loading" :size="32" />
			<p v-else-if="runs.length === 0" class="empty">
				{{ t('openregister', 'No migrations have run on this schema yet.') }}
			</p>
			<table v-else class="runTable" data-test="migration-runs">
				<thead>
					<tr>
						<th scope="col">
							{{ t('openregister', 'Type') }}
						</th>
						<th scope="col">
							{{ t('openregister', 'From') }}
						</th>
						<th scope="col">
							{{ t('openregister', 'To') }}
						</th>
						<th scope="col">
							{{ t('openregister', 'State') }}
						</th>
						<th scope="col">
							{{ t('openregister', 'Started') }}
						</th>
						<th scope="col">
							<span class="hidden-visually">{{
								t('openregister', 'Roll back')
							}}</span>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="item in runs" :key="item.id">
						<td>{{ typeLabel(item) }}</td>
						<td>{{ stepOf(item).from || '' }}</td>
						<td>{{ stepOf(item).to || '' }}</td>
						<td>{{ stateLabel(item.state) }}</td>
						<td>{{ startedLabel(item) }}</td>
						<td>
							<NcButton
								v-if="canRollBack(item)"
								variant="tertiary"
								:disabled="busy"
								data-test="run-rollback"
								@click="rollback(item)">
								{{ t('openregister', 'Roll back') }}
							</NcButton>
						</td>
					</tr>
				</tbody>
			</table>
		</NcAppContentDetails>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import {
	NcAppContentDetails,
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import {
	affectedCount,
	fetchSchemaRuns,
	previewSchemaMigration,
	renamePlan,
	rollbackSchemaRun,
	runSchemaMigration,
} from '../../services/schemaMigrations.js'

/**
 * Rename a field or the record type of one schema, and see the runs that did.
 *
 * A rename is previewed before it runs: the preview names how many records change
 * and which flows, notification rules and saved views still name the old name. A
 * finished run can be rolled back once. A renamed record type keeps answering on
 * its old address.
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-rename-without-loss/tasks.md#3.1
 */
/**
 * Why a migration request was refused, as shown to the reader.
 *
 * @spec exclude Pure error-text picker for the migrations tab.
 * @param {object|undefined} answer The server's answer body
 * @return {string} The text
 */
function refusalText(answer) {
	const problems = Array.isArray(answer?.problems) ? answer.problems.join(' ') : ''
	return (
		problems
		|| answer?.error
		|| t('openregister', 'The migration request failed.')
	)
}

export default {
	name: 'SchemaMigrationsTab',

	components: {
		NcAppContentDetails,
		NcButton,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcSelect,
		NcTextField,
	},

	props: {
		/** The schema being migrated. */
		schema: { type: Object, required: true },
	},

	emits: ['renamed'],

	data() {
		return {
			kind: 'field',
			from: '',
			to: '',
			runs: [],
			loading: true,
			busy: false,
			error: '',
			previewed: false,
			results: [],
			warnings: [],
			started: false,
		}
	},

	computed: {
		/**
		 * The schema's field names, for the field picker.
		 *
		 * @return {Array<string>}
		 */
		propertyNames() {
			return Object.keys(this.schema.properties || {}).sort()
		},

		/**
		 * The plan the form describes.
		 *
		 * @return {Array<object>}
		 */
		plan() {
			return renamePlan(this.kind, this.from || '', this.to || '')
		},

		/**
		 * Whether the form names two different names.
		 *
		 * @return {boolean}
		 */
		planReady() {
			const step = this.plan[0]
			return step.from !== '' && step.to !== '' && step.from !== step.to
		},

		/**
		 * The line under the preview.
		 *
		 * @return {string}
		 */
		previewSummary() {
			const count = affectedCount(this.results)
			if (this.kind === 'schema') {
				return t('openregister', 'Objects that change: {count}', { count })
			}
			return t('openregister', '{count} of {sample} sampled objects change', {
				count,
				sample: this.results.length,
			})
		},
	},

	watch: {
		'schema.id': {
			handler: 'load',
			immediate: true,
		},

		kind() {
			this.from = this.kind === 'schema' ? this.schema.slug || '' : ''
			this.to = ''
		},

		plan() {
			this.previewed = false
			this.started = false
		},
	},

	methods: {
		t,

		/**
		 * Read the run list.
		 *
		 * @return {Promise<void>}
		 */
		async load() {
			if (!this.schema.id) {
				return
			}
			this.loading = true
			try {
				this.runs = await fetchSchemaRuns(this.schema.id)
			} catch {
				this.runs = []
			} finally {
				this.loading = false
			}
		},

		/**
		 * Preview the rename.
		 *
		 * @return {Promise<void>}
		 */
		async preview() {
			if (!this.planReady) {
				return
			}
			await this.guarded(async () => {
				const { results, warnings } = await previewSchemaMigration(
					this.schema.id,
					this.plan,
				)
				this.results = results
				this.warnings = warnings
				this.previewed = true
			})
		},

		/**
		 * Run the previewed rename.
		 *
		 * @return {Promise<void>}
		 */
		async run() {
			await this.guarded(async () => {
				await runSchemaMigration(this.schema.id, this.plan)
				this.started = true
				if (this.kind === 'schema') {
					/**
					 * The record type was renamed; the parent reloads the schema.
					 *
					 * @event renamed
					 */
					this.$emit('renamed', this.plan[0].to)
				}
				await this.load()
			})
		},

		/**
		 * Roll a run back.
		 *
		 * @param {object} item The run.
		 * @return {Promise<void>}
		 */
		async rollback(item) {
			await this.guarded(async () => {
				await rollbackSchemaRun(this.schema.id, item.id)
				if (this.stepOf(item).op === 'renameSchema') {
					this.$emit('renamed', this.stepOf(item).from)
				}
				await this.load()
			})
		},

		/**
		 * Run a request, keeping the form busy and reporting a refusal.
		 *
		 * @param {() => Promise<void>} request The request.
		 * @return {Promise<void>}
		 */
		async guarded(request) {
			this.busy = true
			this.error = ''
			try {
				await request()
			} catch (e) {
				this.error = refusalText(e?.response?.data)
			} finally {
				this.busy = false
			}
		},

		/**
		 * The first step of a run's plan.
		 *
		 * @param {object} item The run.
		 * @return {object}
		 */
		stepOf(item) {
			return (Array.isArray(item.plan) && item.plan[0]) || {}
		},

		/**
		 * Whether a run can still be rolled back.
		 *
		 * @param {object} item The run.
		 * @return {boolean}
		 */
		canRollBack(item) {
			return (
				item.type === 'migration'
				&& ['completed', 'failed'].includes(item.state)
			)
		},

		/**
		 * What a run renamed, in words: a field or the schema; the run type otherwise.
		 *
		 * @param {object} item The run.
		 * @return {string}
		 */
		typeLabel(item) {
			const labels = {
				rename: t('openregister', 'Field'),
				renameSchema: t('openregister', 'Schema'),
			}
			const op = this.stepOf(item).op
			return labels[op] || op || item.type || ''
		},

		/**
		 * The words for a run's state.
		 *
		 * @param {string} state The state.
		 * @return {string}
		 */
		stateLabel(state) {
			const labels = {
				running: t('openregister', 'Running'),
				completed: t('openregister', 'Completed'),
				failed: t('openregister', 'Failed'),
				'rolled-back': t('openregister', 'Rolled back'),
			}
			return labels[state] || state || ''
		},

		/**
		 * When and by whom a run started.
		 *
		 * @param {object} item The run.
		 * @return {string}
		 */
		startedLabel(item) {
			const when = item.created ? new Date(item.created).toLocaleString() : ''
			return [when, item.startedBy].filter(Boolean).join(', ')
		},
	},
}
</script>

<style scoped>
.schemaMigrationsTab {
	padding: 20px;
}

.lead {
	color: var(--color-text-maxcontrast);
	margin-bottom: 16px;
}

.renameKinds,
.renameFields,
.renameActions {
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
	margin-bottom: 12px;
}

.renameFields > * {
	flex: 1 1 240px;
}

.refusal {
	color: var(--color-error-text);
}

.previewWarnings {
	list-style: disc;
	padding-inline-start: 20px;
}

.runTable {
	width: 100%;
	border-collapse: collapse;
}

.runTable th,
.runTable td {
	text-align: start;
	padding: 8px;
	border-bottom: 1px solid var(--color-border);
}
</style>
