<template>
	<div class="monitoring-overview" data-testid="monitoring-overview">
		<SettingsSection
			id="monitoring-health"
			:name="t('openregister', 'Health')"
			:description="t('openregister', 'The same checks as /api/health')">
			<template #actions>
				<span
					v-if="health !== null"
					class="monitoring-overview__pill"
					:class="[
						'monitoring-overview__pill--' + pillTone(health.status),
					]"
					data-testid="monitoring-health-status">
					{{ statusLabel(health.status) }}
				</span>
				<NcButton variant="secondary" :disabled="loading" @click="load">
					<template #icon>
						<Refresh :size="20" />
					</template>
					{{ t('openregister', 'Refresh') }}
				</NcButton>
			</template>
			<p v-if="loading && health === null" class="monitoring-overview__hint">
				{{ t('openregister', 'Loading…') }}
			</p>
			<table v-else-if="health !== null" class="monitoring-overview__table">
				<thead>
					<tr>
						<th scope="col">
							{{ t('openregister', 'Health check') }}
						</th>
						<th scope="col">
							{{ t('openregister', 'Outcome') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="check in healthChecks" :key="check.id">
						<td>{{ check.id }}</td>
						<td>
							<span
								class="monitoring-overview__pill"
								:class="[
									'monitoring-overview__pill--'
										+ (check.passed ? 'good' : 'bad'),
								]">
								{{
									check.passed
										? t('openregister', 'Passed')
										: t('openregister', 'Failed')
								}}
							</span>
							<span
								v-if="check.message"
								class="monitoring-overview__hint"
								>{{ check.message }}</span
							>
						</td>
					</tr>
				</tbody>
			</table>
		</SettingsSection>

		<NcNoteCard v-if="failed" type="error">
			<p>{{ t('openregister', 'Could not load the monitoring figures.') }}</p>
		</NcNoteCard>

		<template v-if="summary !== null">
			<SettingsSection
				id="monitoring-requests"
				:name="t('openregister', 'Requests')"
				:description="windowDescription">
				<p
					v-if="summary.window === null"
					class="monitoring-overview__hint"
					data-testid="monitoring-no-window">
					{{
						t(
							'openregister',
							'No requests measured yet. Figures appear after the second alert check.',
						)
					}}
				</p>
				<div v-else class="monitoring-overview__tiles">
					<div class="monitoring-overview__tile">
						<span class="monitoring-overview__tile-label">{{
							t('openregister', 'Requests')
						}}</span>
						<span
							class="monitoring-overview__tile-value"
							data-testid="monitoring-requests"
							>{{ formatNumber(summary.window.requests) }}</span
						>
					</div>
					<div class="monitoring-overview__tile">
						<span class="monitoring-overview__tile-label">{{
							t('openregister', 'Server errors')
						}}</span>
						<span
							class="monitoring-overview__tile-value"
							data-testid="monitoring-errors"
							>{{ formatNumber(summary.window.errors) }}</span
						>
					</div>
					<div class="monitoring-overview__tile">
						<span class="monitoring-overview__tile-label">{{
							t('openregister', 'Average response time')
						}}</span>
						<span class="monitoring-overview__tile-value">{{
							summary.window.averageMs === null
								? '–'
								: summary.window.averageMs + ' ms'
						}}</span>
					</div>
				</div>
				<table class="monitoring-overview__table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('openregister', 'Alert threshold') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Threshold') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Outcome') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="alert in alertRows"
							:key="alert.key"
							:data-testid="'monitoring-alert-' + alert.key">
							<td>{{ alert.label }}</td>
							<td>
								{{
									alert.threshold === null
										? t('openregister', 'Not set')
										: alert.threshold
								}}
							</td>
							<td>
								<span
									class="monitoring-overview__pill"
									:class="[
										'monitoring-overview__pill--' + alert.tone,
									]">
									{{ alert.outcome }}
								</span>
							</td>
						</tr>
					</tbody>
				</table>
			</SettingsSection>

			<SettingsSection
				id="monitoring-totals"
				:name="t('openregister', 'Contents')">
				<div class="monitoring-overview__tiles">
					<div
						v-for="total in totals"
						:key="total.key"
						class="monitoring-overview__tile">
						<span class="monitoring-overview__tile-label">{{
							total.label
						}}</span>
						<span
							class="monitoring-overview__tile-value"
							:data-testid="'monitoring-total-' + total.key"
							>{{
								total.value === null
									? '–'
									: formatNumber(total.value)
							}}</span
						>
					</div>
				</div>
			</SettingsSection>

			<SettingsSection
				id="monitoring-metrics"
				:name="t('openregister', 'Prometheus metrics')"
				:description="
					t(
						'openregister',
						'For external monitoring, such as Prometheus or Grafana',
					)
				">
				<table class="monitoring-overview__table monitoring-overview__facts">
					<tbody>
						<tr>
							<th scope="row">
								{{ t('openregister', 'Address') }}
							</th>
							<td>
								<code>{{ metricsPath }}</code>
							</td>
						</tr>
						<tr>
							<th scope="row">
								{{ t('openregister', 'Token') }}
							</th>
							<td data-testid="monitoring-token">
								{{
									summary.metrics.tokenSet
										? t('openregister', 'Configured')
										: t('openregister', 'Not configured')
								}}
							</td>
						</tr>
						<tr>
							<th scope="row">
								{{ t('openregister', 'Allowed address ranges') }}
							</th>
							<td>{{ summary.metrics.allowedRanges }}</td>
						</tr>
					</tbody>
				</table>
			</SettingsSection>
		</template>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcNoteCard } from '@nextcloud/vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import SettingsSection from '../../../components/shared/SettingsSection.vue'

/**
 * The health document a settled health request carries: the body of the answer,
 * also when the check failed with a 503, and only when it has a status.
 *
 * @param {PromiseSettledResult} result The settled `GET /api/health`
 * @return {object|null} The health document
 */
export function healthDocument(result) {
	const body =
		result.status === 'fulfilled'
			? result.value?.data
			: result.reason?.response?.data
	return body && typeof body === 'object' && 'status' in body ? body : null
}

/**
 * The body of a settled request that succeeded, else null.
 *
 * @param {PromiseSettledResult} result The settled request
 * @return {object|null} The body
 */
export function fulfilledData(result) {
	return result.status === 'fulfilled' ? (result.value?.data ?? null) : null
}

/**
 * The Monitoring tab of the admin page: health, the last request window with the
 * alert thresholds, the content totals and how the Prometheus endpoint is reached.
 *
 * Health is read from `GET /api/health`, the endpoint an outside monitor polls,
 * so the tab shows exactly what that monitor sees (a 503 still carries the
 * checks). The rest comes from the admin-only `GET /api/monitoring`. The
 * operations widget on the Nextcloud dashboard links its error figure here.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */
export default {
	name: 'MonitoringOverview',

	components: {
		NcButton,
		NcNoteCard,
		Refresh,
		SettingsSection,
	},

	data() {
		return {
			/** Whether a load is running. */
			loading: false,
			/** Whether the figures could not be read. */
			failed: false,
			/** The health document `{status, checks}`, or null before it is read. */
			health: null,
			/** The figures of `/api/monitoring`, or null before they are read. */
			summary: null,
		}
	},

	computed: {
		/**
		 * Each health check as `{id, passed, message}`; the check's own text after `failed: ` is its message.
		 *
		 * @return {Array<{id: string, passed: boolean, message: string}>} The checks
		 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
		 */
		healthChecks() {
			const checks = this.health?.checks
			if (checks === null || typeof checks !== 'object') {
				return []
			}
			return Object.entries(checks).map(([id, outcome]) => {
				const text = String(outcome ?? '')
				const passed = text === 'ok'
				return {
					id,
					passed,
					message: passed ? '' : text.replace(/^failed:\s*/, ''),
				}
			})
		},

		/**
		 * The description of the request section: how long the last window was.
		 *
		 * @return {string} The description
		 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
		 */
		windowDescription() {
			const window = this.summary?.window
			if (!window) {
				return ''
			}
			return this.t(
				'openregister',
				'Last window: {minutes} min, updated at every alert check',
				{ minutes: window.minutes },
			)
		},

		/**
		 * The two alert thresholds with their outcome in the last window.
		 *
		 * @return {Array<{key: string, label: string, threshold: string|null, outcome: string, tone: string}>} The rows
		 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
		 */
		alertRows() {
			const alerts = this.summary?.alerts ?? {}
			const errorRate = {
				key: 'error-rate',
				label: this.t('openregister', 'Error rate'),
			}
			const responseTime = {
				key: 'response-time',
				label: this.t('openregister', 'Response time (95th percentile)'),
			}
			return [
				this.alertRow(errorRate, { alert: alerts.errorRate, unit: '%' }),
				this.alertRow(responseTime, {
					alert: alerts.responseTime,
					unit: ' ms',
				}),
			]
		},

		/**
		 * The object, register and schema totals; a figure that could not be read is null.
		 *
		 * @return {Array<{key: string, label: string, value: number|null}>} The totals
		 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
		 */
		totals() {
			const totals = this.summary?.totals ?? {}
			const objects = {
				key: 'objects',
				label: this.t('openregister', 'Objects'),
			}
			const registers = {
				key: 'registers',
				label: this.t('openregister', 'Registers'),
			}
			const schemas = {
				key: 'schemas',
				label: this.t('openregister', 'Schemas'),
			}
			return [
				this.totalRow(objects, totals),
				this.totalRow(registers, totals),
				this.totalRow(schemas, totals),
			]
		},

		/**
		 * The address of the Prometheus endpoint on this instance.
		 *
		 * @return {string} The path
		 * @spec openspec/specs/production-observability/spec.md#requirement-prometheus-metrics-endpoint
		 */
		metricsPath() {
			return generateUrl('/apps/openregister/api/metrics')
		},
	},

	/**
	 * Read the figures when the tab opens.
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 * @return {Promise<void>}
	 */
	async created() {
		await this.load()
	},

	methods: {
		/**
		 * One total row, null when the figure could not be read.
		 *
		 * @param {{key: string, label: string}} def The row key and label.
		 * @param {object} totals The totals of the summary.
		 * @return {{key: string, label: string, value: number|null}} The row.
		 * @spec exclude helper of totals
		 */
		totalRow({ key, label }, totals) {
			return { key, label, value: totals[key] ?? null }
		},

		/**
		 * One alert threshold row with its outcome in the last window.
		 *
		 * @param {{key: string, label: string}} def The row key and label.
		 * @param {{alert: object|undefined, unit: string}} source The alert and its unit.
		 * @return {object} The row.
		 * @spec exclude helper of alertRows
		 */
		alertRow({ key, label }, { alert, unit }) {
			const threshold = alert?.threshold ?? null
			if (threshold === null) {
				return this.unsetRow({ key, label })
			}
			const shown = threshold + unit
			return this.exceededRow({ key, label }, { alert, threshold: shown })
		},

		/**
		 * An alert row whose threshold is not set.
		 *
		 * @param {{key: string, label: string}} def The row key and label.
		 * @return {object} The row.
		 * @spec exclude helper of alertRow
		 */
		unsetRow({ key, label }) {
			const outcome = this.t('openregister', 'Not set')
			return { key, label, threshold: null, outcome, tone: 'neutral' }
		},

		/**
		 * An alert row whose threshold is set.
		 *
		 * @param {{key: string, label: string}} def The row key and label.
		 * @param {{alert: object, threshold: string}} source The alert and shown threshold.
		 * @return {object} The row.
		 * @spec exclude helper of alertRow
		 */
		exceededRow({ key, label }, { alert, threshold }) {
			const exceeded = alert.exceeded === true
			return {
				key,
				label,
				threshold,
				outcome: exceeded
					? this.t('openregister', 'Exceeded')
					: this.t('openregister', 'Within threshold'),

				tone: exceeded ? 'bad' : 'good',
			}
		},

		/**
		 * Read health and the monitoring figures.
		 *
		 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
		 * @return {Promise<void>}
		 */
		async load() {
			this.loading = true
			const [health, summary] = await Promise.allSettled([
				axios.get(generateUrl('/apps/openregister/api/health')),
				axios.get(generateUrl('/apps/openregister/api/monitoring')),
			])
			// A failing check answers 503 with the same document; show it.
			this.health = healthDocument(health)
			this.summary = fulfilledData(summary)
			this.failed = this.summary === null
			this.loading = false
		},

		/**
		 * The word for an overall health status.
		 *
		 * @spec openspec/specs/production-observability/spec.md#requirement-health-check-endpoint
		 * @param {string} status ok, degraded or error
		 * @return {string} The label
		 */
		statusLabel(status) {
			if (status === 'ok') {
				return this.t('openregister', 'Passed')
			}
			if (status === 'degraded') {
				return this.t('openregister', 'Warning')
			}
			return this.t('openregister', 'Error')
		},

		/**
		 * The pill colour for an overall health status.
		 *
		 * @spec openspec/specs/production-observability/spec.md#requirement-health-check-endpoint
		 * @param {string} status ok, degraded or error
		 * @return {string} good, warn or bad
		 */
		pillTone(status) {
			if (status === 'ok') {
				return 'good'
			}
			return status === 'degraded' ? 'warn' : 'bad'
		},

		/**
		 * A whole number in the viewer's locale.
		 *
		 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
		 * @param {number} value The number
		 * @return {string} The number to show
		 */
		formatNumber(value) {
			return Number(value).toLocaleString()
		},
	},
}
</script>

<style scoped lang="scss">
.monitoring-overview {
	display: flex;
	flex-direction: column;
	gap: 20px;
}

.monitoring-overview__hint {
	font-size: 14px;
	color: var(--color-text-maxcontrast);
	margin: 0 0 0 8px;
}

.monitoring-overview__table {
	width: 100%;
	border-collapse: collapse;
	font-size: 14px;

	th {
		text-align: start;
		font-weight: 600;
		color: var(--color-text-maxcontrast);
		padding: 10px 12px;
		background: var(--color-background-hover);
	}

	td {
		padding: 10px 12px;
		border-top: 1px solid var(--color-border);
	}
}

.monitoring-overview__pill {
	display: inline-block;
	padding: 3px 10px;
	border-radius: var(--border-radius-pill);
	font-size: 13px;
	font-weight: 600;
	white-space: nowrap;

	&--good {
		background: var(--color-success-hover, var(--color-success));
		color: var(--color-success-text, var(--color-main-text));
	}

	&--warn {
		background: var(--color-warning-hover, var(--color-warning));
		color: var(--color-warning-text, var(--color-main-text));
	}

	&--bad {
		background: var(--color-error-hover, var(--color-error));
		color: var(--color-error-text, var(--color-main-text));
	}

	&--neutral {
		background: var(--color-background-dark);
		color: var(--color-main-text);
	}
}

.monitoring-overview__tiles {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
	gap: 12px;
	margin-bottom: 12px;
}

.monitoring-overview__tile {
	display: flex;
	flex-direction: column;
	gap: 4px;
	padding: 14px 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.monitoring-overview__tile-label {
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.monitoring-overview__tile-value {
	font-size: 24px;
	font-weight: 700;
}

.monitoring-overview__facts {
	th {
		width: 1%;
		white-space: nowrap;
		background: transparent;
	}

	td {
		overflow-wrap: anywhere;
	}

	code {
		white-space: normal;
		word-break: break-all;
	}
}
</style>
