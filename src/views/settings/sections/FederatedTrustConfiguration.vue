<template>
	<SettingsSection
		id="federated-config-trust"
		:name="t('openregister', 'Shared configuration trust')"
		:description="
			t(
				'openregister',
				'Where shared configuration may be installed from, whose signed bundles this instance accepts, and who may publish or install it.',
			)
		">
		<div class="field-group">
			<NcTextField
				id="federated-trust-sources"
				v-model="trust.sourceAllowlist"
				:label="t('openregister', 'Allowed sources')"
				:disabled="loading || saving" />
			<p class="field-hint">
				{{
					t(
						'openregister',
						'GitHub owners or repositories, separated by commas. An owner covers all of its repositories. An empty list allows every source.',
					)
				}}
			</p>
		</div>

		<div class="field-group">
			<NcTextField
				id="federated-trust-keys"
				v-model="trust.trustedKeys"
				:label="t('openregister', 'Trusted publisher keys')"
				:disabled="loading || saving" />
			<p class="field-hint">
				{{
					t(
						'openregister',
						'Public keys of the instances whose bundles this instance accepts, separated by commas. With no key, every bundle is refused unless unsigned bundles are allowed.',
					)
				}}
			</p>
		</div>

		<div class="field-group">
			<NcCheckboxRadioSwitch
				v-model="trust.allowUnverifiedBundles"
				type="switch"
				:disabled="loading || saving">
				{{ t('openregister', 'Allow bundles that no trusted key signed') }}
			</NcCheckboxRadioSwitch>
		</div>

		<div class="field-group">
			<NcTextField
				id="federated-trust-publish-groups"
				v-model="trust.publishGroups"
				:label="t('openregister', 'Groups that may publish')"
				:disabled="loading || saving" />
			<NcTextField
				id="federated-trust-install-groups"
				v-model="trust.installGroups"
				:label="t('openregister', 'Groups that may install')"
				:disabled="loading || saving" />
			<p class="field-hint">
				{{
					t(
						'openregister',
						'Group IDs, separated by commas. An empty list lets every signed-in user act. Administrators always may.',
					)
				}}
			</p>
		</div>

		<NcButton variant="primary" :disabled="loading || saving" @click="save">
			<template #icon>
				<NcLoadingIcon v-if="saving" :size="20" />
				<Save v-else :size="20" />
			</template>
			{{ t('openregister', 'Save') }}
		</NcButton>

		<div class="field-group public-key">
			<NcTextField
				id="federated-trust-public-key"
				:modelValue="publicKey"
				:label="t('openregister', 'Public key of this instance')"
				readonly />
			<p class="field-hint">
				{{
					t(
						'openregister',
						'Other organisations add this key to trust what this instance publishes.',
					)
				}}
			</p>
			<NcButton
				variant="secondary"
				:disabled="publicKey === ''"
				@click="copyPublicKey">
				<template #icon>
					<ContentCopy :size="20" />
				</template>
				{{ t('openregister', 'Copy to clipboard') }}
			</NcButton>
		</div>
	</SettingsSection>
</template>

<script>
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcTextField,
} from '@nextcloud/vue'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import Save from 'vue-material-design-icons/ContentSave.vue'
import SettingsSection from '../../../components/shared/SettingsSection.vue'

/** The comma-separated text settings, in the order they are saved. */
const TEXT_FIELDS = [
	'sourceAllowlist',
	'trustedKeys',
	'publishGroups',
	'installGroups',
]

/** The trust API: read with GET, one `{field, value}` update per PUT. */
const TRUST_PATH = '/apps/openregister/api/v1/federated-config/trust'

/** This instance's public key. */
const PUBLIC_KEY_PATH = '/apps/openregister/api/v1/federated-config/public-key'

/**
 * A comma-separated list with its entries trimmed and the empty ones dropped.
 *
 * @param {string} text The list as typed
 * @return {string} The normalised list
 */
function normaliseList(text) {
	return (text || '')
		.split(',')
		.map((entry) => entry.trim())
		.filter((entry) => entry !== '')
		.join(',')
}

/**
 * Whether a setting differs from what was last loaded or saved; everything
 * counts as changed while nothing was loaded.
 *
 * @param {object|null} saved The last loaded or saved settings
 * @param {{field: string, value: string|boolean}} setting A setting and its current value
 * @return {boolean} True when it must be sent
 */
function differs(saved, { field, value }) {
	return saved === null || value !== saved[field]
}

/**
 * Send the updates one at a time, in order.
 *
 * @param {Array<{field: string, value: string}>} updates The updates
 * @return {Promise<object|null>} The last response, or null when nothing was sent
 */
async function putUpdates(updates) {
	let last = null
	for (const update of updates) {
		last = await axios.put(generateUrl(TRUST_PATH), update)
	}
	return last
}

/**
 * The trust configuration of federated configuration sharing.
 *
 * Reads and saves the source allowlist, the trusted publisher keys, the
 * unsigned-bundle allowance and the publish/install groups through the
 * federated-config trust API, and shows this instance's public key so another
 * organisation can trust it.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
/**
 * The update for the unverified-bundles switch, when it differs from what was saved.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 * @param {object} saved The settings last loaded or saved
 * @param {boolean} allow Whether the switch is on
 * @return {{field: string, value: string}|null} The update, or null when nothing changed
 */
function unverifiedUpdate(saved, allow) {
	if (!differs(saved, { field: 'allowUnverifiedBundles', value: allow })) {
		return null
	}
	return { field: 'allowUnverifiedBundles', value: allow ? 'true' : '' }
}

/**
 * Read the trust settings and this instance's public key, side by side.
 *
 * @return {Promise<Array<object>>} The two responses, trust settings first.
 */
function fetchTrust() {
	return Promise.all([
		axios.get(generateUrl(TRUST_PATH)),
		axios.get(generateUrl(PUBLIC_KEY_PATH)),
	])
}

export default {
	name: 'FederatedTrustConfiguration',
	components: {
		ContentCopy,
		NcButton,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcTextField,
		Save,
		SettingsSection,
	},

	data() {
		return {
			trust: {
				sourceAllowlist: '',
				trustedKeys: '',
				publishGroups: '',
				installGroups: '',
				allowUnverifiedBundles: false,
			},

			saved: null,
			publicKey: '',
			loading: false,
			saving: false,
		}
	},

	/**
	 * Load the trust configuration and the public key.
	 *
	 * @spec exclude UI plumbing: initial data fetch for display only
	 * @return {Promise<void>}
	 */
	async created() {
		await this.load()
	},

	methods: {
		/**
		 * Read the trust configuration and this instance's public key.
		 *
		 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
		 * @return {Promise<void>}
		 */
		async load() {
			this.loading = true
			try {
				const [trust, key] = await fetchTrust()
				this.apply(trust.data)
				this.publicKey = key.data?.publicKey || ''
			} catch {
				showError(
					this.t('openregister', 'Could not load the trust settings'),
				)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Show a trust configuration as the server returned it.
		 *
		 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
		 * @param {object} data The server's trust configuration
		 * @return {void}
		 */
		apply(data) {
			const trust = {}
			for (const field of TEXT_FIELDS) {
				trust[field] = data?.[field] || ''
			}
			trust.allowUnverifiedBundles = data?.allowUnverifiedBundles === 'true'
			this.trust = trust
			this.saved = { ...trust }
		},

		/**
		 * The settings that differ from what was last loaded or saved, as the
		 * `{field, value}` bodies the trust API takes.
		 *
		 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
		 * @return {Array<{field: string, value: string}>} The updates to send
		 */
		changes() {
			const updates = TEXT_FIELDS.map((field) => ({
				field,
				value: normaliseList(this.trust[field]),
			})).filter((update) => differs(this.saved, update))
			const flag = unverifiedUpdate(
				this.saved,
				this.trust.allowUnverifiedBundles === true,
			)
			if (flag) {
				updates.push(flag)
			}
			return updates
		},

		/**
		 * Save every changed setting, one at a time, and show what the server
		 * holds afterwards.
		 *
		 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
		 * @return {Promise<void>}
		 */
		async save() {
			this.saving = true
			try {
				const last = await putUpdates(this.changes())
				if (last !== null) this.apply(last.data)
				showSuccess(this.t('openregister', 'Trust settings saved'))
			} catch {
				showError(
					this.t('openregister', 'Could not save the trust settings'),
				)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Copy this instance's public key.
		 *
		 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
		 * @return {Promise<void>}
		 */
		async copyPublicKey() {
			try {
				await navigator.clipboard.writeText(this.publicKey)
				showSuccess(this.t('openregister', 'Copied'))
			} catch {
				showError(this.t('openregister', 'Failed to copy to clipboard'))
			}
		},
	},
}
</script>

<style scoped lang="scss">
@use './sectionStyles.scss' as *;

.field-group {
	margin-bottom: 16px;
}

.public-key {
	margin-top: 24px;
}

.field-hint {
	font-size: 14px;
	color: var(--color-text-maxcontrast);
	margin: 4px 0 0;
}
</style>
