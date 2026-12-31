<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  The run page: /apps/openregister/flow-runs/{uuid}.

  This address used to be a resolver that replaced itself with the flow
  editor. The editor's sidebar shows a run in a narrow column and does not
  mark the failed step, so a failure was hard to read. The run now has its
  own page: what happened, where it stopped, step by step, with the
  objects, tasks, context and log. "Show on the canvas" still opens the
  editor at /flows/{flowId}?run={uuid}, the replay the resolver led to.

  Retry and resume are offered in exactly the states the API accepts them:
  retry on a finished run, resume on a suspended one. The server still
  decides, and a refusal is shown in its own words.

  A run uuid that does not resolve says so here rather than bouncing to
  the dashboard: a stale link in a ticket is easier to diagnose at its own
  address.

  @spec openspec/specs/flow-and-run-detail-pages/spec.md

  @visual exclude the baseline is task 5.2 of flow-and-run-detail-pages, for
  the same reason as FlowOverview.vue: a design round runs Playwright once,
  after the styling settles.
-->
<template>
	<!-- eslint-disable vue/no-undef-components -- registered through pageShellComponents, which the rule cannot follow -->
	<NcAppContent>
		<div class="runPage">
			<NcLoadingIcon v-if="loading" :size="32" />

			<NcEmptyContent
				v-else-if="!run"
				:name="t('openregister', 'No such run')"
				:description="
					t(
						'openregister',
						'The run does not exist, or it is not yours to see. Deleting a flow deletes its runs.',
					)
				">
				<template #icon>
					<PlayCircleOutline :size="64" />
				</template>
			</NcEmptyContent>

			<template v-else>
				<nav
					class="runPage__crumbs"
					:aria-label="t('openregister', 'Breadcrumb')">
					<router-link to="/flows">
						{{ t('openregister', 'Flows') }}
					</router-link>
					<span aria-hidden="true"> / </span>
					<template v-if="run.flowId">
						<router-link :to="overviewRoute">
							{{ flowName }}
						</router-link>
						<span aria-hidden="true"> / </span>
					</template>
					<span aria-current="page">{{
						t('openregister', 'Run {id}', { id: shortUuid(run.uuid) })
					}}</span>
				</nav>

				<header class="runPage__header">
					<div class="runPage__title">
						<h1 data-testid="run-detail-title">
							{{
								t('openregister', 'Run of {flow}', {
									flow: flowName,
								})
							}}
						</h1>
						<div class="runPage__badges">
							<CnStatusBadge
								data-testid="run-detail-status"
								:label="statusLabel(shownStatus(run))"
								:variant="statusVariant(shownStatus(run))"
								size="small" />
							<CnStatusBadge
								v-if="versionLabel"
								:label="versionLabel"
								variant="info"
								size="small" />
							<CnStatusBadge
								v-if="versionLabel && versionRetired"
								data-testid="run-detail-version-retired"
								:label="statusLabel(versionRetired)"
								variant="warning"
								size="small" />
							<span class="runPage__muted">{{
								formatDateTime(run.created)
							}}</span>
						</div>
					</div>
					<div class="runPage__actions">
						<NcButton
							v-if="run.flowId"
							data-testid="run-detail-canvas"
							:to="canvasRoute">
							{{ t('openregister', 'Show on the canvas') }}
						</NcButton>
						<NcButton
							v-if="canResume"
							data-testid="run-detail-resume"
							:disabled="busy"
							@click="resume">
							{{ t('openregister', 'Resume') }}
						</NcButton>
						<NcButton
							v-if="canRetry"
							variant="primary"
							data-testid="run-detail-retry"
							:disabled="busy"
							@click="retry">
							{{ t('openregister', 'Retry') }}
						</NcButton>
					</div>
				</header>

				<NcNoteCard v-if="actionError" type="error">
					{{ actionError }}
				</NcNoteCard>

				<NcNoteCard
					v-if="failure"
					type="error"
					data-testid="run-detail-failure">
					<p class="runPage__alertTitle">
						{{ failure.title }}
					</p>
					<p v-if="failure.error" class="runPage__alertText">
						{{ failure.error }}
					</p>
				</NcNoteCard>

				<NcNoteCard
					v-if="consentWait"
					type="warning"
					data-testid="run-detail-consent-wait">
					<p class="runPage__alertTitle">
						{{ consentWait.title }}
					</p>
					<p v-if="consentWait.error" class="runPage__alertText">
						{{ consentWait.error }}
					</p>
				</NcNoteCard>

				<NcNoteCard
					v-if="isDryRun"
					type="info"
					data-testid="run-detail-dry-run">
					<p class="runPage__alertTitle">
						{{ t('openregister', 'Dry run: nothing was written') }}
					</p>
				</NcNoteCard>

				<section class="runCard" aria-labelledby="run-summary-heading">
					<div class="runCard__head">
						<h2 id="run-summary-heading">
							{{ t('openregister', 'About this run') }}
						</h2>
					</div>
					<dl class="runCard__body runFacts">
						<div>
							<dt>{{ t('openregister', 'Started') }}</dt>
							<dd>{{ formatDateTime(run.created) }}</dd>
						</div>
						<div v-if="finished && run.updated">
							<dt>{{ t('openregister', 'Ended') }}</dt>
							<dd>{{ formatDateTime(run.updated) }}</dd>
						</div>
						<div v-if="durationMs !== null">
							<dt>{{ t('openregister', 'Duration') }}</dt>
							<dd data-testid="run-detail-duration">
								{{ formatDuration(durationMs) }}
							</dd>
						</div>
						<div v-if="stepTimeMs !== null && stepTimeMs !== durationMs">
							<dt>{{ t('openregister', 'Time in steps') }}</dt>
							<dd data-testid="run-detail-step-time">
								{{ formatDuration(stepTimeMs) }}
							</dd>
						</div>
						<div v-if="outcomes">
							<dt>{{ t('openregister', 'Writes') }}</dt>
							<dd data-testid="run-detail-outcomes">
								{{ outcomeText(outcomes.total) }}
							</dd>
						</div>
						<div v-if="run.trigger">
							<dt>{{ t('openregister', 'How it started') }}</dt>
							<dd>{{ triggerLabel(run.trigger) }}</dd>
						</div>
						<div v-if="run.triggeredBy">
							<dt>{{ t('openregister', 'Started by') }}</dt>
							<dd>{{ run.triggeredBy }}</dd>
						</div>
						<div v-if="run.runAs">
							<dt>{{ t('openregister', 'Ran as') }}</dt>
							<dd>{{ run.runAs }}</dd>
						</div>
						<div v-if="run.subjectUuid">
							<dt>{{ t('openregister', 'About') }}</dt>
							<dd class="mono">
								{{ run.subjectUuid }}
							</dd>
						</div>
						<div v-if="run.parentRunUuid">
							<dt>{{ t('openregister', 'Part of run') }}</dt>
							<dd data-testid="run-detail-parent">
								<router-link
									:to="{
										name: 'flow-run-detail',
										params: { uuid: String(run.parentRunUuid) },
									}">
									{{
										parentFlowName
											? t('openregister', 'Run of {flow}', {
													flow: parentFlowName,
												})
											: shortUuid(run.parentRunUuid)
									}}
								</router-link>
							</dd>
						</div>
						<div v-if="run.resumeAt">
							<dt>{{ t('openregister', 'Wakes up at') }}</dt>
							<dd>{{ formatDateTime(run.resumeAt) }}</dd>
						</div>
						<div v-if="run.correlationKey">
							<dt>{{ t('openregister', 'Correlation key') }}</dt>
							<dd class="mono">
								{{ run.correlationKey }}
							</dd>
						</div>
					</dl>
				</section>

				<section class="runCard">
					<div
						class="runTabs"
						role="tablist"
						:aria-label="t('openregister', 'Run details')">
						<button
							v-for="tab in tabs"
							:id="'run-tab-' + tab.id"
							:key="tab.id"
							type="button"
							role="tab"
							class="runTabs__tab"
							:aria-selected="activeTab === tab.id ? 'true' : 'false'"
							:aria-controls="'run-panel-' + tab.id"
							:tabindex="activeTab === tab.id ? 0 : -1"
							:data-testid="'run-tab-' + tab.id"
							@click="activeTab = tab.id"
							@keydown.right.prevent="moveTab(1)"
							@keydown.left.prevent="moveTab(-1)">
							{{ tab.label }}
						</button>
					</div>

					<div
						:id="'run-panel-' + activeTab"
						role="tabpanel"
						:aria-labelledby="'run-tab-' + activeTab"
						class="runPanel">
						<ol
							v-if="activeTab === 'steps'"
							class="runSteps"
							data-testid="run-detail-steps">
							<li
								v-if="steps.length === 0"
								class="runSteps__row runSteps__row--empty">
								{{
									t('openregister', 'This run recorded no steps.')
								}}
							</li>
							<li
								v-for="step in steps"
								:key="step.nodeId"
								class="runSteps__row"
								:class="{
									'runSteps__row--failed':
										step.status === 'failed',
									'runSteps__row--skipped': !step.reached,
								}">
								<span
									class="runSteps__dot"
									:class="'runSteps__dot--' + dotKind(step)"
									aria-hidden="true">
									{{ dotSymbol(step) }}
								</span>
								<div class="runSteps__main">
									<div>
										<strong>{{ step.label }}</strong>
										<CnStatusBadge
											v-if="
												step.reached
												&& step.status
												&& step.status !== 'completed'
											"
											class="runSteps__badge"
											:label="statusLabel(step.status)"
											:variant="statusVariant(step.status)"
											size="small" />
										<div class="runSteps__meta">
											<template v-if="!step.reached">
												{{
													t('openregister', 'Not reached')
												}}
											</template>
											<template v-else>
												<span v-if="step.itemsIn !== null">{{
													t(
														'openregister',
														'Items in: {count}',
														{ count: step.itemsIn },
													)
												}}</span>
												<span
													v-if="step.itemsOut !== null"
													>{{
														t(
															'openregister',
															'Items out: {count}',
															{ count: step.itemsOut },
														)
													}}</span
												>
												<a
													v-if="
														isSubFlowStep(step)
														&& childRuns.length > 0
													"
													href="#run-children-heading"
													data-testid="run-step-children"
													>{{
														t(
															'openregister',
															'Runs it started',
														)
													}}
													({{ childRuns.length }})</a
												>
												<span
													v-if="
														outcomes
														&& outcomes.steps[
															step.nodeId
														]
													"
													data-testid="run-step-outcomes"
													>{{
														outcomeText(
															outcomes.steps[
																step.nodeId
															],
														)
													}}</span
												>
												<span v-if="step.times > 1">{{
													t(
														'openregister',
														'Times run: {count}',
														{ count: step.times },
													)
												}}</span>
											</template>
										</div>
									</div>
									<details
										v-if="subStepsOf(step).substeps.length > 0"
										class="runSteps__more"
										data-testid="run-step-substeps"
										:open="subStepsOf(step).failed">
										<summary>
											{{
												t(
													'openregister',
													'Sub-steps: {count}',
													{
														count: subStepsOf(step)
															.substeps.length,
													},
												)
											}}
										</summary>
										<FlowRunSubSteps
											:substeps="subStepsOf(step).substeps"
											:omitted="subStepsOf(step).omitted" />
									</details>
									<div
										v-if="step.status === 'failed'"
										class="runSteps__io">
										<div v-if="step.input">
											<p class="runSteps__term">
												{{ t('openregister', 'Input') }}
											</p>
											<pre>{{ pretty(step.input) }}</pre>
										</div>
										<div>
											<p class="runSteps__term">
												{{ t('openregister', 'Error') }}
											</p>
											<pre>{{ step.error }}</pre>
										</div>
									</div>
									<details
										v-else-if="
											step.input || step.output || step.error
										"
										class="runSteps__more">
										<summary>
											{{
												t(
													'openregister',
													'Show input and output',
												)
											}}
										</summary>
										<div class="runSteps__io">
											<div v-if="step.input">
												<p class="runSteps__term">
													{{ t('openregister', 'Input') }}
												</p>
												<pre>{{ pretty(step.input) }}</pre>
											</div>
											<div v-if="step.output">
												<p class="runSteps__term">
													{{ t('openregister', 'Output') }}
												</p>
												<pre>{{ pretty(step.output) }}</pre>
											</div>
											<div v-if="step.error">
												<p class="runSteps__term">
													{{ t('openregister', 'Note') }}
												</p>
												<pre>{{ step.error }}</pre>
											</div>
										</div>
									</details>
								</div>
								<span class="runSteps__duration">{{
									formatDuration(step.durationMs)
								}}</span>
							</li>
						</ol>

						<div
							v-else-if="activeTab === 'objects'"
							class="runCard__body">
							<p v-if="subjects.length === 0" class="runPage__muted">
								{{
									t(
										'openregister',
										'This run is not about a particular object.',
									)
								}}
							</p>
							<ul v-else class="runList">
								<li
									v-for="subject in subjects"
									:key="subject.key + subject.uuid">
									<span class="runPage__muted">{{
										subject.where
									}}</span>
									<span class="mono">{{ subject.uuid }}</span>
								</li>
							</ul>
						</div>

						<div v-else-if="activeTab === 'tasks'" class="runCard__body">
							<p v-if="tasks.length === 0" class="runPage__muted">
								{{ t('openregister', 'This run raised no tasks.') }}
							</p>
							<ul v-else class="runList">
								<li v-for="task in tasks" :key="task.uuid">
									<router-link
										:to="{
											name: 'flow-task-detail',
											params: { uuid: String(task.uuid) },
										}">
										{{ task.title || task.uuid }}
									</router-link>
									<span class="runPage__muted">{{
										task.state
									}}</span>
									<span
										v-if="task.assignee"
										class="runPage__muted"
										>{{ task.assignee }}</span
									>
								</li>
							</ul>
						</div>

						<FlowRunItems
							v-else-if="activeTab === 'items'"
							:key="run.uuid"
							class="runCard__body"
							:run="run" />

						<div
							v-else-if="activeTab === 'context'"
							class="runCard__body">
							<pre>{{ pretty(run.context) }}</pre>
						</div>

						<div v-else class="runCard__body">
							<pre>{{ pretty(run.log) }}</pre>
						</div>
					</div>
				</section>

				<section
					v-if="childRuns.length > 0"
					class="runCard"
					aria-labelledby="run-children-heading"
					data-testid="run-detail-children">
					<div class="runCard__head">
						<h2 id="run-children-heading">
							{{ t('openregister', 'Runs it started') }}
						</h2>
					</div>
					<div class="runCard__body">
						<ul class="runList">
							<li v-for="child in childRuns" :key="child.uuid">
								<router-link
									:to="{
										name: 'flow-run-detail',
										params: { uuid: String(child.uuid) },
									}">
									{{
										t('openregister', 'Run of {flow}', {
											flow: childFlowName(child),
										})
									}}
								</router-link>
								<CnStatusBadge
									:label="statusLabel(shownStatus(child))"
									:variant="statusVariant(shownStatus(child))"
									size="small" />
								<span class="runPage__muted">{{
									formatDateTime(child.created)
								}}</span>
							</li>
						</ul>
					</div>
				</section>

				<section class="runCard" aria-labelledby="run-changed-heading">
					<div class="runCard__head">
						<h2 id="run-changed-heading">
							{{ t('openregister', 'Changed by this run') }}
						</h2>
					</div>
					<div class="runCard__body">
						<p
							v-if="changedCount === 0 && touched.read.length === 0"
							class="runPage__muted">
							{{ t('openregister', 'This run changed no objects.') }}
						</p>
						<div
							v-for="group in touched.changed"
							v-else
							:key="group.node"
							class="runChanged">
							<h3>{{ stepNameFor(group.node) }}</h3>
							<ul class="runList">
								<li
									v-for="object in group.objects"
									:key="object.auditUuid || object.objectUuid">
									<span>{{ object.action }}</span>
									<span
										class="runPage__muted"
										data-testid="run-changed-place"
										>{{ placeOf(object) }}</span
									>
									<router-link
										v-if="objectRoute(object)"
										:class="{
											mono: !objectTitles[object.objectUuid],
										}"
										:to="objectRoute(object)">
										{{
											objectTitles[object.objectUuid]
											|| object.objectUuid
										}}
									</router-link>
									<span v-else class="mono">{{
										object.objectUuid
									}}</span>
								</li>
							</ul>
						</div>
						<details
							v-if="touched.read.length > 0"
							class="runChanged"
							data-testid="run-read-objects">
							<summary>
								{{
									t('openregister', 'Read, not changed: {count}', {
										count: touched.read.length,
									})
								}}
							</summary>
							<ul class="runList">
								<li
									v-for="object in touched.read"
									:key="object.auditUuid || object.objectUuid">
									<span class="runPage__muted">{{
										placeOf(object)
									}}</span>
									<router-link
										v-if="objectRoute(object)"
										class="mono"
										:to="objectRoute(object)">
										{{ object.objectUuid }}
									</router-link>
									<span v-else class="mono">{{
										object.objectUuid
									}}</span>
								</li>
							</ul>
						</details>
					</div>
				</section>
			</template>
		</div>
	</NcAppContent>
</template>

<script>
import { CnStatusBadge } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import PlayCircleOutline from 'vue-material-design-icons/PlayCircleOutline.vue'
import FlowRunItems from './FlowRunItems.vue'
import FlowRunSubSteps from './FlowRunSubSteps.vue'
import { objectName } from '../../modals/object/objectName.js'
import { pageShellComponents } from '../pageShell.js'
import {
	catalogNames,
	failedStep,
	nodeLabel,
	orderedNodes,
	placeLabel,
	RUN_FAILED_STATUSES,
	RUN_TERMINAL_STATUSES,
	runDuration,
	runStepTime,
	runWriteOutcomes,
	shortUuid,
	splitReads,
	stepRows,
} from './flowDetail.js'
import {
	flowPageHelpers,
	flowVersionLabel,
	flowVersionRetiredStatus,
} from './flowPageHelpers.js'
import { flowPageMethods } from './flowPageMethods.js'
import { anySubStepFailed, subStepsByNode } from './flowRunSubSteps.js'

/**
 * The empty state of what the run page reads beside the run itself: the runs
 * it started, the flow names, and the names and titles of its objects.
 *
 * @return {object} The data fields.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
function relatedState() {
	return {
		childRuns: [],
		flowNames: {},
		parentFlowName: '',
		placeNames: { registers: {}, schemas: {} },
		objectTitles: {},
	}
}

/**
 * The most changed objects whose titles the run page reads.
 */
const OBJECT_TITLE_LIMIT = 25

/**
 * The failure alert's title for the step a run stopped at: with its position
 * when the flow still has the step.
 *
 * @param {{position: number|null, label: string}} step The failed step
 * @return {string} The title
 */
function stoppedAtTitle(step) {
	if (step.position === null) {
		return t('openregister', 'Stopped at {step}', { step: step.label })
	}
	return t('openregister', 'Stopped at step {position}, {step}', {
		position: step.position,
		step: step.label,
	})
}

/**
 * The failure alert for a run whose log names no failed step: shown when the
 * run failed or carries an error.
 *
 * @param {object} run The run
 * @return {{title: string, error: string}|null} The alert, or null
 */
function failedRunAlert(run) {
	// A run parked for consent carries who it waits on as its error; it has not failed.
	if (run.status === 'awaiting_consent') {
		return null
	}
	if (!RUN_FAILED_STATUSES.includes(run.status) && !run.error) {
		return null
	}
	return {
		title: t('openregister', 'This run failed'),
		error: run.error || '',
	}
}

export default {
	name: 'FlowRunDetail',

	components: {
		CnStatusBadge,
		FlowRunItems,
		FlowRunSubSteps,
		...pageShellComponents,
		PlayCircleOutline,
	},

	props: {
		/**
		 * The run uuid, from the route.
		 */
		uuid: {
			type: String,
			required: true,
		},
	},

	data() {
		return {
			loading: true,
			busy: false,
			run: null,
			flow: null,
			versions: [],
			names: {},
			changed: [],
			tasks: [],
			...relatedState(),
			activeTab: 'steps',
			actionError: '',
		}
	},

	computed: {
		/**
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		ordered() {
			return orderedNodes(this.flow?.nodes, this.flow?.edges)
		},

		/**
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		steps() {
			return stepRows(this.run, { ordered: this.ordered, names: this.names })
		},

		/**
		 * @spec openspec/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
		 */
		subSteps() {
			return subStepsByNode(this.run)
		},

		/**
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		flowName() {
			return this.flow?.name || shortUuid(this.run?.flowId)
		},

		/**
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		overviewRoute() {
			return {
				name: 'flow-overview',
				params: { id: String(this.run?.flowId) },
			}
		},

		/**
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-run-actions-follow-what-the-api-accepts
		 */
		canvasRoute() {
			return { path: `/flows/${this.run?.flowId}`, query: { run: this.uuid } }
		},

		/**
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		finished() {
			return RUN_TERMINAL_STATUSES.includes(this.run?.status)
		},

		/**
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-run-actions-follow-what-the-api-accepts
		 */
		canRetry() {
			return this.finished
		},

		/**
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-run-actions-follow-what-the-api-accepts
		 */
		canResume() {
			return this.run?.status === 'suspended'
		},

		/**
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		durationMs() {
			return runDuration(this.run)
		},

		/**
		 * The summed step durations, shown beside the wall-clock duration
		 * when the two differ.
		 *
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {number|null} Milliseconds, or null.
		 */
		stepTimeMs() {
			return runStepTime(this.run)
		},

		/**
		 * What the run's write steps did, in total and per step.
		 *
		 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-run-outcome-summary/spec.md#requirement-a-run-rolls-up-the-outcomes-of-its-steps-req-fesr-020
		 * @return {object|null} The outcomes, or null when nothing was written through a write step.
		 */
		outcomes() {
			return runWriteOutcomes(this.run)
		},

		/**
		 * The browser title: "Run of <flow> - Register".
		 *
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {string} The title, or "" while no run is shown.
		 */
		documentTitle() {
			if (!this.run) {
				return ''
			}
			return `${t('openregister', 'Run of {flow}', { flow: this.flowName })} - ${t('openregister', 'Register')}`
		},

		/**
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		versionLabel() {
			return flowVersionLabel(this.versions, this.run?.flowVersion)
		},

		/**
		 * The status of the run's pinned version when it no longer backs new
		 * runs (deprecated, or a draft's test run); "" when it is published.
		 *
		 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-the-editor-states-which-version-it-is-showing-and-why-it-is-read-only
		 */
		versionRetired() {
			return flowVersionRetiredStatus(this.versions, this.run?.flowVersion)
		},

		/**
		 * The failure alert: the step a failed run stopped at, or the run's
		 * own error when its log names no failed step.
		 *
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {{title: string, error: string}|null} The alert, or null.
		 */
		failure() {
			if (!this.run) {
				return null
			}
			const step = failedStep(this.run, {
				ordered: this.ordered,
				names: this.names,
			})
			if (step) {
				return { title: stoppedAtTitle(step), error: step.error }
			}
			return failedRunAlert(this.run)
		},

		/**
		 * Whether the run was a dry run, so the page says nothing was written.
		 *
		 * @spec openspec/changes/flow-pages-dry-run-and-identity/specs/flow-and-run-detail-pages/spec.md
		 * @return {boolean} True for a run whose `mode` is `dry-run`.
		 */
		isDryRun() {
			return this.run?.mode === 'dry-run'
		},

		/**
		 * The waiting alert of a run parked for consent: who it waits on, read
		 * from the run, never labelled as a failure.
		 *
		 * @spec openspec/specs/delegation-grants/spec.md#requirement-work-blocked-on-consent-must-park-in-a-distinct-state
		 * @return {{title: string, error: string}|null} The alert, or null.
		 */
		consentWait() {
			if (this.run?.status !== 'awaiting_consent') {
				return null
			}
			return {
				title: t('openregister', 'Waiting for consent'),
				error: this.run.error || '',
			}
		},

		/**
		 * The objects the run is about: its trigger subject and any subjects
		 * it declared by role.
		 *
		 * @return {Array<{key: string, uuid: string, where: string}>} The subjects.
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		subjects() {
			const rows = []
			const seen = new Set()
			const add = (key, { uuid, register, schema }) => {
				if (!uuid || seen.has(uuid)) {
					return
				}
				seen.add(uuid)
				rows.push({
					key,
					uuid,
					where: this.subjectPlace(key, { register, schema }),
				})
			}
			add('subject', {
				uuid: this.run?.subjectUuid,
				register: this.run?.subjectRegister,
				schema: this.run?.subjectSchema,
			})
			for (const [role, subject] of Object.entries(this.run?.subjects || {})) {
				add(role, subject || {})
			}
			return rows
		},

		/**
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		touched() {
			return splitReads(this.changed)
		},

		/**
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		changedCount() {
			return this.touched.changed.reduce(
				(sum, group) => sum + (group.objects?.length || 0),
				0,
			)
		},

		/**
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		tabs() {
			return [
				{ id: 'steps', label: t('openregister', 'Steps') },
				{ id: 'objects', label: t('openregister', 'Objects') },
				{ id: 'tasks', label: t('openregister', 'Tasks') },
				{ id: 'items', label: t('openregister', 'Items') },
				{ id: 'context', label: t('openregister', 'Context') },
				{ id: 'log', label: t('openregister', 'Raw log') },
			]
		},
	},

	watch: {
		// A link between two runs reuses this component rather than
		// remounting it, so loading only in `created` would leave the second
		// link showing the first run.
		uuid: {
			handler: 'load',
			immediate: true,
		},

		/**
		 * Put the run's title on the browser tab once the run is shown.
		 *
		 * @param {string} title The title, or "" while no run is shown.
		 * @return {void}
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		documentTitle(title) {
			if (title) {
				document.title = title
			}
		},
	},

	methods: {
		...flowPageMethods,
		...flowPageHelpers,

		/**
		 * Outcome rows as one line: "Created 0, Updated 0, Unchanged 1, Failed 0".
		 *
		 * @param {Array<{label: string, count: number}>} rows The outcome rows.
		 * @return {string} The line.
		 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-run-outcome-summary/spec.md#requirement-a-run-rolls-up-the-outcomes-of-its-steps-req-fesr-020
		 */
		outcomeText(rows) {
			return rows.map((row) => `${row.label} ${row.count}`).join(', ')
		},

		/**
		 * The sub-steps a step recorded, and whether one of them failed.
		 *
		 * @param {object} step The step row.
		 * @return {{substeps: Array<object>, omitted: object|null, failed: boolean}} The sub-steps.
		 * @spec openspec/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
		 */
		subStepsOf(step) {
			const recorded = this.subSteps.get(step.nodeId) ?? {
				substeps: [],
				omitted: null,
			}
			return {
				...recorded,
				failed:
					anySubStepFailed(recorded.substeps)
					|| (recorded.omitted?.failed ?? 0) > 0,
			}
		},

		/**
		 * Read the run, then its flow, version names, objects and tasks.
		 *
		 * Only the run is required. The rest fill panels; a panel that cannot
		 * load stays empty rather than hiding the run.
		 *
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {Promise<void>}
		 */
		async load() {
			this.loading = true
			this.actionError = ''
			this.activeTab = 'steps'
			if (!(await this.readRun())) {
				return
			}
			this.showRunPanels(await this.fetchRunPanels(this.run?.flowId))
			await Promise.all([
				this.readRelatedRuns(),
				this.readPlaceNames(),
				this.readObjectTitles(),
			])
			this.loading = false
		},

		/**
		 * Read the run itself; a run that cannot be read leaves none and ends
		 * the loading.
		 *
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {Promise<boolean>} Whether the run answered
		 */
		async readRun() {
			try {
				const response = await axios.get(
					generateUrl(`/apps/openregister/api/v1/flow-runs/${this.uuid}`),
				)
				this.run = response?.data || null
				return true
			} catch {
				// 404 for a run that is gone, 401 without a session; both mean
				// the same thing to the person holding the link.
				this.run = null
				this.loading = false
				return false
			}
		},

		/**
		 * Ask for the run's panels at once: its flow and versions (only with a
		 * flow), the node catalog, the objects it changed and its tasks.
		 *
		 * @param {string|undefined} flowId The run's flow, if any
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {Promise<Array>} flow, versions, catalog, objects and tasks; null where unreadable
		 */
		fetchRunPanels(flowId) {
			return Promise.all([
				...this.fetchFlowPanels(flowId),
				this.quietGet('/apps/openregister/api/v1/flow/node-catalog'),
				this.quietGet(
					`/apps/openregister/api/v1/flow-runs/${this.uuid}/objects`,
				),
				this.quietGet('/apps/openregister/api/v1/flow-tasks', {
					runUuid: this.uuid,
					scope: 'all',
				}),
			])
		},

		/**
		 * Ask for the run's flow and its versions; nothing to ask without a flow.
		 *
		 * @param {string|undefined} flowId The run's flow, if any
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {Array} The flow and versions requests, or two nulls
		 */
		fetchFlowPanels(flowId) {
			if (!flowId) {
				return [null, null]
			}
			return [
				this.quietGet(`/apps/openregister/api/v1/flows/${flowId}`),
				this.quietGet(`/apps/openregister/api/v1/flows/${flowId}/versions`),
			]
		},

		/**
		 * Fill the panels from what the run's requests answered; the task list
		 * keeps only this run's tasks.
		 *
		 * @param {Array} panels flow, versions, catalog, objects and tasks
		 * @param {*} panels."0" Element of the destructured array.
		 * @param {*} panels."1" Element of the destructured array.
		 * @param {*} panels."2" Element of the destructured array.
		 * @param {*} panels."3" Element of the destructured array.
		 * @param {*} panels."4" Element of the destructured array.
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {void}
		 */
		showRunPanels([flow, versions, catalog, objects, tasks]) {
			this.flow = flow
			this.versions = versions?.results || []
			this.names = catalogNames(catalog?.results)
			this.changed = objects?.nodes || []
			this.tasks = (tasks?.results || []).filter(
				(task) => String(task?.runUuid || '') === String(this.uuid),
			)
		},

		/**
		 * Read the runs this run started and the flow of the run that started
		 * it, with the flow names to show them by. A read that fails leaves
		 * the list empty and the parent shown by its short uuid.
		 *
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {Promise<void>}
		 */
		async readRelatedRuns() {
			const [children, parent] = await Promise.all([
				this.quietGet('/apps/openregister/api/v1/flow-runs', {
					parentRunUuid: this.uuid,
					limit: 200,
				}),
				this.readParentRun(),
			])
			this.childRuns = (children?.results || []).filter(
				(child) => String(child?.parentRunUuid || '') === String(this.uuid),
			)
			const flowIds = this.childRuns.map((child) => child.flowId)
			const names = await this.readFlowNames([...flowIds, parent?.flowId])
			this.flowNames = names
			this.parentFlowName = names[parent?.flowId] || ''
		},

		/**
		 * The run that started this one, or null for a run nothing started.
		 *
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {Promise<object|null>} The parent run.
		 */
		readParentRun() {
			if (!this.run?.parentRunUuid) {
				return Promise.resolve(null)
			}
			return this.quietGet(
				`/apps/openregister/api/v1/flow-runs/${this.run.parentRunUuid}`,
			)
		},

		/**
		 * The names of these flows, reading each one this page does not know yet.
		 *
		 * @param {Array<string|undefined>} flowIds The flows.
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {Promise<{[key: string]: string}>} Flow id to name.
		 */
		async readFlowNames(flowIds) {
			const names = { ...this.flowNames }
			if (this.flow?.name) {
				names[this.run?.flowId] = this.flow.name
			}
			const unknown = [...new Set(flowIds.filter(Boolean))].filter(
				(flowId) => !names[flowId],
			)
			await Promise.all(
				unknown.map(async (flowId) => {
					const flow = await this.quietGet(
						`/apps/openregister/api/v1/flows/${flowId}`,
					)
					names[flowId] = flow?.name || ''
				}),
			)
			return names
		},

		/**
		 * Read the names of the registers and schemas the run's objects and
		 * subjects live in, so they show as "Clients › Person" rather than
		 * "37 › 529". A name that cannot be read keeps its id.
		 *
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {Promise<void>}
		 */
		async readPlaceNames() {
			const rows = this.placeRows()
			const ids = (key) => [
				...new Set(
					rows
						.map((row) => row?.[key])
						.filter((id) => id !== undefined && id !== null && id !== '')
						.map(String),
				),
			]
			const read = async (path, list) => {
				const names = {}
				await Promise.all(
					list.map(async (id) => {
						const answer = await this.quietGet(
							`/apps/openregister/api/${path}/${encodeURIComponent(id)}`,
						)
						const name = answer?.title || answer?.name
						if (name) {
							names[id] = name
						}
					}),
				)
				return names
			}
			const [registers, schemas] = await Promise.all([
				read('registers', ids('register')),
				read('schemas', ids('schema')),
			])
			this.placeNames = { registers, schemas }
		},

		/**
		 * Read the titles of the objects the run changed, so each row reads by
		 * its title rather than its uuid. Deleted objects are not read, and
		 * at most OBJECT_TITLE_LIMIT objects are, so a large sync does not
		 * fire hundreds of requests; the rest keep their uuid. An object the
		 * viewer may not read keeps its uuid too.
		 *
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {Promise<void>}
		 */
		async readObjectTitles() {
			const seen = new Set()
			const wanted = splitReads(this.changed)
				.changed.flatMap((group) => group.objects)
				.filter((object) => {
					const route = this.objectRoute(object)
					if (
						!route
						|| object.action === 'delete'
						|| seen.has(object.objectUuid)
					) {
						return false
					}
					seen.add(object.objectUuid)
					return true
				})
				.slice(0, OBJECT_TITLE_LIMIT)
			const titles = {}
			await Promise.all(
				wanted.map(async (object) => {
					const answer = await this.quietGet(
						`/apps/openregister/api/objects/${encodeURIComponent(object.register)}/${encodeURIComponent(object.schema)}/${encodeURIComponent(object.objectUuid)}`,
					)
					const title = answer ? objectName(answer) : null
					if (title && String(title) !== String(object.objectUuid)) {
						titles[object.objectUuid] = String(title)
					}
				}),
			)
			this.objectTitles = titles
		},

		/**
		 * The rows that name a register and schema: the changed objects, the
		 * trigger subject and the subjects by role.
		 *
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 * @return {Array<object>} The rows.
		 */
		placeRows() {
			return [
				...this.changed.flatMap((group) => group?.objects || []),
				{
					register: this.run?.subjectRegister,
					schema: this.run?.subjectSchema,
				},
				...Object.values(this.run?.subjects || {}),
			]
		},

		/**
		 * Where a subject lives, or its role when the run did not say.
		 *
		 * @param {string} key The subject's role.
		 * @param {{register: (string|number), schema: (string|number)}} place Its register and schema.
		 * @return {string} The place or the role.
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		subjectPlace(key, place) {
			return place.register && place.schema
				? placeLabel(place, this.placeNames)
				: key
		},

		/**
		 * Where an object lives, by register and schema name.
		 *
		 * @param {object} object The object row.
		 * @return {string} The place.
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		placeOf(object) {
			return placeLabel(object, this.placeNames)
		},

		/**
		 * The object's detail page, when the row names its register, schema and uuid.
		 *
		 * @param {object} object The object row.
		 * @return {object|null} A router location, or null.
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		objectRoute(object) {
			if (!object?.register || !object?.schema || !object?.objectUuid) {
				return null
			}
			return {
				name: 'objectDetail',
				params: {
					register: String(object.register),
					schema: String(object.schema),
					id: String(object.objectUuid),
				},
			}
		},

		/**
		 * Whether a step is a "Run a flow" step, which starts other runs.
		 *
		 * @param {{nodeId: string}} step The step row.
		 * @return {boolean} True for a sub-flow node.
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		isSubFlowStep(step) {
			const node = (this.flow?.nodes || []).find(
				(candidate) => candidate?.id === step?.nodeId,
			)
			return node?.type === 'openregister.sub-flow'
		},

		/**
		 * The name of a child run's flow, or its short id when unknown.
		 *
		 * @param {object} child The child run row.
		 * @return {string} The flow's name.
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		childFlowName(child) {
			return this.flowNames[child?.flowId] || shortUuid(child?.flowId)
		},

		/**
		 * Start the run again from the beginning and open the new run.
		 *
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-run-actions-follow-what-the-api-accepts
		 * @return {Promise<void>}
		 */
		async retry() {
			await this.act(async () => {
				const response = await axios.post(
					generateUrl(
						`/apps/openregister/api/v1/flow-runs/${this.uuid}/retry`,
					),
					{},
				)
				const next = response?.data?.uuid
				if (next) {
					this.$router.push({
						name: 'flow-run-detail',
						params: { uuid: String(next) },
					})
				}
			})
		},

		/**
		 * Wake a suspended run, then read it again.
		 *
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-run-actions-follow-what-the-api-accepts
		 * @return {Promise<void>}
		 */
		async resume() {
			await this.act(async () => {
				await axios.post(
					generateUrl(
						`/apps/openregister/api/v1/flow-runs/${this.uuid}/resume`,
					),
					{},
				)
				await this.load()
			})
		},

		/**
		 * Move the selected tab with the arrow keys, wrapping at the ends.
		 *
		 * @param {number} step 1 for the next tab, -1 for the previous.
		 * @return {void}
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		moveTab(step) {
			const ids = this.tabs.map((tab) => tab.id)
			const index =
				(ids.indexOf(this.activeTab) + step + ids.length) % ids.length
			this.activeTab = ids[index]
			this.$nextTick(() =>
				document.getElementById('run-tab-' + this.activeTab)?.focus(),
			)
		},

		/**
		 * The name of the step that touched an object, for the changed list.
		 *
		 * @param {string} nodeId The node id.
		 * @return {string} The step label.
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		stepNameFor(nodeId) {
			const node = this.ordered.find(
				(candidate) => candidate.id === nodeId,
			) || { id: nodeId }
			return nodeLabel(node, this.names)
		},

		/**
		 * @param {object} step A step row.
		 * @return {string} ok, failed, waiting or skipped.
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		dotKind(step) {
			if (!step.reached) {
				return 'skipped'
			}
			if (step.status === 'failed') {
				return 'failed'
			}
			if (step.status === 'completed') {
				return 'ok'
			}
			return 'waiting'
		},

		/**
		 * @param {object} step A step row.
		 * @return {string} The symbol inside the step's dot.
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		dotSymbol(step) {
			return { ok: '✓', failed: '!', waiting: '…', skipped: '·' }[
				this.dotKind(step)
			]
		},

		/**
		 * @param {unknown} value Anything JSON can hold.
		 * @return {string} Indented JSON.
		 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
		 */
		pretty(value) {
			try {
				return JSON.stringify(value ?? null, null, 2)
			} catch {
				return String(value)
			}
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/views.scss' as *;
@use './flowPage.scss' as page;

@include page.flow-page('runPage');
@include page.flow-card('runCard');

.runPage__crumbs,
.runPage__muted {
	color: var(--color-text-maxcontrast);
}

.runPage__badges,
.runPage__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: center;
}

.runPage__alertTitle {
	margin: 0 0 4px;
	font-weight: 600;
}

.runPage__alertText {
	margin: 0;
	overflow-wrap: anywhere;
}

.runFacts {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
	gap: 16px 24px;
}

.runFacts dt,
.runSteps__term {
	margin: 0 0 4px;
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.runFacts dd {
	margin: 0;
	overflow-wrap: anywhere;
}

.runTabs {
	display: flex;
	flex-wrap: wrap;
	gap: 4px;
	padding: 0 12px;
	border-bottom: 1px solid var(--color-border);
}

.runTabs__tab {
	min-height: var(--default-clickable-area, 44px);
	margin: 0;
	padding: 0 16px;
	border: 0;
	border-bottom: 3px solid transparent;
	border-radius: 0;
	background: none;
	color: var(--color-text-maxcontrast);
	font-weight: 500;
	cursor: pointer;
}

.runTabs__tab[aria-selected='true'] {
	border-bottom-color: var(--color-primary-element);
	color: var(--color-main-text);
}

.runSteps {
	margin: 0;
	padding: 0;
	list-style: none;
}

.runSteps__row {
	display: grid;
	grid-template-columns: 28px minmax(0, 1fr) auto;
	gap: 14px;
	align-items: start;
	padding: 14px 20px;
	border-bottom: 1px solid var(--color-border);
}

.runSteps__row:last-child {
	border-bottom: 0;
}

.runSteps__row--empty {
	display: block;
	color: var(--color-text-maxcontrast);
}

.runSteps__row--failed {
	background: var(--color-error-hover, var(--color-background-hover));
}

.runSteps__row--skipped {
	color: var(--color-text-maxcontrast);
}

.runSteps__dot {
	display: flex;
	align-items: center;
	justify-content: center;
	width: 24px;
	height: 24px;
	border-radius: 50%;
	font-size: 13px;
	font-weight: 700;
	color: var(--color-primary-element-text);
}

.runSteps__dot--ok {
	background: var(--color-success);
}

.runSteps__dot--failed {
	background: var(--color-error);
}

.runSteps__dot--waiting {
	background: var(--color-warning);
}

.runSteps__dot--skipped {
	background: var(--color-border-dark);
}

.runSteps__main {
	display: flex;
	flex-direction: column;
	gap: 12px;
	min-width: 0;
}

.runSteps__badge {
	margin-inline-start: 6px;
}

.runSteps__meta {
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.runSteps__io {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
	gap: 12px;
	margin-top: 8px;
}

.runSteps__duration {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.runList {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.runList li {
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
	align-items: baseline;
}

.runChanged + .runChanged {
	margin-top: 16px;
}

.runChanged h3 {
	margin: 0 0 8px;
	font-size: 15px;
	font-weight: 600;
}

pre {
	margin: 0;
	padding: 12px 14px;
	max-height: 480px;
	overflow: auto;
	background: var(--color-background-dark);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	font-family: var(--font-face-monospace, monospace);
	font-size: 13px;
	line-height: 1.5;
	white-space: pre-wrap;
	overflow-wrap: anywhere;
}

@include mono;

@media (max-width: 600px) {
	.runPage {
		padding: 16px;
	}
}
</style>
