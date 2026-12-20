<template>
	<SettingsSection
		id="integration-registry"
		:name="t('openregister', 'Registered integrations')"
		:description="
			t(
				'openregister',
				'Every integration provider registered on this Nextcloud. External integrations go through OpenConnector: use Configure to manage their credentials there.',
			)
		"
		:loading="loading">
		<p v-if="failed" class="integration-registry__error">
			{{ t('openregister', 'Could not load the integrations') }}
		</p>
		<p
			v-else-if="!loading && rows.length === 0"
			class="integration-registry__empty">
			{{ t('openregister', 'No integrations registered yet.') }}
		</p>
		<table v-else-if="rows.length > 0" class="integration-registry__table">
			<thead>
				<tr>
					<th scope="col">
						{{ t('openregister', 'Name') }}
					</th>
					<th scope="col">
						{{ t('openregister', 'Storage') }}
					</th>
					<th scope="col">
						{{ t('openregister', 'Required app') }}
					</th>
					<th scope="col">
						{{ t('openregister', 'Status') }}
					</th>
					<th scope="col">
						{{ t('openregister', 'Actions') }}
					</th>
				</tr>
			</thead>
			<tbody>
				<tr v-for="row in rows" :key="row.id" :data-integration="row.id">
					<td>
						{{ row.label }}
						<code>{{ row.id }}</code>
						<code v-if="row.openConnectorSource">{{
							row.openConnectorSource
						}}</code>
					</td>
					<td>
						<code>{{ row.storage }}</code>
					</td>
					<td>
						<template v-if="row.requiredApp">
							<code>{{ row.requiredApp }}</code>
							<span
								v-if="row.requiredAppOk === false"
								class="integration-registry__badge integration-registry__badge--unavailable">
								{{ t('openregister', 'Not installed') }}
							</span>
						</template>
						<template v-else>
							{{ t('openregister', 'None') }}
						</template>
					</td>
					<td>
						<span
							v-if="row.status"
							class="integration-registry__badge"
							:class="statusClass(row.status)"
							>{{ row.status }}</span
						>
						<span
							v-if="row.authStatus"
							class="integration-registry__badge"
							:class="authClass(row.authStatus)"
							>{{ row.authStatus }}</span
						>
					</td>
					<td class="integration-registry__actions">
						<NcButton
							v-if="row.configureUrl"
							:href="row.configureUrl"
							variant="secondary">
							{{ t('openregister', 'Configure') }}
						</NcButton>
						<NcButton
							v-if="row.testConnectionUrl"
							:href="row.testConnectionUrl"
							target="_blank"
							rel="noopener"
							variant="tertiary">
							{{ t('openregister', 'Test connection') }}
						</NcButton>
					</td>
				</tr>
			</tbody>
		</table>
	</SettingsSection>
</template>

<script>
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { NcButton } from '@nextcloud/vue'
import SettingsSection from '../../../components/shared/SettingsSection.vue'

/** The badge modifier for a provider health status. */
const STATUS_CLASSES = { ok: 'ok', degraded: 'degraded', unavailable: 'unavailable' }

/** The badge modifier for a provider auth status. */
const AUTH_CLASSES = {
	configured: 'ok',
	expired: 'degraded',
	missing: 'unavailable',
}

/**
 * The integration registry on the Integrations tab of the admin page: every
 * registered IntegrationProvider with its storage, required app, health and
 * auth status, and the Configure / Test connection links of an external one.
 * Read from `GET /api/settings/integrations` (administrators only). Until
 * admin-settings-tabs this was a second, PHP-rendered admin form.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-integration-registry-is-a-tab-of-the-page-not-a-second-admin-form
 */
export default {
	name: 'IntegrationRegistry',
	components: {
		NcButton,
		SettingsSection,
	},

	data() {
		return {
			rows: [],
			loading: false,
			failed: false,
		}
	},

	/**
	 * Load the registry.
	 *
	 * @spec exclude UI plumbing: initial data fetch for display only
	 * @return {Promise<void>}
	 */
	async created() {
		await this.load()
	},

	methods: {
		/**
		 * Read the registry rows; a failed read says so instead of showing an empty registry.
		 *
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-integration-registry-is-a-tab-of-the-page-not-a-second-admin-form
		 * @return {Promise<void>}
		 */
		async load() {
			Object.assign(this, { loading: true, failed: false })
			try {
				const response = await axios.get(
					generateUrl('/apps/openregister/api/settings/integrations'),
				)
				const rows = response.data?.rows
				this.rows = Array.isArray(rows) ? rows : []
			} catch {
				this.rows = []
				this.failed = true
			} finally {
				this.loading = false
			}
		},

		/**
		 * The badge class of a health status.
		 *
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-integration-registry-is-a-tab-of-the-page-not-a-second-admin-form
		 * @param {string} status The provider's health status.
		 * @return {string} The class, without a modifier for an unknown status.
		 */
		statusClass(status) {
			const modifier = Object.hasOwn(STATUS_CLASSES, status)
				? STATUS_CLASSES[status]
				: ''
			return modifier ? `integration-registry__badge--${modifier}` : ''
		},

		/**
		 * The badge class of an auth status.
		 *
		 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-integration-registry-is-a-tab-of-the-page-not-a-second-admin-form
		 * @param {string} authStatus The provider's auth status.
		 * @return {string} The class, without a modifier for an unknown status.
		 */
		authClass(authStatus) {
			const modifier = Object.hasOwn(AUTH_CLASSES, authStatus)
				? AUTH_CLASSES[authStatus]
				: ''
			return modifier ? `integration-registry__badge--${modifier}` : ''
		},
	},
}
</script>

<style scoped>
.integration-registry__table {
	width: 100%;
	border-collapse: collapse;
}

.integration-registry__table th,
.integration-registry__table td {
	padding: 6px 10px;
	border-bottom: 1px solid var(--color-border);
	text-align: start;
	vertical-align: top;
}

.integration-registry__table code {
	margin-inline-start: 4px;
}

.integration-registry__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 4px;
}

.integration-registry__badge {
	display: inline-block;
	margin-inline-end: 4px;
	padding: 2px 8px;
	border-radius: var(--border-radius-pill);
	background: var(--color-background-dark);
	color: var(--color-main-text);
	font-weight: 600;
}

.integration-registry__badge--ok {
	background: var(--color-success);
	color: var(--color-primary-element-text);
}

.integration-registry__badge--degraded {
	background: var(--color-warning);
	color: var(--color-main-text);
}

.integration-registry__badge--unavailable {
	background: var(--color-error);
	color: var(--color-primary-element-text);
}

.integration-registry__empty,
.integration-registry__error {
	color: var(--color-text-maxcontrast);
}
</style>
