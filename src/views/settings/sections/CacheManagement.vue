<template>
	<div>
		<SettingsSection
			:name="t('openregister', 'Cache management')"
			:description="
				t(
					'openregister',
					'Monitor and manage API caching for better performance',
				)
			"
			:loading="loadingCache"
			:loadingMessage="t('openregister', 'Loading cache statistics…')">
			<template #actions>
				<NcButton
					variant="secondary"
					:disabled="loading || clearingCache || loadingCache"
					@click="loadCacheStats">
					<template #icon>
						<NcLoadingIcon v-if="loadingCache" :size="20" />
						<Refresh v-else :size="20" />
					</template>
					{{ t('openregister', 'Refresh') }}
				</NcButton>
				<NcButton
					variant="error"
					:disabled="
						loading
						|| clearingCache
						|| loadingCache
						|| cacheStats.unavailable
					"
					@click="showClearCacheDialog">
					<template #icon>
						<NcLoadingIcon v-if="clearingCache" :size="20" />
						<Delete v-else :size="20" />
					</template>
					{{ t('openregister', 'Clear cache') }}
				</NcButton>
			</template>

			<!-- Cache Unavailable Message -->
			<div v-if="cacheStats.unavailable" class="cache-unavailable">
				<div class="unavailable-message">
					<h4>
						⚠️ {{ t('openregister', 'Cache statistics unavailable') }}
					</h4>
					<p>
						{{
							t(
								'openregister',
								'Cache monitoring is not available. This can happen when:',
							)
						}}
					</p>
					<ul>
						<li>
							{{
								t(
									'openregister',
									'Cache systems are not properly configured',
								)
							}}
						</li>
						<li>
							{{
								t(
									'openregister',
									'Statistics collection is disabled for performance reasons',
								)
							}}
						</li>
						<li>
							{{
								t(
									'openregister',
									'Cache backends do not support statistics',
								)
							}}
						</li>
					</ul>
					<div v-if="cacheStats.errorMessage" class="error-details">
						<strong>{{
							t('openregister', 'Technical details:')
						}}</strong>
						{{ cacheStats.errorMessage }}
					</div>
					<p class="performance-note">
						<strong>{{ t('openregister', 'Note:') }}</strong>
						{{
							t(
								'openregister',
								'This is normal. Storing cache metadata in database tables would slow the system down. The caches work, but detailed statistics are not collected.',
							)
						}}
					</p>
				</div>
			</div>

			<div v-else class="cache-content">
				<!-- Cache Overview -->
				<div class="cache-overview">
					<div class="cache-overview-cards">
						<div class="cache-overview-card">
							<h4>📈 {{ t('openregister', 'Hit rate') }}</h4>
							<div class="cache-metric">
								<span class="metric-value" :class="hitRateClass"
									>{{
										cacheStats.overview.overallHitRate.toFixed(
											1,
										)
									}}%</span
								>
								<span class="metric-label">{{
									t('openregister', 'Overall success')
								}}</span>
							</div>
						</div>
						<div class="cache-overview-card">
							<h4>💾 {{ t('openregister', 'Total size') }}</h4>
							<div class="cache-metric">
								<span class="metric-value">{{
									formatBytes(cacheStats.overview.totalCacheSize)
								}}</span>
								<span class="metric-label">{{
									t('openregister', 'Memory used')
								}}</span>
							</div>
						</div>
						<div class="cache-overview-card">
							<h4>🗃️ {{ t('openregister', 'Entries') }}</h4>
							<div class="cache-metric">
								<span class="metric-value">{{
									cacheStats.overview.totalCacheEntries.toLocaleString()
								}}</span>
								<span class="metric-label">{{
									t('openregister', 'Cache items')
								}}</span>
							</div>
						</div>
						<div class="cache-overview-card">
							<h4>⚡ {{ t('openregister', 'Performance') }}</h4>
							<div class="cache-metric">
								<span class="metric-value performance-gain"
									>{{
										cacheStats.performance.performanceGain.toFixed(
											0,
										)
									}}×</span
								>
								<span class="metric-label">{{
									t('openregister', 'Speed boost')
								}}</span>
							</div>
						</div>
					</div>
				</div>

				<!-- Cache Services Details -->
				<div class="cache-services">
					<h4>🔧 {{ t('openregister', 'Cache services') }}</h4>
					<div class="cache-services-grid">
						<div
							v-for="service in cacheServices"
							:key="service.key"
							class="cache-service-card">
							<h5>{{ service.name }}</h5>
							<div class="service-stats">
								<div class="service-stat">
									<span class="stat-label">{{
										t('openregister', 'Entries:')
									}}</span>
									<span class="stat-value">{{
										(
											cacheStats.services[service.key].entries
											|| 0
										).toLocaleString()
									}}</span>
								</div>
								<div class="service-stat">
									<span class="stat-label">{{
										t('openregister', 'Hit rate:')
									}}</span>
									<span
										class="stat-value"
										:class="
											getHitRateClass(
												getServiceHitRate(
													cacheStats.services[service.key],
												),
											)
										">
										{{
											getServiceHitRate(
												cacheStats.services[service.key],
											).toFixed(1)
										}}%
									</span>
								</div>
								<div class="service-stat">
									<span class="stat-label">{{
										t('openregister', 'Memory:')
									}}</span>
									<span class="stat-value">{{
										formatBytes(
											cacheStats.services[service.key]
												.memoryUsage || 0,
										)
									}}</span>
								</div>
							</div>
						</div>

						<!-- Distributed Cache -->
						<div class="cache-service-card">
							<h5>{{ t('openregister', 'Distributed cache') }}</h5>
							<div class="service-stats">
								<div class="service-stat">
									<span class="stat-label">{{
										t('openregister', 'Backend:')
									}}</span>
									<span class="stat-value">{{
										getDistributedCacheBackend()
									}}</span>
								</div>
								<div class="service-stat">
									<span class="stat-label">{{
										t('openregister', 'Status:')
									}}</span>
									<span
										class="stat-value"
										:class="
											cacheStats.distributed.available
												? 'status-enabled'
												: 'status-disabled'
										">
										{{
											cacheStats.distributed.available
												? t('openregister', 'Available')
												: t('openregister', 'Unavailable')
										}}
									</span>
								</div>
							</div>
						</div>
					</div>
				</div>

				<!-- Performance Metrics -->
				<div class="cache-performance">
					<h4>📊 {{ t('openregister', 'Performance metrics') }}</h4>
					<div class="performance-table-container">
						<table class="performance-table">
							<thead>
								<tr>
									<th scope="col" class="performance-table-header">
										{{ t('openregister', 'Metric') }}
									</th>
									<th scope="col" class="performance-table-header">
										{{ t('openregister', 'Current') }}
									</th>
									<th scope="col" class="performance-table-header">
										{{ t('openregister', 'Target') }}
									</th>
									<th scope="col" class="performance-table-header">
										{{ t('openregister', 'Status') }}
									</th>
								</tr>
							</thead>
							<tbody>
								<tr class="performance-table-row">
									<td class="performance-table-label">
										{{ t('openregister', 'Average hit time') }}
									</td>
									<td class="performance-table-value">
										{{
											formatMilliseconds(
												cacheStats.performance
													.averageHitTime,
											)
										}}
									</td>
									<td class="performance-table-value">
										&lt; {{ formatMilliseconds(5) }}
									</td>
									<td
										class="performance-table-value"
										:class="
											cacheStats.performance.averageHitTime < 5
												? 'status-enabled'
												: 'status-warning'
										">
										{{
											cacheStats.performance.averageHitTime < 5
												? '✓ ' + t('openregister', 'Good')
												: '⚠ ' + t('openregister', 'Slow')
										}}
									</td>
								</tr>
								<tr class="performance-table-row">
									<td class="performance-table-label">
										{{ t('openregister', 'Average miss time') }}
									</td>
									<td class="performance-table-value">
										{{
											formatMilliseconds(
												cacheStats.performance
													.averageMissTime,
											)
										}}
									</td>
									<td class="performance-table-value">
										&lt; {{ formatMilliseconds(500) }}
									</td>
									<td
										class="performance-table-value"
										:class="
											cacheStats.performance.averageMissTime
											< 500
												? 'status-enabled'
												: 'status-error'
										">
										{{
											cacheStats.performance.averageMissTime
											< 500
												? '✓ ' + t('openregister', 'Good')
												: '❌ ' + t('openregister', 'Slow')
										}}
									</td>
								</tr>
								<tr class="performance-table-row">
									<td class="performance-table-label">
										{{ t('openregister', 'Overall hit rate') }}
									</td>
									<td class="performance-table-value">
										{{
											cacheStats.overview.overallHitRate.toFixed(
												1,
											)
										}}%
									</td>
									<td class="performance-table-value">
										≥
										{{ cacheStats.performance.optimalHitRate }}%
									</td>
									<td
										class="performance-table-value"
										:class="
											getHitRateClass(
												cacheStats.overview.overallHitRate,
											)
										">
										{{
											getHitRateText(
												cacheStats.overview.overallHitRate,
											)
										}}
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>

				<!-- Cache Warmup Schedule -->
				<div class="cache-warmup">
					<h4>{{ t('openregister', 'Cache warmup schedule') }}</h4>
					<p class="warmup-description">
						{{
							t(
								'openregister',
								'Automatic cache warmup prevents cold-start delays. A background job fills the caches at the configured interval.',
							)
						}}
					</p>
					<div class="warmup-controls">
						<div class="warmup-select">
							<label for="warmup-interval">{{
								t('openregister', 'Warmup interval:')
							}}</label>
							<NcSelect
								:inputLabel="t('openregister', 'Warmup interval')"
								inputId="warmup-interval"
								:modelValue="selectedWarmupOption"
								:options="warmupIntervalOptions"
								:clearable="false"
								:disabled="savingWarmupInterval"
								label="label"
								trackBy="value"
								@update:modelValue="onWarmupIntervalChange" />
						</div>
						<div class="warmup-actions">
							<NcButton
								variant="secondary"
								:disabled="warmingUpCache || savingWarmupInterval"
								@click="triggerWarmup">
								<template #icon>
									<NcLoadingIcon
										v-if="warmingUpCache"
										:size="20" />
									<Refresh v-else :size="20" />
								</template>
								{{
									warmingUpCache
										? t('openregister', 'Warming up…')
										: t('openregister', 'Run now')
								}}
							</NcButton>
						</div>
					</div>
					<p v-if="warmupLastRun" class="warmup-last-run">
						{{
							t('openregister', 'Last warmup: {date}', {
								date: formatDate(warmupLastRun),
							})
						}}
					</p>
				</div>

				<div class="cache-footer">
					<p class="cache-updated">
						{{
							t('openregister', 'Last updated: {date}', {
								date: formatDate(cacheStats.lastUpdated),
							})
						}}
					</p>
				</div>
			</div>
		</SettingsSection>

		<!-- Clear Cache Confirmation Dialog -->
		<ClearCacheDialog
			v-if="showClearCacheConfirmation"
			:open="showClearCacheConfirmation"
			:clearing="clearingCache"
			:cacheType="clearCacheType"
			@update:cacheType="clearCacheType = $event"
			@closing="hideClearCacheDialog"
			@confirm="performClearCache" />
	</div>
</template>

<script>
import { getCanonicalLocale, translate as t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon, NcSelect } from '@nextcloud/vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import SettingsSection from '../../../components/shared/SettingsSection.vue'
import ClearCacheDialog from '../../../dialogs/settings/ClearCacheDialog.vue'
import { binarySize } from '../../../services/byteSize.js'
import { settingsSectionState } from './settingsSectionState.js'

/**
 * The cache services with a card of their own: the key of their statistics
 * and the card title.
 */
const CACHE_SERVICES = [
	{ key: 'object', name: t('openregister', 'Object cache') },
	{ key: 'schema', name: t('openregister', 'Schema cache') },
	{ key: 'facet', name: t('openregister', 'Facet cache') },
]

export default {
	name: 'CacheManagement',

	components: {
		SettingsSection,
		ClearCacheDialog,
		NcButton,
		NcLoadingIcon,
		NcSelect,
		Refresh,
		Delete,
	},

	mixins: [settingsSectionState],

	computed: {
		/**
		 * The cache services shown as a card, for display.
		 *
		 * @spec exclude UI plumbing — static card layout
		 * @return {Array<object>}
		 */
		cacheServices() {
			return CACHE_SERVICES
		},

		/**
		 * Cache statistics from the settings store, for display.
		 *
		 * @spec exclude UI plumbing — derived view state from the store
		 * @return {object}
		 */
		cacheStats() {
			return this.settingsStore.cacheStats
		},

		/**
		 * Whether cache stats are loading, for spinner display.
		 *
		 * @spec exclude UI plumbing — derived view state from the store
		 * @return {boolean}
		 */
		loadingCache() {
			return this.settingsStore.loadingCache
		},

		/**
		 * Whether the cache is currently being cleared, for display.
		 *
		 * @spec exclude UI plumbing — derived view state from the store
		 * @return {boolean}
		 */
		clearingCache() {
			return this.settingsStore.clearingCache
		},

		/**
		 * Whether the clear-cache confirmation is showing, for display.
		 *
		 * @spec exclude UI plumbing — derived dialog visibility state
		 * @return {boolean}
		 */
		showClearCacheConfirmation() {
			return this.settingsStore.showClearCacheConfirmation
		},

		clearCacheType: {
			/**
			 * Read the selected clear-cache type from the store.
			 *
			 * @spec exclude UI plumbing — computed getter proxies the store
			 * @return {string}
			 */
			get() {
				return this.settingsStore.clearCacheType
			},

			/**
			 * Write the selected clear-cache type to the store.
			 *
			 * @param {string} value The new clear-cache type.
			 * @spec exclude UI plumbing — computed setter proxies the store
			 * @return {void}
			 */
			set(value) {
				this.settingsStore.clearCacheType = value
			},
		},

		/**
		 * Get CSS class for overall hit rate
		 *
		 * @spec exclude UI plumbing — derived row-styling helper
		 * @return {string} CSS class name
		 */
		hitRateClass() {
			return this.getHitRateClass(
				this.cacheStats.overview?.overallHitRate || 0,
			)
		},

		/**
		 * Whether a cache warmup is in progress, for display.
		 *
		 * @spec exclude UI plumbing — derived view state from the store
		 * @return {boolean}
		 */
		warmingUpCache() {
			return this.settingsStore.warmingUpCache
		},

		/**
		 * Whether the warmup interval is being saved, for display.
		 *
		 * @spec exclude UI plumbing — derived view state from the store
		 * @return {boolean}
		 */
		savingWarmupInterval() {
			return this.settingsStore.savingWarmupInterval
		},

		/**
		 * Timestamp of the last warmup run, for display.
		 *
		 * @spec exclude UI plumbing — derived view state from the store
		 * @return {(string|null)}
		 */
		warmupLastRun() {
			return this.settingsStore.warmupLastRun
		},

		/**
		 * Selectable warmup-interval options for the dropdown.
		 *
		 * @spec exclude UI plumbing — static select-option list
		 * @return {Array<object>}
		 */
		warmupIntervalOptions() {
			return [
				{ label: t('openregister', 'Disabled'), value: 0 },
				{ label: t('openregister', 'Every 15 minutes'), value: 900 },
				{ label: t('openregister', 'Every 30 minutes'), value: 1800 },
				{ label: t('openregister', 'Every hour'), value: 3600 },
				{ label: t('openregister', 'Every 6 hours'), value: 21600 },
				{ label: t('openregister', 'Every 24 hours'), value: 86400 },
			]
		},

		/**
		 * Currently selected warmup-interval option, for display.
		 *
		 * @spec exclude UI plumbing — derived select-value state
		 * @return {object}
		 */
		selectedWarmupOption() {
			const interval = this.settingsStore.warmupInterval
			return (
				this.warmupIntervalOptions.find((o) => o.value === interval)
				|| this.warmupIntervalOptions[3]
			)
		},
	},

	/**
	 * Lifecycle hook: load the warmup interval setting on mount.
	 *
	 * @spec exclude UI plumbing — view-mount data fetch for display only
	 * @return {void}
	 */
	mounted() {
		this.settingsStore.loadWarmupInterval()
	},

	methods: {
		/**
		 * A duration in milliseconds with the unit written in the reader's locale.
		 *
		 * @param {number} value Milliseconds.
		 * @return {string}
		 */
		formatMilliseconds(value) {
			return new Intl.NumberFormat(getCanonicalLocale(), {
				style: 'unit',
				unit: 'millisecond',
				unitDisplay: 'short',
			}).format(Number(value) || 0)
		},

		/**
		 * Load cache statistics
		 *
		 * @spec exclude UI plumbing — delegates to the settings store
		 * @return {void}
		 */
		loadCacheStats() {
			this.settingsStore.loadCacheStats()
		},

		/**
		 * Show clear cache dialog
		 *
		 * @spec exclude UI plumbing — dialog visibility toggle via store
		 * @return {void}
		 */
		showClearCacheDialog() {
			this.settingsStore.showClearCacheDialog()
		},

		/**
		 * Hide clear cache dialog
		 *
		 * @spec exclude UI plumbing — dialog visibility toggle via store
		 * @return {void}
		 */
		hideClearCacheDialog() {
			this.settingsStore.hideClearCacheDialog()
		},

		/**
		 * Perform cache clearing
		 *
		 * @spec exclude UI plumbing — action delegates to the settings store
		 * @return {void}
		 */
		performClearCache() {
			this.settingsStore.performClearCache()
		},

		formatBytes: binarySize,

		/**
		 * Get service hit rate
		 *
		 * @param {object} service Service stats object
		 * @spec exclude UI plumbing — pure presentation helper
		 * @return {number} Hit rate percentage
		 */
		getServiceHitRate(service) {
			if (!service || !service.hits || !service.requests) {
				return 0
			}
			return (service.hits / service.requests) * 100
		},

		/**
		 * Get CSS class for hit rate
		 *
		 * @param {number} hitRate Hit rate percentage
		 * @spec exclude UI plumbing — pure presentation helper
		 * @return {string} CSS class name
		 */
		getHitRateClass(hitRate) {
			if (hitRate >= 80) return 'status-enabled'
			if (hitRate >= 60) return 'status-warning'
			return 'status-error'
		},

		/**
		 * Get hit rate text
		 *
		 * @param {number} hitRate Hit rate percentage
		 * @spec exclude UI plumbing — pure presentation helper
		 * @return {string} Status text
		 */
		getHitRateText(hitRate) {
			if (hitRate >= 80) return '✓ Excellent'
			if (hitRate >= 60) return '⚠ Good'
			return '❌ Poor'
		},

		/**
		 * Get distributed cache backend name
		 *
		 * @spec exclude UI plumbing — pure presentation helper
		 * @return {string} Backend name
		 */
		getDistributedCacheBackend() {
			if (!this.cacheStats.distributed) {
				return 'Unknown'
			}
			return this.cacheStats.distributed.backend || 'File'
		},

		/**
		 * Handle warmup interval change
		 *
		 * @param {object} option Selected option
		 * @spec exclude UI plumbing — delegates to the settings store
		 * @return {void}
		 */
		onWarmupIntervalChange(option) {
			if (option) {
				this.settingsStore.saveWarmupInterval(option.value)
			}
		},

		/**
		 * Trigger manual cache warmup
		 *
		 * @spec exclude UI plumbing — action delegates to the settings store
		 * @return {void}
		 */
		triggerWarmup() {
			this.settingsStore.warmupNamesCache()
		},

		/**
		 * Format date for display
		 *
		 * @param {string|null} dateString ISO date string
		 * @spec exclude UI plumbing — pure presentation helper
		 * @return {string} Formatted date
		 */
		formatDate(dateString) {
			if (!dateString) return 'Never'

			try {
				const date = new Date(dateString)
				return date.toLocaleString()
			} catch {
				return 'Invalid date'
			}
		},
	},
}
</script>

<style scoped lang="scss">
@use './sectionStyles.scss' as *;
@use '../../../styles/views.scss' as *;

/* SettingsSection handles all action button positioning and spacing */

.cache-unavailable {
	background: rgba(var(--color-warning), 0.1);
	border: 1px solid var(--color-warning);
	border-radius: var(--border-radius-large);
	padding: 20px;
	margin-bottom: 20px;
}

.unavailable-message h4 {
	color: var(--color-warning);
	margin: 0 0 12px 0;
}

.unavailable-message p {
	margin: 8px 0;
	color: var(--color-text-light);
}

.unavailable-message ul {
	margin: 8px 0 8px 20px;
	color: var(--color-text-maxcontrast);
}

.error-details {
	background: var(--color-background-dark);
	padding: 8px 12px;
	border-radius: var(--border-radius);
	margin: 12px 0;
	font-family: monospace;
	font-size: 12px;
}

.performance-note {
	background: rgba(var(--color-primary), 0.1);
	border-left: 3px solid var(--color-primary);
	padding: 12px;
	margin: 12px 0 0 0;
}

.cache-content {
	display: flex;
	flex-direction: column;
	gap: 24px;
}

.cache-overview-cards {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
	gap: 16px;
	margin-bottom: 24px;
}

.cache-overview-card {
	background: var(--color-main-background);
	border: 2px solid var(--color-border);
	border-radius: var(--border-radius-large);
	padding: 20px;
	text-align: center;
}

.cache-overview-card h4 {
	margin: 0 0 12px 0;
	font-size: 14px;
	color: var(--color-text-maxcontrast);
}

.cache-metric {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.metric-value {
	font-size: 24px;
	font-weight: bold;
	color: var(--color-text-light);
}

.metric-value.performance-gain {
	color: var(--color-success);
}

.metric-label {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

.cache-services h4 {
	margin: 0 0 16px 0;
	color: var(--color-text-light);
}

.cache-services-grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
	gap: 16px;
}

.cache-service-card {
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	padding: 16px;
}

.cache-service-card h5 {
	margin: 0 0 12px 0;
	color: var(--color-text-light);
}

.service-stats {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

.service-stat {
	display: flex;
	justify-content: space-between;
	align-items: center;
}

.stat-label {
	font-weight: 500;
	color: var(--color-text-maxcontrast);
}

.stat-value {
	color: var(--color-text-light);
}

.cache-performance h4 {
	margin: 0 0 16px 0;
	color: var(--color-text-light);
}

@include figures-table('.performance-table');

.cache-warmup h4 {
	margin: 0 0 8px 0;
	color: var(--color-text-light);
}

.warmup-description {
	color: var(--color-text-maxcontrast);
	margin: 0 0 16px 0;
	font-size: 13px;
}

.warmup-controls {
	display: flex;
	align-items: flex-end;
	gap: 16px;
	flex-wrap: wrap;
}

.warmup-select {
	flex: 0 0 280px;
}

.warmup-select label {
	display: block;
	margin-bottom: 4px;
	font-weight: 500;
	color: var(--color-text-light);
	font-size: 13px;
}

.warmup-last-run {
	color: var(--color-text-maxcontrast);
	font-size: 12px;
	margin: 8px 0 0 0;
}

.cache-footer {
	text-align: center;
	margin-top: 16px;
}

.cache-updated {
	color: var(--color-text-maxcontrast);
	font-size: 12px;
	margin: 0;
}

@include loading-icon;

/* Status classes */
.status-enabled {
	color: var(--color-success) !important;
}

.status-warning {
	color: var(--color-warning) !important;
}

.status-error {
	color: var(--color-error) !important;
}

.status-disabled {
	color: var(--color-text-maxcontrast) !important;
}

@media (max-width: 768px) {
	.cache-overview-cards {
		grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
	}

	.cache-services-grid {
		grid-template-columns: 1fr;
	}
}
</style>
