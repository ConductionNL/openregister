<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Connected accounts, the person-facing half of the OAuth2 credential broker.

 It sits beside CnCredentials rather than inside it. The wallet component lives in
 @conduction/nextcloud-vue, a different repository, and connecting an account is
 broker behaviour whose status vocabulary belongs to this change. Shipping it here
 first means the server that backs it exists before the library that renders it;
 once the shape settles it can move into the library.

 The panel shows an account handle, its granted scopes and its expiry, and never a
 token. There is nothing to hide in the markup, because a token never reaches the
 browser at all: the whole point of the broker is that the secret stays server-side
 and OpenRegister makes the outbound call.

 @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-person-can-connect-see-and-repair-a-connection-from-user-settings
-->
<template>
	<NcAppSettingsSection
		id="oauth2-connections"
		:name="t('openregister', 'Connected accounts')"
		data-testid="oauth2-connections-section">
		<p class="oauth2-connections-section__description">
			{{
				t(
					'openregister',
					'Connect a social or analytics account once. OpenRegister keeps the token and refreshes it, so apps never hold it.',
				)
			}}
		</p>
		<NcNoteCard v-if="error" type="error" data-testid="oauth2-connections-error">
			{{ error }}
		</NcNoteCard>

		<NcLoadingIcon v-if="loading" :size="32" />

		<template v-else>
			<p
				v-if="connections.length === 0"
				class="oauth2-connections__empty"
				data-testid="oauth2-connections-empty">
				{{ t('openregister', 'No accounts are connected yet.') }}
			</p>

			<ul
				v-else
				class="oauth2-connections__list"
				data-testid="oauth2-connections-list">
				<li
					v-for="connection in connections"
					:key="connection.id"
					class="oauth2-connections__item"
					:data-testid="`oauth2-connection-${connection.id}`">
					<div class="oauth2-connections__identity">
						<span class="oauth2-connections__name">{{
							connection.name
						}}</span>
						<span class="oauth2-connections__handle">{{
							handleOf(connection)
						}}</span>
						<span class="oauth2-connections__scopes">{{
							scopesOf(connection)
						}}</span>
						<span class="oauth2-connections__expiry">{{
							expiryOf(connection)
						}}</span>
					</div>

					<span
						class="oauth2-connections__chip"
						:class="`oauth2-connections__chip--${connection.status}`"
						:data-testid="`oauth2-status-${connection.id}`">
						{{ statusLabel(connection.status) }}
					</span>

					<NcButton
						v-if="connection.status !== 'disabled'"
						variant="secondary"
						:disabled="busy"
						:data-testid="`oauth2-reconnect-${connection.id}`"
						@click="reconnect(connection)">
						{{ t('openregister', 'Reconnect') }}
					</NcButton>

					<NcButton
						variant="tertiary"
						:disabled="busy"
						:data-testid="`oauth2-disconnect-${connection.id}`"
						@click="disconnect(connection)">
						{{ t('openregister', 'Disconnect') }}
					</NcButton>
				</li>
			</ul>

			<div class="oauth2-connections__connect">
				<NcSelect
					v-model="chosenProvider"
					:options="providers"
					label="title"
					:inputLabel="t('openregister', 'Provider')"
					:disabled="busy"
					data-testid="oauth2-provider-select" />

				<NcTextField
					v-if="needsInstanceHost"
					v-model="instanceBaseUrl"
					:label="t('openregister', 'Server address')"
					placeholder="https://mastodon.example"
					:disabled="busy"
					data-testid="oauth2-instance-input" />

				<NcButton
					variant="primary"
					:disabled="busy || !chosenProvider"
					data-testid="oauth2-connect-button"
					@click="connect">
					{{ t('openregister', 'Connect account') }}
				</NcButton>
			</div>
		</template>
	</NcAppSettingsSection>
</template>

<script>
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import {
	NcAppSettingsSection,
	NcButton,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'

/**
 * What to tell the person when a start is refused, per HTTP status; `default` for any other.
 *
 * @type {{[status: string]: function(): string}}
 */
const START_FAILURE_MESSAGES = {
	409: () =>
		t(
			'openregister',
			'This provider is not set up on this server yet. Ask your administrator to configure it.',
		),
	502: () =>
		t(
			'openregister',
			"The provider's server did not accept the connection. Try again later.",
		),
	default: () =>
		t(
			'openregister',
			'Could not start the connection. Check the provider and try again.',
		),
}

/**
 * Fetch the caller's credentials and the providers that can be connected.
 *
 * @return {Promise<Array<object>>} The two axios responses.
 */
function fetchCredentialsAndProviders() {
	return Promise.all([
		axios.get(generateUrl('/apps/openregister/api/v1/credentials')),
		axios.get(generateUrl('/apps/openregister/api/v1/credentials/providers')),
	])
}

/**
 * The OAuth2 token-set entries of a credentials answer.
 *
 * @param {object} response The axios response.
 * @return {Array<object>} The entries.
 */
function tokenSetsOf(response) {
	return (response.data?.results ?? []).filter(
		(entry) => entry.kind === 'oauth2-token-set',
	)
}

export default {
	name: 'OAuth2ConnectionsSection',
	components: {
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		NcAppSettingsSection,
		NcTextField,
	},

	data() {
		return {
			loading: true,
			busy: false,
			error: '',
			connections: [],
			providers: [],
			chosenProvider: null,
			instanceBaseUrl: '',
		}
	},

	computed: {
		/**
		 * Whether the chosen provider's API host belongs to the account rather than
		 * to the provider, in which case the person has to say which server.
		 *
		 * @return {boolean} True when a server address is required.
		 *
		 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-person-can-connect-see-and-repair-a-connection-from-user-settings
		 */
		needsInstanceHost() {
			return Boolean(this.chosenProvider?.requiresInstanceBaseUrl)
		},
	},

	async mounted() {
		await this.load()
	},

	methods: {
		t,

		/**
		 * Load the caller's connections and the providers that can be connected.
		 *
		 * @return {Promise<void>} Resolves once both are loaded.
		 *
		 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-person-can-connect-see-and-repair-a-connection-from-user-settings
		 */
		async load() {
			this.loading = true
			this.error = ''
			try {
				const [credentials, providers] = await fetchCredentialsAndProviders()
				this.connections = tokenSetsOf(credentials)
				this.providers = tokenSetsOf(providers)
			} catch {
				this.error = t(
					'openregister',
					'Could not load your connected accounts.',
				)
			}
			this.loading = false
		},

		/**
		 * Start a connection for the chosen provider.
		 *
		 * @return {Promise<void>} Resolves once the browser has been sent onward.
		 *
		 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-person-can-connect-see-and-repair-a-connection-from-user-settings
		 */
		async connect() {
			await this.startFlow({
				provider: this.chosenProvider?.identifier,
				instanceBaseUrl: this.instanceBaseUrl,
			})
		},

		/**
		 * Re-run the flow onto an existing connection, keeping its credential id.
		 *
		 * @param {object} connection The connection to repair.
		 *
		 * @return {Promise<void>} Resolves once the browser has been sent onward.
		 *
		 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-person-can-connect-see-and-repair-a-connection-from-user-settings
		 */
		async reconnect(connection) {
			await this.startFlow({
				provider: connection.provider,
				instanceBaseUrl: connection.instanceBaseUrl ?? '',
				credentialId: connection.id,
			})
		},

		/**
		 * Mark a request as running and clear the last error.
		 *
		 * @spec exclude UI plumbing: busy state
		 * @return {void}
		 */
		beginRequest() {
			this.busy = true
			this.error = ''
		},

		/**
		 * Revoke a connection upstream where possible and disable it locally.
		 *
		 * @param {object} connection The connection to disconnect.
		 *
		 * @return {Promise<void>} Resolves once the list has been reloaded.
		 *
		 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-person-can-connect-see-and-repair-a-connection-from-user-settings
		 */
		/**
		 * The endpoint of one OAuth2 connection.
		 *
		 * @param {{id: string|number}} connection The connection
		 * @return {string} The URL
		 */
		connectionUrl(connection) {
			const route = '/apps/openregister/api/v1/credentials/oauth2/{id}'
			return generateUrl(route, { id: connection.id })
		},

		async disconnect(connection) {
			this.beginRequest()
			try {
				await axios.delete(this.connectionUrl(connection))
				await this.load()
			} catch {
				this.error = t('openregister', 'Could not disconnect this account.')
			}
			this.busy = false
		},

		/**
		 * Ask the server for an authorization URL and follow it.
		 *
		 * @param {object} payload The start parameters.
		 *
		 * @return {Promise<void>} Resolves once the browser has been sent onward.
		 *
		 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-person-can-connect-see-and-repair-a-connection-from-user-settings
		 */
		async startFlow(payload) {
			this.beginRequest()
			try {
				const response = await axios.post(
					generateUrl(
						'/apps/openregister/api/v1/credentials/oauth2/start',
					),
					{ ...payload, returnUrl: window.location.pathname },
				)
				this.navigateTo(response.data.authorizationUrl)
			} catch (error) {
				this.error = this.startFailureMessage(error?.response?.status)
				this.busy = false
			}
		},

		/**
		 * What to tell the person when a start is refused. A missing client (409)
		 * needs an administrator and a refusing server (502) needs time, so neither
		 * sends them to check the provider.
		 *
		 * @param {number|undefined} status The HTTP status of the refusal.
		 *
		 * @return {string} The message.
		 *
		 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
		 */
		startFailureMessage(status) {
			const message =
				START_FAILURE_MESSAGES[status] ?? START_FAILURE_MESSAGES.default
			return message()
		},

		/**
		 * Send the browser to the provider's consent screen.
		 *
		 * A method of its own because it is the one irreversible step in the flow, and
		 * naming it makes the point where control leaves this page explicit rather
		 * than buried in an assignment.
		 *
		 * @param {string} url The authorization URL the server built.
		 *
		 * @return {void}
		 *
		 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-person-can-connect-see-and-repair-a-connection-from-user-settings
		 */
		navigateTo(url) {
			window.location.href = url
		},

		/**
		 * The account handle to show, falling back to a placeholder while pending.
		 *
		 * @param {object} connection The connection.
		 *
		 * @return {string} The handle.
		 *
		 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-person-can-connect-see-and-repair-a-connection-from-user-settings
		 */
		handleOf(connection) {
			return (
				connection.account?.handle || t('openregister', 'Not connected yet')
			)
		},

		/**
		 * The granted scopes, as a readable list.
		 *
		 * @param {object} connection The connection.
		 *
		 * @return {string} The scopes.
		 *
		 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-person-can-connect-see-and-repair-a-connection-from-user-settings
		 */
		scopesOf(connection) {
			return (connection.scopes ?? []).join(', ')
		},

		/**
		 * The expiry, as a locale date, or an empty string when there is none.
		 *
		 * @param {object} connection The connection.
		 *
		 * @return {string} The expiry.
		 *
		 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-person-can-connect-see-and-repair-a-connection-from-user-settings
		 */
		expiryOf(connection) {
			if (!connection.expiresAt) {
				return ''
			}
			return t('openregister', 'Expires {date}', {
				date: new Date(connection.expiresAt).toLocaleString(),
			})
		},

		/**
		 * The label for a connection status.
		 *
		 * @param {string} status The stored status.
		 *
		 * @return {string} The label.
		 *
		 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-a-person-can-connect-see-and-repair-a-connection-from-user-settings
		 */
		statusLabel(status) {
			const labels = {
				pending: t('openregister', 'Pending'),
				active: t('openregister', 'Active'),
				expired: t('openregister', 'Expired'),
				relink_needed: t('openregister', 'Relink needed'),
				disabled: t('openregister', 'Disabled'),
			}
			return labels[status] ?? status
		},
	},
}
</script>

<style scoped>
.oauth2-connections-section__description {
	margin-bottom: calc(var(--default-grid-baseline) * 3);
	color: var(--color-text-maxcontrast);
}

.oauth2-connections__list {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin-bottom: 16px;
}

.oauth2-connections__item {
	display: flex;
	align-items: center;
	gap: 12px;
	padding: 8px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.oauth2-connections__identity {
	display: flex;
	flex-direction: column;
	flex: 1 1 auto;
	min-width: 0;
}

.oauth2-connections__name {
	font-weight: bold;
}

.oauth2-connections__handle,
.oauth2-connections__scopes,
.oauth2-connections__expiry {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.oauth2-connections__chip {
	padding: 2px 10px;
	border-radius: var(--border-radius-pill);
	background-color: var(--color-background-dark);
	font-size: 0.85em;
	white-space: nowrap;
}

.oauth2-connections__chip--active {
	background-color: var(--color-success);
	color: var(--color-primary-text);
}

.oauth2-connections__chip--expired,
.oauth2-connections__chip--relink_needed {
	background-color: var(--color-warning);
	color: var(--color-main-text);
}

.oauth2-connections__chip--disabled {
	background-color: var(--color-background-darker);
	color: var(--color-text-maxcontrast);
}

.oauth2-connections__connect {
	display: flex;
	align-items: flex-end;
	gap: 8px;
	flex-wrap: wrap;
}

.oauth2-connections__empty {
	color: var(--color-text-maxcontrast);
	margin-bottom: 16px;
}
</style>
