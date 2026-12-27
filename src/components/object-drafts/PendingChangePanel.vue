<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div
		v-if="pending.length > 0"
		class="pending-change"
		data-testid="pending-change-panel">
		<NcNoteCard
			v-for="change in pending"
			:key="change.key"
			type="info"
			:data-testid="'pending-change-' + change.key">
			<p class="pending-change__title">
				<strong>{{
					t('openregister', 'A change waits for approval')
				}}</strong>
			</p>
			<p class="pending-change__meta">
				{{
					t('openregister', 'Submitted by {user} on {date}', {
						user: change.createdBy || '-',
						date: formatDate(change.created),
					})
				}}
			</p>

			<table class="pending-change__delta">
				<thead>
					<tr>
						<th scope="col">{{ t('openregister', 'Field') }}</th>
						<th scope="col">{{ t('openregister', 'Now') }}</th>
						<th scope="col">
							{{ t('openregister', 'After approval') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="row in change.rows" :key="row.field">
						<td>{{ row.field }}</td>
						<td>{{ row.published }}</td>
						<td>{{ row.draft }}</td>
					</tr>
				</tbody>
			</table>

			<p v-if="tasks.length > 0" class="pending-change__task">
				<router-link
					v-for="task in tasks"
					:key="task.uuid"
					data-testid="pending-change-task"
					:to="{ name: 'flow-task-detail', params: { uuid: task.uuid } }">
					{{
						t('openregister', 'Open the approval task: {title}', {
							title: task.displayTitle || task.title || task.uuid,
						})
					}}
				</router-link>
			</p>
			<p v-else class="pending-change__task">
				{{ t('openregister', 'The approval task is not visible to you.') }}
			</p>
		</NcNoteCard>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcNoteCard } from '@nextcloud/vue'
import { relationTab } from '../object-relations/relationTab.js'
import { compareRows, listDrafts, readDraft } from './draftsApi.js'

/** The key prefix the change gate gives a held change's draft. */
export const PENDING_PREFIX = 'pending-'

/**
 * The open flow tasks anchored on a record that the caller may see.
 *
 * @spec openspec/changes/records-change-held-for-approval/tasks.md#4.1
 * @param {string} objectUuid The record id
 * @return {Promise<Array<object>>} The tasks, empty on a failure
 */
async function fetchOpenTasks(objectUuid) {
	const url = generateUrl('/apps/openregister/api/v1/flow-tasks')
	const params = { objectUuid, scope: 'all', isTerminal: 'false', limit: 5 }
	try {
		const { data } = await axios.get(url, { params })
		return Array.isArray(data?.results)
			? data.results.filter((task) => task?.uuid)
			: []
	} catch {
		return []
	}
}

/**
 * Read each held draft with its compared rows.
 *
 * @spec openspec/changes/records-change-held-for-approval/tasks.md#4.1
 * @param {object} args The target, the published record and the drafts
 * @return {Promise<Array<object>>} The held changes
 */
async function readPending({ target, published, drafts }) {
	const pending = []
	for (const draft of drafts) {
		const merged = await readDraft(target, draft.key)
		const rows = compareRows(draft.changedFields, { published, merged })
		pending.push({ ...draft, rows })
	}
	return pending
}

/**
 * PendingChangePanel — a change held for approval, shown on the record it changes.
 *
 * A write that touches a field an approval chain guards is stored as a
 * `pending-<n>` draft and waits for the chain's decision. This panel shows
 * each such change above the record: what it changes (now and after approval),
 * who submitted it and when, and a link to the open approval task. It renders
 * nothing when no change waits.
 *
 * Spec: openspec/changes/records-change-held-for-approval (task 4.1)
 */
export default {
	name: 'PendingChangePanel',

	components: { NcNoteCard },

	mixins: [relationTab],

	props: {
		/** The published record, for the "now" column. */
		published: {
			type: Object,
			default: () => ({}),
		},
	},

	data() {
		return {
			pending: [],
			tasks: [],
		}
	},

	computed: {
		/**
		 * The object the versions routes address.
		 *
		 * @spec exclude route parameters, UI plumbing
		 * @return {{register: (string|number), schema: (string|number), id: string}}
		 */
		target() {
			return {
				register: this.register,
				schema: this.schema,
				id: this.objectId,
			}
		},
	},

	methods: {
		/**
		 * Read the held changes of the record, their delta and the open approval tasks.
		 *
		 * A failure leaves the panel empty: the Drafts tab reports draft errors.
		 *
		 * @spec openspec/changes/records-change-held-for-approval/tasks.md#4.1
		 * @return {Promise<void>}
		 */
		async load() {
			try {
				const drafts = (await listDrafts(this.target)).filter((draft) =>
					String(draft.key || '').startsWith(PENDING_PREFIX),
				)
				const { target, published } = this
				const pending = await readPending({ target, published, drafts })
				this.pending = pending
				this.tasks = pending.length > 0 ? await this.openTasks() : []
			} catch {
				this.pending = []
				this.tasks = []
			}
		},

		/**
		 * The open flow tasks anchored on this record that the caller may see.
		 *
		 * @spec openspec/changes/records-change-held-for-approval/tasks.md#4.1
		 * @return {Promise<Array<object>>} The tasks.
		 */
		async openTasks() {
			return fetchOpenTasks(String(this.objectId))
		},
	},
}
</script>

<style scoped>
.pending-change {
	margin: 12px 0;
}

.pending-change__title,
.pending-change__meta,
.pending-change__task {
	margin: 0 0 6px;
}

.pending-change__meta {
	color: var(--color-text-maxcontrast);
}

.pending-change__delta {
	margin: 6px 0;
	border-collapse: collapse;
}

.pending-change__delta th,
.pending-change__delta td {
	padding: 4px 12px 4px 0;
	text-align: start;
}
</style>
