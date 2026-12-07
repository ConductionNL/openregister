<template>
	<div class="section">
		<h2>{{ t('openregister', 'Activity') }}</h2>
		<div class="activity-section__filters">
			<NcSelect
				v-model="typeFilter"
				:inputLabel="t('openregister', 'Filter by type')"
				:options="typeOptions"
				:placeholder="t('openregister', 'Filter by type')"
				@update:modelValue="loadActivity" />
		</div>
		<div v-if="loading && activities.length === 0" class="section__loading">
			{{ t('openregister', 'Loading activity...') }}
		</div>
		<ul v-else class="activity-section__list">
			<li
				v-for="activity in activities"
				:key="activity.id"
				class="activity-section__item">
				<span class="activity-section__type">{{ activity.type }}</span>
				<span class="activity-section__summary">{{ activity.summary }}</span>
				<span class="activity-section__time">{{
					formatTime(activity.timestamp)
				}}</span>
			</li>
		</ul>
		<p v-if="activities.length === 0 && !loading">
			{{ t('openregister', 'No activity found.') }}
		</p>
		<NcButton v-if="hasMore" :disabled="loading" @click="loadMore">
			{{ t('openregister', 'Load more') }}
		</NcButton>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcSelect } from '@nextcloud/vue'

export default {
	name: 'ActivitySection',
	components: { NcButton, NcSelect },
	data() {
		return {
			activities: [],
			total: 0,
			offset: 0,
			limit: 25,
			loading: false,
			typeFilter: null,
			typeOptions: ['create', 'update', 'delete'],
		}
	},

	computed: {
		hasMore() {
			return this.activities.length < this.total
		},
	},

	mounted() {
		this.loadActivity()
	},

	methods: {
		t,
		/**
		 * Reset paging state and load the first page of the current user's activity feed.
		 *
		 * @spec openspec/changes/retrofit-2026-05-24-activity-provider/tasks.md#task-5
		 */
		async loadActivity() {
			this.loading = true
			this.offset = 0
			this.activities = []
			await this.fetchActivity()
		},

		/**
		 * @spec exclude list-view pagination plumbing; advances offset and re-fetches the activity feed
		 */
		async loadMore() {
			this.offset += this.limit
			await this.fetchActivity()
		},

		/**
		 * @spec exclude list-view store fetch plumbing for the user activity feed (activity contract owned by activity-provider)
		 */
		async fetchActivity() {
			this.loading = true
			try {
				const { data } = await axios.get(
					generateUrl('/apps/openregister/api/v1/user/me/activity'),
					{ params: this.activityParams() },
				)
				this.activities = [...this.activities, ...(data.results || [])]
				this.total = data.total || 0
			} catch {
				// Silently handle.
			} finally {
				this.loading = false
			}
		},

		/**
		 * The page and type of activity to ask for.
		 *
		 * @spec exclude list-view store fetch plumbing for the user activity feed (activity contract owned by activity-provider)
		 * @return {object} The query parameters
		 */
		activityParams() {
			const params = { _limit: this.limit, _offset: this.offset }
			if (this.typeFilter) params.type = this.typeFilter
			return params
		},

		/**
		 * @param {string|number} timestamp
		 * @spec exclude detail-view timestamp formatting helper for display only
		 */
		formatTime(timestamp) {
			if (!timestamp) return ''
			const date = new Date(timestamp)
			return date.toLocaleString()
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../../styles/views.scss' as *;

@include section;

.section__loading {
	color: var(--color-text-maxcontrast);
}

.activity-section__filters {
	margin-bottom: 16px;
	max-width: 200px;
}

.activity-section__list {
	list-style: none;
	padding: 0;
}

.activity-section__item {
	display: flex;
	gap: 12px;
	padding: 8px 0;
	border-bottom: 1px solid var(--color-border-dark);
	align-items: center;
}

.activity-section__type {
	font-weight: bold;
	min-width: 60px;
	text-transform: capitalize;
}

.activity-section__summary {
	flex: 1;
}

.activity-section__time {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}
</style>
