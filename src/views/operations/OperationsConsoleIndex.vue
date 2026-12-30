<template>
	<!-- eslint-disable vue/no-undef-components -- registered through pageShellComponents, which the rule cannot follow -->
	<NcAppContent>
		<div class="viewContainer">
			<div class="viewHeader">
				<h1 class="viewHeaderTitleIndented">
					{{ t('openregister', 'Operations') }}
				</h1>
				<p>
					{{
						t(
							'openregister',
							'See what this instance is doing right now. Jobs, notifications and rules, with the failures first.',
						)
					}}
				</p>
			</div>

			<NcLoadingIcon v-if="loading" :size="32" />

			<template v-else>
				<NcNoteCard v-if="error" type="error">
					{{ error }}
				</NcNoteCard>

				<section class="paneRow">
					<article
						v-for="pane in panes"
						:key="pane.id"
						class="paneCard"
						:class="{ paneCardAttention: pane.attention > 0 }">
						<h2>{{ paneLabel(pane.id) }}</h2>
						<p class="paneTotal">
							{{ pane.total }}
						</p>
						<p class="paneAttention">
							{{ attentionLine(pane) }}
						</p>
					</article>
				</section>

				<p class="windowNote">
					{{
						n(
							'openregister',
							'Counted over the last hour.',
							'Counted over the last %n hours.',
							windowHours,
						)
					}}
				</p>

				<section class="consoleSection">
					<h2>{{ t('openregister', 'Jobs') }}</h2>

					<NcEmptyContent
						v-if="bulkJobs.length === 0"
						:name="t('openregister', 'No jobs have run yet')"
						:description="
							t(
								'openregister',
								'Start a bulk action and it appears here, with its outcome.',
							)
						">
						<template #icon>
							<CogOutline :size="64" />
						</template>
					</NcEmptyContent>

					<CnDataTable
						v-else
						class="consoleTable"
						:columns="jobColumns"
						:rows="bulkJobs"
						:cellClass="cellClass">
						<template #column-startedBy="{ value }">
							{{ value }}
						</template>
						<template #column-processed="{ row: job }">
							{{ job.processed }} / {{ job.total }}
						</template>
						<template #column-failure="{ row: job }">
							{{ failureOf(job) }}
						</template>
						<template #actions-header>
							{{ t('openregister', 'Do') }}
						</template>
						<template #row-actions="{ row: job }">
							<div class="actionCell">
								<NcButton
									v-for="action in jobActions(job)"
									:key="action.id"
									variant="secondary"
									:disabled="acting === job.id"
									@click="act(job, action.id)">
									{{ action.label }}
								</NcButton>
							</div>
						</template>
					</CnDataTable>

					<NcNoteCard v-if="unobserved.length > 0" type="warning">
						{{
							n(
								'openregister',
								'%n background job records no outcome, so this list cannot show how it went.',
								'%n background jobs record no outcome, so this list cannot show how they went.',
								unobserved.length,
							)
						}}
						<span class="unobservedNames">{{ unobservedNames }}</span>
					</NcNoteCard>

					<p v-if="flowRunJobs.length > 0" class="flowRunHistory">
						<a :href="flowRunsUrl">{{ t('openregister', 'Flow run history') }}</a>
						<span class="unobservedNames">{{ flowRunJobs.map((job) => job.name).join(', ') }}</span>
					</p>
				</section>

				<section class="consoleSection">
					<h2>{{ t('openregister', 'Notifications') }}</h2>
					<p v-if="notificationPane">
						{{
							t('openregister', 'Sent: {delivered} of {total}.', {
								delivered: notificationPane.delivered,
								total: notificationPane.total,
							})
						}}
						{{
							t('openregister', 'Waiting to go out: {queued}.', {
								queued: notificationPane.queued,
							})
						}}
					</p>
					<NcNoteCard
						v-if="notificationPane && notificationPane.templateGaps > 0"
						type="warning">
						{{
							n(
								'openregister',
								'%n platform event has no text. It fires with nothing to say.',
								'%n platform events have no text. They fire with nothing to say.',
								notificationPane.templateGaps,
							)
						}}
					</NcNoteCard>
					<CnDataTable
						v-if="notificationOutcomes.length > 0"
						class="consoleTable"
						:columns="outcomeColumns"
						:rows="notificationOutcomes"
						rowKey="status" />
				</section>

				<section class="consoleSection">
					<h2>{{ t('openregister', 'Rule runs') }}</h2>

					<NcEmptyContent
						v-if="rulesHoldingAnError.length === 0"
						:name="t('openregister', 'No rule is holding an error')"
						:description="
							t(
								'openregister',
								'A rule that errors shows up here with its message.',
							)
						">
						<template #icon>
							<CogOutline :size="48" />
						</template>
					</NcEmptyContent>

					<CnDataTable
						v-else
						class="consoleTable"
						:columns="ruleColumns"
						:rows="rulesHoldingAnError"
						rowKey="ruleId"
						:cellClass="cellClass">
						<template #column-schemaSlug="{ value }">
							{{ value }}
						</template>
						<template #column-lastError="{ value }">
							{{ value }}
						</template>
						<template #column-lastErrorAt="{ value }">
							{{ momentOf(value) }}
						</template>
					</CnDataTable>
				</section>

				<section class="consoleSection">
					<h2>{{ t('openregister', 'Run history') }}</h2>

					<div class="runFilters">
						<label class="runFilter">
							<span>{{ t('openregister', 'Outcome') }}</span>
							<select v-model="runOutcome" @change="loadRuns">
								<option value="">
									{{ t('openregister', 'Every outcome') }}
								</option>
								<option value="running">
									{{ t('openregister', 'Still running') }}
								</option>
								<option value="completed">
									{{ t('openregister', 'Completed') }}
								</option>
								<option value="failed">
									{{ t('openregister', 'Failed') }}
								</option>
							</select>
						</label>

						<label class="runFilter">
							<span>{{ t('openregister', 'Period') }}</span>
							<select
								v-model.number="runWindowHours"
								@change="loadRuns">
								<option :value="24">
									{{ t('openregister', 'Last day') }}
								</option>
								<option :value="168">
									{{ t('openregister', 'Last week') }}
								</option>
								<option :value="720">
									{{ t('openregister', 'Last month') }}
								</option>
							</select>
						</label>
					</div>

					<NcEmptyContent
						v-if="runs.length === 0"
						:name="t('openregister', 'No run in this period')"
						:description="
							t(
								'openregister',
								'Every recorded run shows up here with how it came out.',
							)
						">
						<template #icon>
							<CogOutline :size="48" />
						</template>
					</NcEmptyContent>

					<CnDataTable
						v-else
						class="consoleTable"
						:columns="runColumns"
						:rows="runs"
						:cellClass="cellClass">
						<template #column-started="{ value }">
							{{ momentOf(value) }}
						</template>
						<template #column-duration="{ row: run }">
							{{ durationOf(run) }}
						</template>
						<template #column-outcome="{ row: run }">
							{{ outcomeWords(run.outcome) }}
						</template>
						<template #column-message="{ row: run }">
							{{ run.message || '' }}
						</template>
						<template #column-actor="{ row: run }">
							{{ run.actor || t('openregister', 'The schedule') }}
						</template>
					</CnDataTable>
				</section>

				<SeedReportSection />

				<IndexHealthSection />

				<DependenciesSection />

				<section class="consoleSection">
					<h2>{{ t('openregister', 'Maintenance') }}</h2>

					<NcNoteCard v-if="maintenance.holds" type="warning">
						{{
							t(
								'openregister',
								'This register is closed. Readers are told: {message}',
								{ message: maintenance.message },
							)
						}}
					</NcNoteCard>

					<div class="maintenanceActions">
						<NcButton
							v-for="action in maintenanceActions"
							:key="action.slug"
							:disabled="acting === action.slug"
							@click="runNow(action.slug)">
							{{ action.label }}
						</NcButton>

						<NcButton
							v-if="maintenance.holds"
							variant="primary"
							:disabled="acting === 'maintenance'"
							@click="leaveMaintenance">
							{{ t('openregister', 'Open the register again') }}
						</NcButton>
						<NcButton
							v-else
							:disabled="acting === 'maintenance'"
							@click="enterMaintenance">
							{{ t('openregister', 'Close for maintenance') }}
						</NcButton>
					</div>

					<p v-if="facts.version" class="factsLine">
						{{
							t(
								'openregister',
								'Version {version}, build {build}, licence {licence}.',
								{
									version: facts.version,
									build: facts.build || '-',
									licence: facts.licence,
								},
							)
						}}
					</p>
				</section>

				<QueryConsoleSection />
			</template>
		</div>
	</NcAppContent>
</template>

<script>
import { CnDataTable } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { n, t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import CogOutline from 'vue-material-design-icons/CogOutline.vue'
import DependenciesSection from './DependenciesSection.vue'
import IndexHealthSection from './IndexHealthSection.vue'
import QueryConsoleSection from './QueryConsoleSection.vue'
import SeedReportSection from './SeedReportSection.vue'
import { pageShellComponents } from '../pageShell.js'

/**
 * The operations console.
 *
 * Reads the console's panes and its job rows, and drives the verbs each row
 * says it allows. The verbs are the bulk job resource's own endpoints, not a
 * second copy on the console: one ownership rule, in one place.
 *
 * @spec openspec/specs/operations-console/spec.md
 */
/**
 * Read the console, the bulk jobs and the rule runs at once.
 *
 * @return {Promise<Array<object>>} The three responses, in that order
 */
function fetchConsole() {
	return Promise.all([
		axios.get(generateUrl('/apps/openregister/api/v1/operations/console')),
		axios.get(generateUrl('/apps/openregister/api/v1/operations/jobs')),
		axios.get(generateUrl('/apps/openregister/api/v1/operations/rule-runs')),
	])
}

/**
 * The console's panes and job rows before the first read.
 *
 * @return {object} The empty console state
 */
function consoleState() {
	return {
		panes: [],
		windowHours: 24,
		bulkJobs: [],
		unobserved: [],
		flowRunJobs: [],
		rulesHoldingAnError: [],
	}
}

/**
 * The runs, maintenance and facts panes before the first read.
 *
 * @return {object} The empty pane state
 */
function paneState() {
	return {
		runs: [],
		runOutcome: '',
		runWindowHours: 24,
		maintenance: { holds: false, message: '', actor: null },
		facts: {},
	}
}

export default {
	name: 'OperationsConsoleIndex',

	components: {
		CnDataTable,
		CogOutline,
		DependenciesSection,
		IndexHealthSection,
		QueryConsoleSection,
		SeedReportSection,
		...pageShellComponents,
	},

	data() {
		return {
			loading: true,
			error: '',
			acting: null,
			...consoleState(),
			...paneState(),
		}
	},

	computed: {
		/**
		 * The jobs table columns; the row actions add the "Do" column.
		 *
		 * @spec exclude Client-side table layout.
		 * @return {Array<object>} The CnDataTable columns
		 */
		jobColumns() {
			return [
				{ key: 'action', label: t('openregister', 'Action') },
				{ key: 'state', label: t('openregister', 'State') },
				{ key: 'processed', label: t('openregister', 'Progress') },
				{ key: 'startedBy', label: t('openregister', 'Started by') },
				{ key: 'failure', label: t('openregister', 'Failure') },
			]
		},

		/**
		 * The notification outcome table columns.
		 *
		 * @spec exclude Client-side table layout.
		 * @return {Array<object>} The CnDataTable columns
		 */
		outcomeColumns() {
			return [
				{ key: 'status', label: t('openregister', 'Outcome') },
				{ key: 'count', label: t('openregister', 'Dispatches') },
			]
		},

		/**
		 * The erroring rules table columns.
		 *
		 * @spec exclude Client-side table layout.
		 * @return {Array<object>} The CnDataTable columns
		 */
		ruleColumns() {
			return [
				{
					key: 'ruleId',
					label: t('openregister', 'Rule'),
					cellClass: 'cn-cell--wrap',
				},
				{ key: 'schemaSlug', label: t('openregister', 'Schema') },
				{ key: 'lastError', label: t('openregister', 'Last error') },
				{ key: 'lastErrorAt', label: t('openregister', 'When') },
			]
		},

		/**
		 * The run history table columns.
		 *
		 * @spec exclude Client-side table layout.
		 * @return {Array<object>} The CnDataTable columns
		 */
		runColumns() {
			return [
				{
					key: 'name',
					label: t('openregister', 'Job'),
					cellClass: 'cn-cell--wrap',
				},
				{ key: 'started', label: t('openregister', 'Started') },
				{ key: 'duration', label: t('openregister', 'Took') },
				{ key: 'outcome', label: t('openregister', 'Outcome') },
				{ key: 'message', label: t('openregister', 'Reason') },
				{ key: 'actor', label: t('openregister', 'Started by') },
			]
		},

		/**
		 * The notification pane, when the console reported one.
		 *
		 * @return {object|null} The pane.
		 * @spec exclude UI plumbing, picks one pane out of the list the console returned
		 */
		notificationPane() {
			return this.panes.find((pane) => pane.id === 'notifications') || null
		},

		/**
		 * The dispatch outcomes, biggest first.
		 *
		 * @return {Array<object>} Outcome rows.
		 * @spec exclude UI plumbing, reshapes the pane's counts map into table rows
		 */
		notificationOutcomes() {
			const counts = (this.notificationPane || {}).counts || {}

			return Object.keys(counts)
				.map((status) => ({ status, count: counts[status] }))
				.sort((left, right) => right.count - left.count)
		},

		/**
		 * Where the flow workers' runs are listed.
		 *
		 * @return {string} The flow run list's URL.
		 * @spec exclude UI plumbing, builds a link
		 */
		flowRunsUrl() {
			return generateUrl('/apps/openregister/flow-runs')
		},

		/**
		 * The unobserved jobs, named rather than counted.
		 *
		 * @return {string} The job names.
		 * @spec exclude UI plumbing, joins the names the console already returned
		 */
		unobservedNames() {
			return this.unobserved.map((job) => job.name).join(', ')
		},

		/**
		 * The maintenance actions, with the words a reader sees.
		 *
		 * The slugs are the server's; the words are here, where they can be
		 * translated, and nowhere else.
		 *
		 * @return {Array<object>} The actions.
		 * @spec exclude UI plumbing, pairs the shipped slugs with their labels
		 */
		maintenanceActions() {
			return [
				[
					'search-index-rebuild',
					t('openregister', 'Rebuild the search index'),
				],
				[
					'cache-clear-and-warm',
					t('openregister', 'Clear and warm the cache'),
				],
				['consistency-check', t('openregister', 'Check the data')],
			].map(([slug, label]) => ({ slug, label }))
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		t,
		n,

		/**
		 * The failure and reason cells wrap anywhere instead of widening the table.
		 *
		 * @spec exclude Client-side table layout.
		 * @param {object} row The row
		 * @param {object} col The column
		 * @return {string} The cell class
		 */
		cellClass(row, col) {
			return ['failure', 'lastError', 'message'].includes(col.key)
				? 'failureCell cn-cell--wrap'
				: ''
		},

		/**
		 * The buttons a job row offers, in the order pause, resume, retry.
		 *
		 * @spec exclude Client-side menu composition.
		 * @param {object} job The bulk job
		 * @return {Array<object>} `{ id, label }` per action the job allows
		 */
		jobActions(job) {
			const labels = {
				pause: t('openregister', 'Pause'),
				resume: t('openregister', 'Resume'),
				retry: t('openregister', 'Retry'),
			}
			return Object.keys(labels)
				.filter((id) => job.actions && job.actions[id])
				.map((id) => ({ id, label: labels[id] }))
		},

		/**
		 * The words for a pane the backend names by id.
		 *
		 * The backend has no locale, so it returns ids and numbers and the
		 * words live here, where they can be translated.
		 *
		 * @param {string} id Pane id.
		 * @return {string} The label.
		 * @spec exclude UI plumbing, maps a pane id to its translated label
		 */
		paneLabel(id) {
			const labels = {
				jobs: t('openregister', 'Jobs'),
				notifications: t('openregister', 'Notifications'),
				'rule-runs': t('openregister', 'Rule runs'),
			}

			return labels[id] || id
		},

		/**
		 * What a pane wants the reader to do about it.
		 *
		 * @param {object} pane The pane.
		 * @return {string} The line under the number.
		 * @spec exclude UI plumbing, turns a pane's attention count into its line
		 */
		attentionLine(pane) {
			if (pane.attention > 0) {
				return n(
					'openregister',
					'%n needs a look.',
					'%n need a look.',
					pane.attention,
				)
			}

			return t('openregister', 'Nothing to act on.')
		},

		/**
		 * A failed job's reason, or a dash when it did not fail.
		 *
		 * @param {object} job The job row.
		 * @return {string} The reason.
		 * @spec exclude UI plumbing, reads the reason the job record already carries
		 */
		failureOf(job) {
			return (job.report || {}).fatal || '-'
		},

		/**
		 * Load the panes and the job rows.
		 *
		 * The console reads and the runs, maintenance and facts panes need
		 * nothing from each other, so they go out together instead of one
		 * wave after the other; each fills its part as it answers, and any
		 * failure shows the one error.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
		 */
		async load() {
			this.loading = true
			this.error = ''

			try {
				await this.loadAll()
			} catch {
				this.error = t(
					'openregister',
					'The console could not be read. Try again, or check the server log.',
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Fill the panes, the job rows and the rules holding an error from
		 * the console, jobs and rule-runs answers.
		 *
		 * @param {Array<object>} answers The console, jobs and rule-runs responses.
		 * @return {void}
		 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
		 */
		showConsole([console_, jobs, ruleRuns]) {
			this.showPanes(console_.data)
			this.showJobs(jobs.data, ruleRuns.data)
		},

		/**
		 * Fill the panes and their time window from the console answer.
		 *
		 * @param {object} console_ The console answer's data.
		 * @return {void}
		 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
		 */
		showPanes(console_) {
			this.panes = console_.panes || []
			this.windowHours = (console_.window || {}).hours || 24
		},

		/**
		 * Fill the job rows, the unobserved jobs and the rules holding an
		 * error from the jobs and rule-runs answers.
		 *
		 * @param {object} jobs The jobs answer's data.
		 * @param {object} ruleRuns The rule-runs answer's data.
		 * @return {void}
		 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
		 */
		showJobs(jobs, ruleRuns) {
			this.bulkJobs = jobs.results || []
			this.unobserved = jobs.unobserved || []
			this.flowRunJobs = (jobs.registered || []).filter((job) => job.recordedIn === 'flow-runs')
			this.rulesHoldingAnError = ruleRuns.holdingAnError || []
		},

		/**
		 * Read the console and load the panes together.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
		 */
		async loadAll() {
			await Promise.all([
				fetchConsole().then((answers) => this.showConsole(answers)),
				this.loadPanes(),
			])
		},

		/**
		 * Load the runs, maintenance and facts panes at once.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
		 */
		async loadPanes() {
			await Promise.all([
				this.loadRuns(),
				this.loadMaintenance(),
				this.loadFacts(),
			])
		},

		/**
		 * Run one verb on one job, then read the console again.
		 *
		 * The endpoint is the bulk job resource's own, so the refusal a
		 * caller sees here is the same one the resource gives anybody else.
		 *
		 * @param {object} job The job row.
		 * @param {string} verb One of pause, resume, retry.
		 * @return {Promise<void>}
		 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
		 */
		async act(job, verb) {
			await this.perform({ acting: job.id, field: 'error' }, async () => {
				await axios.post(
					generateUrl(
						`/apps/openregister/api/v1/bulk-jobs/${job.id}/${verb}`,
					),
				)
				await this.load()
			})
		},

		/**
		 * Run one console action: mark what is busy, clear the last error,
		 * and show the server's own words when it refuses.
		 *
		 * @param {{acting: string, field: string}} action What the busy marker
		 *   names while it runs, and the answer field the refusal is worded in.
		 * @param {function(): Promise<void>} work The request and what follows.
		 * @return {Promise<void>}
		 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
		 */
		async perform({ acting, field }, work) {
			this.acting = acting
			this.error = ''

			try {
				await work()
			} catch (exception) {
				this.error =
					(exception.response || {}).data?.[field]
					|| t('openregister', 'That did not go through.')
			} finally {
				this.acting = null
			}
		},

		/**
		 * The run history, under the filters the reader chose.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
		 */
		async loadRuns() {
			const query = new URLSearchParams({
				hours: String(this.runWindowHours),
				limit: '50',
			})

			if (this.runOutcome !== '') {
				query.set('outcome', this.runOutcome)
			}

			const answer = await axios.get(
				generateUrl(
					`/apps/openregister/api/v1/operations/runs?${query.toString()}`,
				),
			)

			this.runs = answer.data.results || []
		},

		/**
		 * Whether the instance is closed, and what readers are told.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/operations-console/spec.md#requirement-maintenance-mode-closes-the-instance-without-locking-administration-out-req-aoc-006
		 */
		async loadMaintenance() {
			const answer = await axios.get(
				generateUrl('/apps/openregister/api/v1/operations/maintenance'),
			)

			this.maintenance = answer.data || { holds: false, message: '' }
		},

		/**
		 * The version, build and licence a support call opens with.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/operations-console/spec.md#requirement-a-support-bundle-and-the-instances-own-facts-are-readable-req-aoc-007
		 */
		async loadFacts() {
			const answer = await axios.get(
				generateUrl('/apps/openregister/api/v1/operations/facts'),
			)

			this.facts = answer.data || {}
		},

		/**
		 * Start a job by hand.
		 *
		 * A refusal is shown as the server worded it, including the run that
		 * holds the job: replacing it with a generic sentence here would take
		 * away the one thing the reader can act on.
		 *
		 * @param {string} slug The job or maintenance action.
		 * @return {Promise<void>}
		 * @spec openspec/specs/operations-console/spec.md#requirement-a-run-is-started-again-from-the-console-once-req-aoc-002
		 */
		async runNow(slug) {
			await this.perform({ acting: slug, field: 'message' }, async () => {
				await axios.post(
					generateUrl('/apps/openregister/api/v1/operations/run-now'),
					{ job: slug },
				)
				await this.loadRuns()
			})
		},

		/**
		 * Close the instance, with the message readers are given.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/operations-console/spec.md#requirement-maintenance-mode-closes-the-instance-without-locking-administration-out-req-aoc-006
		 */
		async enterMaintenance() {
			await this.perform(
				{ acting: 'maintenance', field: 'message' },
				async () => {
					const answer = await axios.post(
						generateUrl(
							'/apps/openregister/api/v1/operations/maintenance',
						),
						{ message: this.maintenance.message || undefined },
					)
					this.maintenance = answer.data
				},
			)
		},

		/**
		 * Open the instance again.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/operations-console/spec.md#requirement-maintenance-mode-closes-the-instance-without-locking-administration-out-req-aoc-006
		 */
		async leaveMaintenance() {
			await this.perform(
				{ acting: 'maintenance', field: 'message' },
				async () => {
					const answer = await axios.delete(
						generateUrl(
							'/apps/openregister/api/v1/operations/maintenance',
						),
					)
					this.maintenance = answer.data
				},
			)
		},

		/**
		 * A run's start in the reader's locale, or the value as given when it is not a date.
		 *
		 * @param {string|null} value The start as the server wrote it.
		 * @return {string} The start.
		 * @spec exclude UI plumbing, renders a date
		 */
		momentOf(value) {
			const text = String(value ?? '')
			const parsed = new Date(text)
			return text === '' || Number.isNaN(parsed.getTime()) ? text : parsed.toLocaleString()
		},

		/**
		 * How long a run took, in words.
		 *
		 * @param {object} run The run row.
		 * @return {string} The duration.
		 * @spec exclude UI plumbing, renders a number of milliseconds
		 */
		durationOf(run) {
			if (run.durationMs === null || run.durationMs === undefined) {
				return t('openregister', 'Still running')
			}

			if (run.durationMs < 1000) {
				return `${run.durationMs} ms`
			}

			return `${Math.round(run.durationMs / 100) / 10} s`
		},

		/**
		 * The words for an outcome the backend names by id.
		 *
		 * @param {string} outcome The outcome id.
		 * @return {string} The words.
		 * @spec exclude UI plumbing, translates one of three known ids
		 */
		outcomeWords(outcome) {
			const words = {
				running: t('openregister', 'Still running'),
				completed: t('openregister', 'Completed'),
				failed: t('openregister', 'Failed'),
			}

			return words[outcome] || outcome
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/views.scss' as *;

@include view-container-3-subtitled;

.paneRow {
	display: flex;
	flex-wrap: wrap;
	gap: 16px;
	margin-top: 24px;
}

.paneCard {
	flex: 1 1 220px;
	padding: 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background-color: var(--color-main-background);
}

.paneCardAttention {
	border-color: var(--color-warning);
}

.paneCard h2 {
	margin: 0;
	font-size: 1rem;
}

.paneTotal {
	margin: 8px 0 0;
	font-size: 2rem;
	font-weight: bold;
}

.paneAttention {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.windowNote {
	margin-top: 8px;
	color: var(--color-text-maxcontrast);
}

.consoleSection {
	margin-top: 32px;
}

.consoleTable :deep(.failureCell) {
	max-width: 320px;
	overflow-wrap: anywhere;
}

.actionCell {
	display: flex;
	gap: 8px;
}

.unobservedNames {
	display: block;
	margin-top: 4px;
	color: var(--color-text-maxcontrast);
}

.runFilters {
	display: flex;
	flex-wrap: wrap;
	gap: 16px;
	margin-bottom: 12px;
}

.runFilter {
	display: flex;
	flex-direction: column;
	gap: 4px;
	color: var(--color-text-maxcontrast);
}

.maintenanceActions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin-top: 8px;
}

.factsLine {
	margin-top: 12px;
	color: var(--color-text-maxcontrast);
}
</style>
