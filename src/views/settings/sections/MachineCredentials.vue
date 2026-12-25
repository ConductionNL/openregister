<template>
	<SettingsSection
		id="machine-credentials"
		:name="t('openregister', 'Machine credentials')"
		:description="
			t(
				'openregister',
				'Accounts another system uses to call the API. Each one belongs to a group, names a contact and can only do what its grant allows.',
			)
		">
		<form
			class="machine-credentials__form"
			data-test="machine-credential-form"
			@submit.prevent="create">
			<NcTextField
				v-model="form.name"
				:label="t('openregister', 'Name')"
				data-test="mc-name" />
			<NcTextField
				v-model="form.ownerGroup"
				:label="t('openregister', 'Group')"
				data-test="mc-owner-group" />
			<NcTextField
				v-model="form.contactName"
				:label="t('openregister', 'Contact name')"
				data-test="mc-contact-name" />
			<NcTextField
				v-model="form.contactEmail"
				type="email"
				:label="t('openregister', 'Email')"
				data-test="mc-contact-email" />
			<NcTextField
				v-model="form.purpose"
				:label="t('openregister', 'Purpose')"
				data-test="mc-purpose" />
			<NcTextField
				v-model="form.schemas"
				:label="t('openregister', 'Schemas')"
				data-test="mc-schemas" />
			<NcTextField
				v-model="form.expiresAt"
				type="date"
				:label="t('openregister', 'Expires')"
				data-test="mc-expires" />
			<div class="machine-credentials__verbs">
				<NcCheckboxRadioSwitch
					v-for="verb in verbs"
					:key="verb.id"
					:modelValue="form.verbs.includes(verb.id)"
					:data-test="`mc-verb-${verb.id}`"
					@update:modelValue="toggleVerb(verb.id, $event)">
					{{ verb.label }}
				</NcCheckboxRadioSwitch>
			</div>
			<NcButton
				variant="primary"
				type="submit"
				:disabled="saving"
				data-test="mc-create">
				{{ t('openregister', 'Create') }}
			</NcButton>
		</form>

		<p v-if="error" class="machine-credentials__error" data-test="mc-error">
			{{ error }}
		</p>

		<NcNoteCard v-if="issuedToken" type="warning" data-test="mc-token-once">
			<p>
				{{
					t(
						'openregister',
						'This token will only be shown once. Copy it now.',
					)
				}}
			</p>
			<code class="machine-credentials__token" data-test="mc-token">{{
				issuedToken
			}}</code>
		</NcNoteCard>

		<p v-if="state === 'loading'" class="machine-credentials__hint">
			{{ t('openregister', 'Loading…') }}
		</p>
		<p v-else-if="state === 'failed'" class="machine-credentials__hint">
			{{ t('openregister', 'Could not load the machine credentials.') }}
		</p>
		<p v-else-if="accounts.length === 0" class="machine-credentials__hint">
			{{ t('openregister', 'No machine credentials yet.') }}
		</p>
		<table v-else class="machine-credentials__table" data-test="mc-list">
			<thead>
				<tr>
					<th scope="col">{{ t('openregister', 'Name') }}</th>
					<th scope="col">{{ t('openregister', 'Group') }}</th>
					<th scope="col">{{ t('openregister', 'Contact name') }}</th>
					<th scope="col">{{ t('openregister', 'Grant') }}</th>
					<th scope="col">{{ t('openregister', 'Expires') }}</th>
					<th scope="col">{{ t('openregister', 'Last used') }}</th>
					<th scope="col">{{ t('openregister', 'Actions') }}</th>
				</tr>
			</thead>
			<tbody>
				<tr
					v-for="account in accounts"
					:key="account.uid"
					:data-test="`mc-row-${account.uid}`">
					<td>{{ account.name }}</td>
					<td>{{ account.ownerGroup }}</td>
					<td>
						{{ account.contactName }} &lt;{{ account.contactEmail }}&gt;
					</td>
					<td>{{ grantSummary(account) }}</td>
					<td>{{ formatDate(firstToken(account).expiresAt) }}</td>
					<td>{{ formatLastUsed(firstToken(account).lastUsed) }}</td>
					<td>
						<span v-if="account.enabled === false">{{
							t('openregister', 'Revoked')
						}}</span>
						<NcButton
							v-else
							variant="error"
							:data-test="`mc-revoke-${account.uid}`"
							@click="revoke(account)">
							{{ t('openregister', 'Revoke') }}
						</NcButton>
					</td>
				</tr>
			</tbody>
		</table>
	</SettingsSection>
</template>

<script>
import axios from '@nextcloud/axios'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcNoteCard,
	NcTextField,
} from '@nextcloud/vue'
import SettingsSection from '../../../components/shared/SettingsSection.vue'

const ENDPOINT = '/apps/openregister/api/admin/machine-credentials'

/**
 * The grant a form asks for: its verbs, the schemas it names (comma separated)
 * and an expiry at the end of the chosen day, each only when given.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 * @param {object} form The form
 * @return {object} The grant
 */
function grantOf(form) {
	const grant = { verbs: form.verbs }
	const schemas = form.schemas
		.split(',')
		.map((s) => s.trim())
		.filter(Boolean)
	if (schemas.length > 0) {
		grant.schemas = schemas
	}
	if (form.expiresAt !== '') {
		grant.expiresAt = new Date(`${form.expiresAt}T23:59:59`).toISOString()
	}
	return grant
}

/**
 * What a failed request shows: the server's error, else the failure's message.
 *
 * @param {unknown} e The failure
 * @return {string} The text
 */
function failureText(e) {
	return e?.response?.data?.error ?? String(e?.message ?? e)
}

/**
 * Machine credentials an administrator manages: provision a service account
 * with an owner group, contact, purpose and grant, see each one with its
 * expiry and last use, and revoke it.
 *
 * The token is shown once, right after it is created; the list never carries it.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */
export default {
	name: 'MachineCredentials',

	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		NcNoteCard,
		NcTextField,
		SettingsSection,
	},

	data() {
		return {
			/** One of loading | loaded | failed. */
			state: 'loading',
			/** The service accounts. */
			accounts: [],
			/** The token of the credential just created, shown once. */
			issuedToken: '',
			/** The last refusal, as the server worded it. */
			error: '',
			/** Whether a create is in flight. */
			saving: false,
			/** The new credential. */
			form: this.emptyForm(),
		}
	},

	computed: {
		/**
		 * The verbs a grant can carry.
		 *
		 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
		 * @return {Array<{id: string, label: string}>} The verbs
		 */
		verbs() {
			return [
				{ id: 'read', label: t('openregister', 'Read') },
				{ id: 'create', label: t('openregister', 'Create') },
				{ id: 'update', label: t('openregister', 'Update') },
				{ id: 'delete', label: t('openregister', 'Delete') },
			]
		},
	},

	/**
	 * Load the list when the section is created.
	 *
	 * @return {Promise<void>}
	 */
	async created() {
		await this.load()
	},

	methods: {
		t,

		/**
		 * A blank form.
		 *
		 * @spec exclude UI plumbing — a blank form for the template.
		 * @return {object} The form
		 */
		emptyForm() {
			return {
				name: '',
				ownerGroup: '',
				contactName: '',
				contactEmail: '',
				purpose: '',
				schemas: '',
				expiresAt: '',
				verbs: ['read'],
			}
		},

		/**
		 * Read every service account.
		 *
		 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
		 * @return {Promise<void>}
		 */
		async load() {
			try {
				const response = await axios.get(generateUrl(ENDPOINT))
				const results = response?.data?.results
				this.accounts = Array.isArray(results) ? results : []
				this.state = 'loaded'
			} catch {
				this.accounts = []
				this.state = 'failed'
			}
		},

		/**
		 * Switch a verb on the grant on or off.
		 *
		 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
		 * @param {string} verb The verb
		 * @param {boolean} on Whether it is granted
		 * @return {void}
		 */
		toggleVerb(verb, on) {
			const rest = this.form.verbs.filter((v) => v !== verb)
			this.form.verbs = on ? [...rest, verb] : rest
		},

		/**
		 * The request body for the form.
		 *
		 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
		 * @return {object} The body
		 */
		payload() {
			return {
				name: this.form.name,
				ownerGroup: this.form.ownerGroup,
				contactName: this.form.contactName,
				contactEmail: this.form.contactEmail,
				purpose: this.form.purpose,
				grant: grantOf(this.form),
			}
		},

		/**
		 * Create the credential and show its token once.
		 *
		 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
		 * @return {Promise<void>}
		 */
		async create() {
			this.saving = true
			this.error = ''
			this.issuedToken = ''
			try {
				this.issuedToken = await this.issue()
				this.form = this.emptyForm()
				await this.load()
			} catch (e) {
				this.error = failureText(e)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Post the form and answer the token the server issued once.
		 *
		 * @return {Promise<string>} The token, or '' when none came back.
		 */
		async issue() {
			const response = await axios.post(generateUrl(ENDPOINT), this.payload())
			return response?.data?.token ?? ''
		},

		/**
		 * Revoke a service account's credentials.
		 *
		 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
		 * @param {object} account The account
		 * @return {Promise<void>}
		 */
		async revoke(account) {
			this.error = ''
			try {
				await axios.delete(
					generateUrl(`${ENDPOINT}/${encodeURIComponent(account.uid)}`),
				)
				await this.load()
			} catch (e) {
				this.error = failureText(e)
			}
		},

		/**
		 * The account's first token, or an empty one.
		 *
		 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
		 * @param {object} account The account
		 * @return {object} The token
		 */
		firstToken(account) {
			return (Array.isArray(account.tokens) && account.tokens[0]) || {}
		},

		/**
		 * The grant's verbs and schemas in one line.
		 *
		 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
		 * @param {object} account The account
		 * @return {string} The summary
		 */
		grantSummary(account) {
			const grant = this.firstToken(account).grant || {}
			const verbs = (grant.verbs || []).join(', ')
			const schemas = (grant.schemas || []).join(', ')
			return schemas === '' ? verbs : `${verbs} · ${schemas}`
		},

		/**
		 * An ISO date in the viewer's locale.
		 *
		 * @spec exclude UI plumbing — date formatting for display.
		 * @param {string|null} iso The date
		 * @return {string} The date to show
		 */
		formatDate(iso) {
			if (!iso) {
				return ''
			}
			const date = new Date(iso)
			return Number.isNaN(date.getTime())
				? String(iso)
				: date.toLocaleDateString()
		},

		/**
		 * A Unix timestamp in the viewer's locale, or never.
		 *
		 * @spec exclude UI plumbing — time formatting for display.
		 * @param {number|null} timestamp The time
		 * @return {string} The time to show
		 */
		formatLastUsed(timestamp) {
			if (!timestamp) {
				return t('openregister', 'Never')
			}
			return new Date(timestamp * 1000).toLocaleString()
		},
	},
}
</script>

<style scoped lang="scss">
.machine-credentials__form {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
	gap: 8px 16px;
	align-items: end;
	margin-bottom: 16px;
}

.machine-credentials__verbs {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.machine-credentials__hint {
	font-size: 14px;
	color: var(--color-text-maxcontrast);
	margin: 0;
}

.machine-credentials__error {
	color: var(--color-error);
}

.machine-credentials__token {
	display: block;
	word-break: break-all;
	user-select: all;
}

.machine-credentials__table {
	width: 100%;
	border-collapse: collapse;

	th,
	td {
		text-align: start;
		padding: 6px 8px;
		border-bottom: 1px solid var(--color-border);
	}
}
</style>
