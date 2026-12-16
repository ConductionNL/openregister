<template>
	<CnDialog
		:name="
			restore
				? t('openregister', 'Restore a backup')
				: t('openregister', 'Make an encrypted backup')
		"
		size="normal"
		@closing="close">
		<NcNoteCard v-if="errorMessage" type="error">
			<p>{{ errorMessage }}</p>
		</NcNoteCard>
		<NcNoteCard v-if="doneMessage" type="success">
			<p>{{ doneMessage }}</p>
		</NcNoteCard>

		<div v-if="!job" class="instance-backup">
			<div v-if="restore" class="instance-backup__field">
				<label for="instance-backup-file">{{
					t('openregister', 'Backup file')
				}}</label>
				<input
					id="instance-backup-file"
					type="file"
					data-test="file"
					@change="file = $event.target.files[0] || null" />
			</div>

			<NcCheckboxRadioSwitch
				:modelValue="useKey"
				data-test="use-key"
				@update:modelValue="useKey = $event">
				{{ t('openregister', 'Use an export key instead of a passphrase') }}
			</NcCheckboxRadioSwitch>

			<NcSelect
				v-if="useKey"
				v-model="keyId"
				:inputLabel="t('openregister', 'Export key')"
				:options="keyOptions"
				:reduce="(option) => option.id"
				label="label"
				data-test="key" />
			<template v-else>
				<NcPasswordField
					v-model="passphrase"
					autocomplete="new-password"
					:label="t('openregister', 'Passphrase')"
					data-test="passphrase" />
				<NcPasswordField
					v-if="!restore"
					v-model="repeat"
					autocomplete="new-password"
					:label="t('openregister', 'Repeat the passphrase')"
					data-test="repeat" />
				<p
					v-if="passphraseHint"
					class="instance-backup__hint"
					data-test="passphrase-hint">
					{{ passphraseHint }}
				</p>
			</template>

			<NcCheckboxRadioSwitch
				v-if="!restore"
				:modelValue="understood"
				data-test="understood"
				@update:modelValue="understood = $event">
				{{
					t(
						'openregister',
						'I understand that a lost passphrase or export key means this backup can never be opened.',
					)
				}}
			</NcCheckboxRadioSwitch>
		</div>

		<p
			v-else-if="!finished"
			class="instance-backup__progress"
			data-test="progress">
			<NcLoadingIcon :size="20" />
			{{
				restore
					? t('openregister', 'The backup is being restored.')
					: t(
							'openregister',
							'The backup is being made. Keep this dialog open to download it.',
						)
			}}
		</p>

		<template #actions>
			<NcButton data-test="close" @click="close">
				{{ job ? t('openregister', 'Close') : t('openregister', 'Cancel') }}
			</NcButton>
			<NcButton
				v-if="downloadUrl"
				variant="primary"
				:href="downloadUrl"
				data-test="download">
				{{ t('openregister', 'Download') }}
			</NcButton>
			<NcButton
				v-if="!job"
				variant="primary"
				:disabled="!canStart || busy"
				data-test="start"
				@click="start">
				{{
					restore
						? t('openregister', 'Restore')
						: t('openregister', 'Make an encrypted backup')
				}}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
	NcPasswordField,
	NcSelect,
} from '@nextcloud/vue'
import { navigationStore } from '../../store/store.js'

/** The shortest passphrase the server accepts (exchange-encrypted-instance-export D-2). */
const MIN_PASSPHRASE = 12

/** How often a running backup or restore is asked about, in milliseconds. */
const POLL_MS = 2000

/**
 * What the reader chooses: the key or passphrase, the warning and the file.
 *
 * @return {object} The empty choices
 */
function secretState() {
	return {
		useKey: false,
		keyId: null,
		keys: [],
		passphrase: '',
		repeat: '',
		understood: false,
		file: null,
	}
}

/**
 * The job this dialog started and what it said about it.
 *
 * @return {object} The state before anything started
 */
function jobState() {
	return {
		busy: false,
		job: null,
		finished: false,
		errorMessage: '',
		doneMessage: '',
		timer: null,
	}
}

/**
 * Make an encrypted backup of this instance, or restore one (OrConfigurations board:
 * "Back-up maken (versleuteld)", "Back-up terugzetten").
 *
 * The encryption is a passphrase (typed twice for a backup) or an export key of the
 * active organisation. A backup starts only after the administrator confirms that a
 * lost passphrase or key means the backup can never be opened. The passphrase goes
 * to the server once, in the start request; the job itself never holds it.
 *
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/tasks.md
 */
export default {
	name: 'InstanceBackup',
	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		CnDialog,
		NcLoadingIcon,
		NcNoteCard,
		NcPasswordField,
		NcSelect,
	},

	props: {
		/** Restore a backup instead of making one. */
		restore: { type: Boolean, default: false },
	},

	data() {
		return { ...secretState(), ...jobState() }
	},

	computed: {
		keyOptions() {
			return this.keys.map((key) => ({
				id: key.id,
				label: key.fingerprint || key.id,
			}))
		},

		passphraseOk() {
			return (
				this.passphrase.length >= MIN_PASSPHRASE
				&& (this.restore || this.passphrase === this.repeat)
			)
		},

		passphraseHint() {
			if (this.passphrase === '' || this.passphraseOk) {
				return ''
			}

			return t(
				'openregister',
				'A passphrase has at least 12 characters and both fields must match.',
			)
		},

		canStart() {
			const secret = this.useKey ? Boolean(this.keyId) : this.passphraseOk
			if (this.restore) {
				return secret && this.file !== null
			}

			return secret && this.understood
		},

		encryption() {
			return this.useKey
				? { mode: 'key', keyId: this.keyId }
				: { mode: 'passphrase', passphrase: this.passphrase }
		},

		downloadUrl() {
			if (this.restore || !this.finished || this.job?.state !== 'completed') {
				return ''
			}

			return generateUrl(`/apps/openregister/api/instance-sets/${this.job.id}`)
		},
	},

	async mounted() {
		try {
			const response = await axios.get(
				generateUrl('/apps/openregister/api/export-keys'),
			)
			this.keys = response.data?.results || []
		} catch {
			this.keys = []
		}
	},

	beforeUnmount() {
		clearTimeout(this.timer)
	},

	methods: {
		t,

		/**
		 * Start the backup or the restore, then follow its job.
		 *
		 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/tasks.md
		 * @return {Promise<void>}
		 */
		async start() {
			if (!this.canStart) {
				return
			}

			this.busy = true
			this.errorMessage = ''
			try {
				const response = await this.sendStart()
				this.follow(response.data)
			} catch (error) {
				this.fail(error.response?.data?.error || error.message)
			} finally {
				this.busy = false
			}
		},

		/**
		 * Ask about the running job until it completes or fails.
		 *
		 * @spec exclude UI plumbing — polling a bulk job's state.
		 * @return {Promise<void>}
		 */
		async poll() {
			await this.refreshJob()
			if (this.settle()) {
				return
			}

			this.timer = setTimeout(() => this.poll(), POLL_MS)
		},

		/**
		 * Send the start request: the file to restore, or a new backup.
		 *
		 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/tasks.md
		 * @return {Promise<object>} The response naming the queued job
		 */
		sendStart() {
			if (!this.restore) {
				return axios.post(
					generateUrl('/apps/openregister/api/instance-sets'),
					{ encryption: this.encryption },
				)
			}

			const form = new FormData()
			form.append('file', this.file)
			form.append('encryption', JSON.stringify(this.encryption))
			return axios.post(
				generateUrl('/apps/openregister/api/instance-sets/load'),
				form,
			)
		},

		/**
		 * Drop the passphrase now the job is queued, then follow the job.
		 *
		 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/tasks.md
		 * @param {object} job The queued job
		 * @return {void}
		 */
		follow(job) {
			this.passphrase = ''
			this.repeat = ''
			this.job = job
			this.poll()
		},

		/**
		 * Ask the server for the job's state once.
		 *
		 * @spec exclude UI plumbing — polling a bulk job's state.
		 * @return {Promise<void>}
		 */
		async refreshJob() {
			try {
				const response = await axios.get(
					generateUrl(`/apps/openregister/api/bulk-jobs/${this.job.id}`),
				)
				this.job = response.data
			} catch {
				// A missed answer is asked again on the next tick.
			}
		},

		/**
		 * Finish the dialog when the job completed or failed.
		 *
		 * @spec exclude UI plumbing — polling a bulk job's state.
		 * @return {boolean} True when the job is over and polling stops
		 */
		settle() {
			if (this.job.state === 'completed') {
				this.finished = true
				this.doneMessage = this.restore
					? t('openregister', 'The backup is restored.')
					: ''
				return true
			}

			if (this.job.state === 'failed') {
				this.finished = true
				this.fail(this.job.report?.error || '')
				return true
			}

			return false
		},

		fail(reason) {
			this.errorMessage = t(
				'openregister',
				'The backup could not be made or restored: {error}',
				{ error: reason || '' },
			)
		},

		close() {
			clearTimeout(this.timer)
			navigationStore.setModal(null)
		},
	},
}
</script>

<style scoped>
.instance-backup {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.instance-backup__field {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.instance-backup__hint {
	color: var(--color-text-maxcontrast);
}

.instance-backup__progress {
	display: flex;
	align-items: center;
	gap: 8px;
}
</style>
