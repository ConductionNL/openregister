<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V.
  SPDX-License-Identifier: EUPL-1.2

  The one stable task address: /apps/openregister/flow-tasks/{uuid}.

  The VTODO URL, every notification button and the inbox row click all
  resolve this path (flow-task-inbox-projections). The server serves the
  SPA shell on it (TaskController::open), the router mounts this page, and
  this page reads GET /api/flow-tasks/{uuid}: the visibility-checked read
  that answers 404 for a task the caller may not see.

  Verbs follow the widget's offer heuristic (CnTasksWidget, cn-tasks-entity-
  source D-7): claim on a pooled row, complete on the viewer's own open row,
  one entry per declared outcome. The offer is a heuristic; the server still
  authorizes, and a refusal is shown in the server's own words. A watcher
  gets the task and no buttons.
-->
<template>
	<NcAppContent>
		<div class="viewContainer">
			<template v-if="loading">
				<NcLoadingIcon :size="32" />
			</template>

			<template v-else-if="notFound">
				<NcEmptyContent
					:name="t('openregister', 'No such task')"
					:description="
						t(
							'openregister',
							'The task does not exist, or it is not yours to see.',
						)
					">
					<template #icon>
						<ClipboardListOutline :size="64" />
					</template>
				</NcEmptyContent>
			</template>

			<template v-else-if="task">
				<div class="viewHeader">
					<h1 data-testid="task-title">
						{{ task.displayTitle || task.title || task.uuid }}
					</h1>
					<p v-if="task.description">{{ task.description }}</p>
				</div>

				<section class="taskFacts">
					<h2>{{ t('openregister', 'Details') }}</h2>
					<table class="taskFactsTable">
						<tbody>
							<tr>
								<th scope="row">{{ t('openregister', 'State') }}</th>
								<td data-testid="task-state">{{ stateLabel }}</td>
							</tr>
							<tr>
								<th scope="row">
									{{ t('openregister', 'Priority') }}
								</th>
								<td>{{ priorityLabel }}</td>
							</tr>
							<tr v-if="task.dueAt">
								<th scope="row">{{ t('openregister', 'Due') }}</th>
								<td :class="{ overdue: task.overdue === true }">
									{{ dueLabel }}
								</td>
							</tr>
							<tr>
								<th scope="row">
									{{ t('openregister', 'Assignee') }}
								</th>
								<td>{{ assigneeLabel }}</td>
							</tr>
							<tr v-if="task.requester">
								<th scope="row">
									{{ t('openregister', 'Requested by') }}
								</th>
								<td>{{ task.requester }}</td>
							</tr>
							<tr v-if="task.appId">
								<th scope="row">{{ t('openregister', 'App') }}</th>
								<td>{{ task.appId }}</td>
							</tr>
							<tr v-if="task.outcome">
								<th scope="row">
									{{ t('openregister', 'Outcome') }}
								</th>
								<td>{{ outcomeLabel(task.outcome) }}</td>
							</tr>
							<tr v-if="subjectTitle">
								<th scope="row">
									{{ t('openregister', 'Subject') }}
								</th>
								<td>
									<router-link
										v-if="subjectRoute"
										:to="subjectRoute"
										data-testid="task-subject-link">
										{{ subjectTitle }}
									</router-link>
									<template v-else>{{ subjectTitle }}</template>
								</td>
							</tr>
						</tbody>
					</table>
				</section>

				<section
					v-if="form && task.isTerminal !== true"
					class="taskForm"
					data-testid="task-form">
					<h2>{{ t('openregister', 'Form') }}</h2>
					<NcNoteCard
						v-if="formRefusal"
						type="error"
						data-testid="task-form-refusal">
						{{ formRefusal }}
					</NcNoteCard>
					<CnTaskFormFields
						:form="form"
						:values="formValues"
						:errors="formErrors"
						idPrefix="task-form-field"
						@answer="onAnswer" />
				</section>

				<section
					v-if="checklist.length > 0"
					class="taskChecklist"
					data-testid="task-checklist">
					<h2>{{ t('openregister', 'Checklist') }}</h2>
					<p
						v-if="task.requireChecklist === true"
						class="taskChecklistHint">
						{{
							t(
								'openregister',
								'Check every item before you complete the task.',
							)
						}}
					</p>
					<NcCheckboxRadioSwitch
						v-for="item in checklist"
						:key="item.id"
						:modelValue="item.checked === true"
						:disabled="acting || !canComplete"
						data-testid="task-checklist-item"
						:data-item-id="item.id"
						@update:modelValue="(checked) => checkItem(item, checked)">
						{{ item.label || item.id }}
					</NcCheckboxRadioSwitch>
				</section>

				<NcTextArea
					v-if="canComplete"
					class="taskComment"
					data-testid="task-comment"
					:label="t('openregister', 'Comment')"
					:helperText="commentHint"
					:modelValue="comment"
					@update:modelValue="(value) => (comment = value)" />

				<section v-if="canClaim || canComplete" class="taskActions">
					<NcButton
						v-if="canClaim"
						variant="primary"
						data-testid="task-claim"
						:disabled="acting"
						@click="claim">
						{{ t('openregister', 'Claim') }}
					</NcButton>
					<NcButton
						v-for="outcome in completeOutcomes"
						:key="outcomeId(outcome)"
						variant="primary"
						data-testid="task-complete"
						:disabled="acting || needsComment(outcome)"
						@click="complete(outcomeId(outcome))">
						{{ completeLabel(outcome) }}
					</NcButton>
				</section>

				<section
					v-if="audit.length > 0"
					class="taskAudit"
					data-testid="task-audit">
					<h2>{{ t('openregister', 'Audit trail') }}</h2>
					<table class="taskAuditTable">
						<thead>
							<tr>
								<th scope="col">{{ t('openregister', 'Date') }}</th>
								<th scope="col">
									{{ t('openregister', 'Action') }}
								</th>
								<th scope="col">{{ t('openregister', 'User') }}</th>
								<th scope="col">
									{{ t('openregister', 'Reason') }}
								</th>
							</tr>
						</thead>
						<tbody>
							<tr
								v-for="entry in audit"
								:key="entry.id"
								:data-action="entry.action">
								<td>{{ formatDateTime(entry.created) }}</td>
								<td>{{ entry.action }}</td>
								<td>{{ auditActor(entry) }}</td>
								<td>{{ entry.reason || '' }}</td>
							</tr>
						</tbody>
					</table>
				</section>
			</template>
		</div>
	</NcAppContent>
</template>

<script>
import { CnTaskFormFields } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { showError } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import {
	NcAppContent,
	NcButton,
	NcCheckboxRadioSwitch,
	NcEmptyContent,
	NcLoadingIcon,
	NcNoteCard,
	NcTextArea,
} from '@nextcloud/vue'
import ClipboardListOutline from 'vue-material-design-icons/ClipboardListOutline.vue'

/**
 * Outcomes the server refuses without a comment (TaskInterface::REJECTING_OUTCOMES).
 */
const REJECTING_OUTCOMES = ['rejected', 'returned', 'declined', 'denied']

/**
 * Well-known outcome keys, in either verb form, to the word their labels are
 * keyed on. Any other key is shown as words of its own.
 */
const OUTCOME_WORDS = {
	approve: 'approve',
	approved: 'approve',
	reject: 'reject',
	rejected: 'reject',
	decline: 'reject',
	declined: 'reject',
	deny: 'reject',
	denied: 'reject',
	return: 'return',
	returned: 'return',
	advise: 'advise',
	advised: 'advise',
	complete: 'complete',
	completed: 'complete',
	done: 'complete',
}

/**
 * An outcome key as words: `needs_more_info` reads "Needs more info".
 *
 * @param {string} key The outcome key.
 * @return {string} The key as a sentence-case phrase.
 */
function humanizeOutcomeKey(key) {
	const words = String(key ?? '')
		.replace(/[_-]+/g, ' ')
		.trim()
	return words.charAt(0).toUpperCase() + words.slice(1)
}

/**
 * A URL of the flow task API.
 *
 * @param {string} path The task's uuid, and the action after it if any
 * @return {string} The URL
 */
function flowTaskUrl(path) {
	return generateUrl(`/apps/openregister/api/v1/flow-tasks/${path}`)
}

/**
 * The fields of an outcome object that may carry its wire value, first wins.
 */
const OUTCOME_ID_FIELDS = ['id', 'value', 'label']

/**
 * The wire value of one outcome entry (a string, or {id, label}).
 *
 * @param {object|string} outcome The outcome entry
 * @return {string} The outcome id
 */
function outcomeIdOf(outcome) {
	if (!outcome || typeof outcome !== 'object') {
		return String(outcome ?? '')
	}
	const field = OUTCOME_ID_FIELDS.find(
		(name) => outcome[name] !== undefined && outcome[name] !== null,
	)
	return field === undefined ? '' : String(outcome[field])
}

export default {
	name: 'FlowTaskDetail',

	components: {
		ClipboardListOutline,
		CnTaskFormFields,
		NcAppContent,
		NcButton,
		NcCheckboxRadioSwitch,
		NcEmptyContent,
		NcLoadingIcon,
		NcNoteCard,
		NcTextArea,
	},

	data() {
		return {
			task: null,
			loading: true,
			notFound: false,
			acting: false,
			audit: [],
			comment: '',
			formValues: {},
			formErrors: {},
			formRefusal: '',
		}
	},

	computed: {
		/**
		 * The form the task presents, as the server resolved it on this read
		 * (null when the step declares none). Derived per read from the
		 * pinned declaration and the live schema: a field the schema no
		 * longer offers comes back not renderable and shows as a disabled
		 * row saying why, never as a missing row.
		 *
		 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-rendered-form-carries-the-declarations-required-flags-and-order
		 * @return {object|null} The form description.
		 */
		form() {
			const form = this.task?.form
			return form && typeof form === 'object' && form.kind ? form : null
		},

		/**
		 * The task's checklist items, beside the form and never merged into it.
		 *
		 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-checklist-is-presented-beside-the-field-form-never-merged-into-it
		 * @return {Array<object>} The items.
		 */
		checklist() {
			const items = this.task?.checklist
			return Array.isArray(items)
				? items.filter((item) => item && item.id !== undefined)
				: []
		},

		/**
		 * The lifecycle state, in words. The six CMMN states of
		 * flow-task-entity; an unknown value renders as itself rather than
		 * disappearing.
		 *
		 * @spec openspec/specs/flow-task-projections/spec.md#requirement-the-task-surfaces-speak-the-task-vocabulary
		 * @return {string} The state label.
		 */
		stateLabel() {
			const labels = {
				available: this.t('openregister', 'Available'),
				enabled: this.t('openregister', 'Ready to claim'),
				active: this.t('openregister', 'In progress'),
				completed: this.t('openregister', 'Completed'),
				terminated: this.t('openregister', 'Terminated'),
				disabled: this.t('openregister', 'Disabled'),
			}
			return labels[this.task?.state] || String(this.task?.state || '')
		},

		/**
		 * @spec exclude UI wording — maps the stored priority value to a label
		 * @return {string} The priority label.
		 */
		priorityLabel() {
			const labels = {
				low: this.t('openregister', 'Low'),
				normal: this.t('openregister', 'Normal'),
				high: this.t('openregister', 'High'),
				urgent: this.t('openregister', 'Urgent'),
			}
			return labels[this.task?.priority] || String(this.task?.priority || '')
		},

		/**
		 * The due wording, from the SERVER'S derived fields (overdue,
		 * daysOverdue, daysUntilDue), so this cell and any overdue filter can
		 * never disagree about what overdue means. Wording, never colour
		 * alone: the signal survives monochrome and a screen reader.
		 *
		 * @spec openspec/specs/flow-task-projections/spec.md#requirement-deadline-notifications-filter-on-the-derived-predicate
		 * @return {string} The due label.
		 */
		dueLabel() {
			const task = this.task || {}
			if (task.overdue === true) {
				return this.overdueLabel(task)
			}
			return this.dueInLabel(task)
		},

		/**
		 * The assignee as an identity, or the pool wording. Never parsed out
		 * of prose: the row carries the uid.
		 *
		 * @spec openspec/specs/flow-task-projections/spec.md#requirement-the-projection-carries-a-real-assignee-not-prose
		 * @return {string} The assignee label.
		 */
		assigneeLabel() {
			if (this.task?.assignee) {
				return String(this.task.assignee)
			}
			return this.t('openregister', 'Unassigned, open for claiming')
		},

		/**
		 * @spec exclude UI plumbing — reads the subject block the row carries
		 * @return {string} The subject's display title, or ''.
		 */
		subjectTitle() {
			const subject = this.task?.subject
			return (subject && (subject.title || subject.uuid)) || ''
		},

		/**
		 * The subject's object-detail route, when the row carries enough to
		 * address it (register, schema, object uuid).
		 *
		 * @spec exclude UI plumbing — composes the objectDetail route from row fields
		 * @return {object|null} A router location, or null.
		 */
		subjectRoute() {
			const subject = this.task?.subject
			if (!subject || !subject.register || !subject.schema || !subject.uuid) {
				return null
			}
			return {
				name: 'objectDetail',
				params: {
					register: String(subject.register),
					schema: String(subject.schema),
					id: String(subject.uuid),
				},
			}
		},

		/**
		 * What the server says this viewer may do with the task, when it says.
		 *
		 * The task row carries `can`, worked out for the signed-in user. It is
		 * the only answer that knows about a group or position assignee: the
		 * client cannot tell that `group:vergunningen` includes the viewer.
		 *
		 * @spec openspec/specs/flow-typed-principals/spec.md#requirement-authorisation-to-answer-is-resolver-backed
		 * @return {Array<string>|null} The verbs, or null when the row has none.
		 */
		allowed() {
			return Array.isArray(this.task?.can) ? this.task.can : null
		},

		/**
		 * Whether claim is offered: what the server allows, else a pooled,
		 * non-terminal row (the heuristic CnTasksWidget uses).
		 *
		 * @spec openspec/specs/flow-task-projections/spec.md#requirement-the-task-surfaces-speak-the-task-vocabulary
		 * @return {boolean} True when claim is offered.
		 */
		canClaim() {
			if (!this.task || this.task.isTerminal === true) {
				return false
			}
			if (this.allowed !== null) {
				return this.allowed.includes('claim')
			}
			return !this.task.assignee
		},

		/**
		 * Whether complete is offered: what the server allows, else the
		 * viewer's own open row. A watcher fails this check and sees the task
		 * with no buttons.
		 *
		 * @spec openspec/specs/flow-task-projections/spec.md#requirement-the-task-surfaces-speak-the-task-vocabulary
		 * @return {boolean} True when complete is offered.
		 */
		canComplete() {
			if (!this.task || this.task.isTerminal === true) {
				return false
			}
			// A member of the group or position the task is assigned to may
			// answer it; only the server can tell (flow-typed-principals).
			if (this.allowed !== null) {
				return this.allowed.includes('complete')
			}
			return this.assignedToViewer
		},

		/**
		 * Whether the task is assigned to the signed-in user by uid.
		 *
		 * @spec openspec/specs/flow-task-projections/spec.md#requirement-the-task-surfaces-speak-the-task-vocabulary
		 * @return {boolean} True when the viewer is the assignee.
		 */
		assignedToViewer() {
			const uid = getCurrentUser()?.uid || ''
			return uid !== '' && this.task?.assignee === uid
		},

		/**
		 * The outcomes to offer on complete: the row's declared list, else
		 * one entry for the server's default outcome.
		 *
		 * A flow step stores the outcomes it offers in the task's metadata,
		 * which is also the list the server checks a completion against.
		 * Reading only a top-level `outcomes` offered "Complete" alone, and
		 * the server refused that answer as not one the task offers.
		 *
		 * @spec openspec/specs/flow-user-task-node/spec.md#scenario-a-downstream-switch-branches-on-the-outcome
		 * @return {Array<object|string>} The outcome entries.
		 */
		completeOutcomes() {
			if (this.canComplete === false) {
				return []
			}
			for (const outcomes of [
				this.task?.outcomes,
				this.task?.metadata?.outcomes,
			]) {
				if (Array.isArray(outcomes) && outcomes.length > 0) {
					return outcomes
				}
			}
			return ['done']
		},

		/**
		 * The hint under the comment field, shown while a rejecting outcome
		 * is on offer: the server refuses one without a comment.
		 *
		 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
		 * @return {string} The hint, or ''.
		 */
		commentHint() {
			const rejecting = this.completeOutcomes.some((outcome) =>
				this.isRejecting(outcome),
			)
			return rejecting
				? this.t(
						'openregister',
						'A comment is required to reject or return the task.',
					)
				: ''
		},
	},

	watch: {
		/**
		 * Reload when the router moves this page to another uuid without
		 * remounting (an in-app navigation between two task links).
		 *
		 * @spec exclude UI plumbing — param-watch reload, no contract of its own
		 */
		'$route.params.uuid': function () {
			this.comment = ''
			this.resetForm()
			this.load()
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		/**
		 * The due label of an overdue task: by how many days, when known.
		 *
		 * @spec exclude UI plumbing — due label wording
		 * @param {object} task The task
		 * @return {string} The label
		 */
		overdueLabel(task) {
			const days = Number(task.daysOverdue)
			if (Number.isFinite(days) && days > 0) {
				return this.n(
					'openregister',
					'Overdue by {days} day',
					'Overdue by {days} days',
					days,
					{ days },
				)
			}
			return this.t('openregister', 'Overdue')
		},

		/**
		 * The due label of a task that is not overdue: today, tomorrow, in
		 * how many days, or its due date when the count is unknown.
		 *
		 * @spec exclude UI plumbing — due label wording
		 * @param {object} task The task
		 * @return {string} The label
		 */
		dueInLabel(task) {
			const until = Number(task.daysUntilDue)
			if (Number.isFinite(until) === false) {
				return this.formatDate(task.dueAt)
			}
			if (until <= 0) {
				return this.t('openregister', 'Due today')
			}
			return this.dueInDaysLabel(until)
		},

		/**
		 * The label of a task due tomorrow or later.
		 *
		 * @spec exclude UI plumbing — due label wording
		 * @param {number} until The days until it is due, at least 1
		 * @return {string} The label
		 */
		dueInDaysLabel(until) {
			return until === 1
				? this.t('openregister', 'Due tomorrow')
				: this.n(
						'openregister',
						'Due in {days} day',
						'Due in {days} days',
						until,
						{ days: until },
					)
		},

		/**
		 * Show why the task could not be read: a missing task is just not
		 * found, any other failure is also logged and told.
		 *
		 * @spec exclude UI plumbing — task read failure handling
		 * @param {object} error The failure
		 * @return {void}
		 */
		showReadFailure(error) {
			if (error?.response?.status === 404) {
				this.notFound = true
				return
			}
			// The toast carries the user wording; the console carries
			// the actual failure for whoever debugs it.
			// eslint-disable-next-line no-console
			console.error('[FlowTaskDetail] task read failed', error)
			showError(this.t('openregister', 'Could not load the task'))
			this.notFound = true
		},

		/**
		 * Show a refused action in the server's words, else the default.
		 *
		 * @spec exclude UI plumbing — task action refusal handling
		 * @param {object} error The failure
		 * @return {void}
		 */
		showRefusal(error) {
			const message = error?.response?.data?.error
			showError(
				typeof message === 'string' && message !== ''
					? message
					: this.t('openregister', 'The task refused that action'),
			)
		},

		/**
		 * Read the task through the visibility-checked detail route. A 404
		 * renders the not-found state: a caller with no relationship to the
		 * task learns nothing, not even that the uuid exists, and this page
		 * keeps it that way.
		 *
		 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
		 * @return {Promise<void>} Resolves when the read settled.
		 */
		async load() {
			const uuid = String(this.$route.params.uuid || '')
			this.loading = true
			this.notFound = false
			this.task = null
			try {
				const response = await axios.get(flowTaskUrl(uuid))
				this.task = response.data
			} catch (error) {
				this.showReadFailure(error)
			} finally {
				this.loading = false
			}
			await this.loadAudit(uuid)
		},

		/**
		 * Read the task's audit trail. It is a supplement to the page: when it
		 * cannot be read the section stays hidden and the task still shows.
		 *
		 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/tasks.md#task-4.2
		 * @param {string} uuid The task uuid.
		 * @return {Promise<void>} Resolves when the read settled.
		 */
		async loadAudit(uuid) {
			this.audit = []
			if (this.task === null || uuid === '') {
				return
			}
			try {
				const response = await axios.get(flowTaskUrl(`${uuid}/audit`))
				const results = response.data?.results
				this.audit = Array.isArray(results) ? results : []
			} catch (error) {
				// eslint-disable-next-line no-console
				console.warn('[FlowTaskDetail] audit read failed', error)
			}
		},

		/**
		 * Who took an audit step, and for whom when it was on someone's behalf.
		 *
		 * @spec exclude UI wording — joins the actor and onBehalfOf fields
		 * @param {object} entry The audit entry.
		 * @return {string} The label.
		 */
		auditActor(entry) {
			const actor = String(entry?.actor || '')
			const onBehalfOf = String(entry?.onBehalfOf || '')
			return onBehalfOf !== '' && onBehalfOf !== actor
				? `${actor} (${onBehalfOf})`
				: actor
		},

		/**
		 * Claim the pooled task, then reload: on success the row moved, and
		 * on a refusal the reload shows the state that refusal proves.
		 *
		 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
		 * @return {Promise<void>} Resolves when the verb settled.
		 */
		claim() {
			return this.postVerb('claim', {})
		},

		/**
		 * Complete the viewer's own task with an outcome.
		 *
		 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
		 * @param {string} outcome The chosen outcome id.
		 * @return {Promise<void>} Resolves when the verb settled.
		 */
		complete(outcome) {
			const comment = this.comment.trim()
			const body = comment === '' ? { outcome } : { outcome, comment }
			if (this.form && this.form.kind === 'fields') {
				// The declared field values travel as `data`, the key the
				// object transition endpoint uses; the server's allowlist
				// is the only validator.
				body.data = { ...this.formValues }
			}
			return this.postVerb('complete', body)
		},

		/**
		 * Keep one typed answer and clear that field's flag.
		 *
		 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-validation-failure-names-its-fields-and-completes-nothing
		 * @param {{field: string, value: unknown}} answer The answer.
		 * @return {void}
		 */
		onAnswer({ field, value }) {
			this.formValues = { ...this.formValues, [field]: value }
			if (this.formErrors[field]) {
				const { [field]: _, ...rest } = this.formErrors
				this.formErrors = rest
			}
		},

		/**
		 * Forget the typed answers and their flags (another task, or done).
		 *
		 * @spec exclude UI plumbing — resets the form state
		 * @return {void}
		 */
		resetForm() {
			this.formValues = {}
			this.formErrors = {}
			this.formRefusal = ''
		},

		/**
		 * Flag the fields a refused completion named, in the server's words,
		 * and keep what was typed: the form stays open with its values.
		 *
		 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-validation-failure-names-its-fields-and-completes-nothing
		 * @param {object} error The failure.
		 * @return {void}
		 */
		flagRefusedFields(error) {
			const data = error?.response?.data
			const message = typeof data?.error === 'string' ? data.error : ''
			const fields = Array.isArray(data?.fields) ? data.fields.map(String) : []
			this.formRefusal = message
			this.formErrors = Object.fromEntries(
				fields.map((field) => [field, message]),
			)
		},

		/**
		 * Check or uncheck one checklist item through the task's own verb;
		 * the item is task state, never a form value.
		 *
		 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-checklist-is-presented-beside-the-field-form-never-merged-into-it
		 * @param {object} item The checklist item.
		 * @param {boolean} checked The new state.
		 * @return {Promise<void>} Resolves when the verb settled.
		 */
		async checkItem(item, checked) {
			await this.actOnTask(async (uuid) => {
				const response = await axios.patch(
					flowTaskUrl(
						`${uuid}/checklist/${encodeURIComponent(String(item.id))}`,
					),
					{ checked: checked === true },
				)
				if (Array.isArray(response.data?.checklist)) {
					this.task = { ...this.task, checklist: response.data.checklist }
				}
			})
		},

		/**
		 * The open task's uuid, or '' before a task is loaded.
		 *
		 * @spec exclude UI plumbing — the path segment of every task verb
		 * @return {string} The uuid.
		 */
		taskUuid() {
			return String(this.task?.uuid || '')
		},

		/**
		 * Run one request against the open task. Nothing runs without a
		 * task uuid.
		 *
		 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
		 * @param {function(string): Promise<void>} send Sends the request; receives the task uuid.
		 * @param {(function(Error): void)|null} onRefused Called with the error after the refusal is shown.
		 * @return {Promise<boolean>} False when there was no task to act on.
		 */
		async actOnTask(send, onRefused = null) {
			const uuid = this.taskUuid()
			if (uuid === '') {
				return false
			}
			await this.whileActing(() => send(uuid), onRefused)
			return true
		},

		/**
		 * Run one request while the buttons wait, and show a refusal in the
		 * server's own words.
		 *
		 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
		 * @param {function(): Promise<void>} run Sends the request.
		 * @param {(function(Error): void)|null} onRefused Called with the error after the refusal is shown.
		 * @return {Promise<void>} Resolves when the request settled.
		 */
		async whileActing(run, onRefused) {
			this.acting = true
			try {
				await run()
			} catch (error) {
				this.showRefusal(error)
				onRefused?.(error)
			} finally {
				this.acting = false
			}
		},

		/**
		 * Whether an outcome entry rejects or returns the task.
		 *
		 * @spec exclude UI plumbing — mirrors TaskState::isRejectingOutcome
		 * @param {object|string} outcome The outcome entry.
		 * @return {boolean} True for a rejecting outcome.
		 */
		isRejecting(outcome) {
			return REJECTING_OUTCOMES.includes(
				this.outcomeId(outcome).trim().toLowerCase(),
			)
		},

		/**
		 * Whether an outcome waits for a comment before it can be sent.
		 *
		 * @spec exclude UI plumbing — keeps a refused completion from being sent
		 * @param {object|string} outcome The outcome entry.
		 * @return {boolean} True while the comment is empty for a rejecting outcome.
		 */
		needsComment(outcome) {
			return this.isRejecting(outcome) && this.comment.trim() === ''
		},

		/**
		 * POST one lifecycle verb and reload either way. The refusal is
		 * shown in the server's own words: the endpoint's error string is
		 * written for people, the raw status line is not.
		 *
		 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
		 * @param {string} verb The lifecycle verb.
		 * @param {object} body The verb body.
		 * @return {Promise<void>} Resolves when the verb settled.
		 */
		async postVerb(verb, body) {
			const completing = verb === 'complete'
			const acted = await this.actOnTask(
				async (uuid) => {
					await axios.post(flowTaskUrl(`${uuid}/${verb}`), body)
					if (completing) {
						this.resetForm()
					}
				},
				completing ? (error) => this.flagRefusedFields(error) : null,
			)
			if (acted) {
				await this.load()
			}
		},

		/**
		 * The wire value of one outcome entry (a string, or {id, label}).
		 *
		 * @spec exclude UI plumbing — mirrors CnTasksWidget's outcome shape
		 * @param {object|string} outcome The outcome entry.
		 * @return {string} The outcome id.
		 */
		outcomeId(outcome) {
			return outcomeIdOf(outcome)
		},

		/**
		 * The button label for one complete entry: its declared label, else
		 * the translated action of a well-known key, else the key as words.
		 *
		 * @spec exclude UI wording — labels the complete button per outcome
		 * @param {object|string} outcome The outcome entry.
		 * @return {string} The label.
		 */
		completeLabel(outcome) {
			if (outcome && typeof outcome === 'object' && outcome.label) {
				return this.t('openregister', 'Complete: {outcome}', {
					outcome: String(outcome.label),
				})
			}
			const id = this.outcomeId(outcome)
			return (
				this.outcomeActions()[OUTCOME_WORDS[id]]
				?? this.t('openregister', 'Complete: {outcome}', {
					outcome: humanizeOutcomeKey(id),
				})
			)
		},

		/**
		 * The translated action of each well-known outcome word.
		 *
		 * @spec exclude UI wording — labels the complete button per outcome
		 * @return {object} The labels by outcome word.
		 */
		outcomeActions() {
			return {
				approve: this.t('openregister', 'Approve'),
				reject: this.t('openregister', 'Reject'),
				return: this.t('openregister', 'Send back'),
				advise: this.t('openregister', 'Give advice'),
				complete: this.t('openregister', 'Complete'),
			}
		},

		/**
		 * A recorded outcome in words: the translated result of a well-known
		 * key, else the key as words.
		 *
		 * @spec exclude UI wording — labels the stored outcome of a task
		 * @param {string} outcome The outcome key.
		 * @return {string} The label.
		 */
		outcomeLabel(outcome) {
			const results = {
				approve: this.t('openregister', 'Approved'),
				reject: this.t('openregister', 'Rejected'),
				return: this.t('openregister', 'Returned'),
				advise: this.t('openregister', 'Advised'),
				complete: this.t('openregister', 'Completed'),
			}
			return results[OUTCOME_WORDS[outcome]] ?? humanizeOutcomeKey(outcome)
		},

		/**
		 * A locale date and time for an audit entry.
		 *
		 * @spec exclude UI wording — audit timestamp formatting only
		 * @param {string|null} value The ISO timestamp.
		 * @return {string} The formatted date and time, or ''.
		 */
		formatDateTime(value) {
			if (!value) {
				return ''
			}
			const parsed = new Date(value)
			return Number.isNaN(parsed.getTime())
				? String(value)
				: parsed.toLocaleString()
		},

		/**
		 * A locale date for a due value the temporal projection could not
		 * turn into day counts.
		 *
		 * @spec exclude UI wording — fallback date formatting only
		 * @param {string|null} value The ISO timestamp.
		 * @return {string} The formatted date, or ''.
		 */
		formatDate(value) {
			if (!value) {
				return ''
			}
			const parsed = new Date(value)
			return Number.isNaN(parsed.getTime())
				? String(value)
				: parsed.toLocaleDateString()
		},
	},
}
</script>

<style scoped>
.viewContainer {
	padding: 20px;
	max-width: 800px;
}

.viewHeader h1 {
	margin-bottom: 4px;
}

.taskFacts {
	margin-top: 24px;
}

.taskFactsTable {
	border-collapse: collapse;
}

.taskFactsTable th {
	text-align: start;
	padding: 6px 24px 6px 0;
	font-weight: 600;
	vertical-align: top;
}

.taskFactsTable td {
	padding: 6px 0;
}

.taskFactsTable td.overdue {
	color: var(--color-error-text);
	font-weight: 600;
}

.taskAudit {
	margin-top: 24px;
}

.taskAuditTable {
	border-collapse: collapse;
	width: 100%;
}

.taskAuditTable th,
.taskAuditTable td {
	text-align: start;
	padding: 6px 16px 6px 0;
	vertical-align: top;
	border-bottom: 1px solid var(--color-border);
}

.taskAuditTable th {
	font-weight: 600;
}

.taskComment {
	margin-top: 24px;
}

.taskForm,
.taskChecklist {
	margin-top: 24px;
}

.taskChecklistHint {
	color: var(--color-text-maxcontrast);
}

.taskActions {
	margin-top: 24px;
	display: flex;
	gap: 12px;
}
</style>
