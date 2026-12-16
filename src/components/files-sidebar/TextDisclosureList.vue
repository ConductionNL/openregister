<template>
	<div class="text-disclosures">
		<h3 class="text-disclosures__title">
			{{ t('openregister', 'Text sent outside this server') }}
		</h3>

		<p v-if="loading" class="text-disclosures__note">
			<NcLoadingIcon :size="20" />
		</p>

		<p
			v-else-if="failed"
			class="text-disclosures__note text-disclosures__note--error">
			{{
				t(
					'openregister',
					'Could not load where the text of this file was sent',
				)
			}}
		</p>

		<p v-else-if="disclosures.length === 0" class="text-disclosures__note">
			{{
				t(
					'openregister',
					'The text of this file was not sent outside this server.',
				)
			}}
		</p>

		<ul v-else class="text-disclosures__list">
			<li
				v-for="(disclosure, index) in disclosures"
				:key="index"
				class="text-disclosures__item">
				<span class="text-disclosures__service">{{
					disclosure.service
				}}</span>
				<span class="text-disclosures__host">{{ disclosure.host }}</span>
				<span class="text-disclosures__meta">
					<time :datetime="disclosure.at">{{
						formatMoment(disclosure.at)
					}}</time>
					<span class="text-disclosures__bytes">{{
						formatSize(disclosure.bytes)
					}}</span>
				</span>
			</li>
		</ul>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcLoadingIcon } from '@nextcloud/vue'

/**
 * Every service outside this Nextcloud that received the text of one file:
 * the service, its host, the moment and the size sent (REQ-ADI-005).
 */
export default {
	name: 'TextDisclosureList',

	components: {
		NcLoadingIcon,
	},

	props: {
		/**
		 * The Nextcloud file id whose disclosures are listed.
		 */
		fileId: {
			type: Number,
			required: true,
		},
	},

	data() {
		return {
			loading: false,
			failed: false,
			disclosures: [],
		}
	},

	watch: {
		fileId: {
			immediate: true,
			/**
			 * Read the disclosures again for every file the sidebar shows.
			 *
			 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-external-call-that-carries-a-documents-text-is-recorded-per-document-req-adi-005
			 */
			handler() {
				this.load()
			},
		},
	},

	methods: {
		t,

		/**
		 * Load the file's disclosures.
		 *
		 * @spec exclude API passthrough of GET /api/files/{fileId}/anonymisation/disclosures, whose contract is tested in FileDisclosuresControllerTest
		 */
		async load() {
			this.loading = true
			this.failed = false
			try {
				const response = await axios.get(this.disclosuresUrl())
				this.disclosures = response.data?.disclosures ?? []
			} catch {
				this.failed = true
				this.disclosures = []
			} finally {
				this.loading = false
			}
		},

		/**
		 * The URL of the file's disclosures.
		 *
		 * @return {string} The URL
		 * @spec exclude API passthrough of GET /api/files/{fileId}/anonymisation/disclosures, whose contract is tested in FileDisclosuresControllerTest
		 */
		disclosuresUrl() {
			return generateUrl(
				'/apps/openregister/api/files/{fileId}/anonymisation/disclosures',
				{ fileId: this.fileId },
			)
		},

		/**
		 * The moment of a disclosure in the reader's locale.
		 *
		 * @param {string} at The ISO 8601 moment
		 * @return {string} The moment as the reader reads dates
		 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-external-call-that-carries-a-documents-text-is-recorded-per-document-req-adi-005
		 */
		formatMoment(at) {
			const moment = new Date(at)
			if (Number.isNaN(moment.getTime())) {
				return at
			}
			return moment.toLocaleString()
		},

		/**
		 * The size sent, in the reader's locale (1024 per step).
		 *
		 * @param {number} bytes The byte count
		 * @return {string} The readable size
		 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-external-call-that-carries-a-documents-text-is-recorded-per-document-req-adi-005
		 */
		formatSize(bytes) {
			const units = ['byte', 'kilobyte', 'megabyte', 'gigabyte']
			let size = Number(bytes) || 0
			let unit = 0
			while (size >= 1024 && unit < units.length - 1) {
				size /= 1024
				unit++
			}
			return new Intl.NumberFormat(undefined, {
				style: 'unit',
				unit: units[unit],
				unitDisplay: 'short',
				maximumFractionDigits: unit === 0 ? 0 : 1,
			}).format(size)
		},
	},
}
</script>

<style scoped lang="scss">
.text-disclosures {
	margin-top: 16px;
	border-top: 1px solid var(--color-border);
	padding-top: 12px;
}

.text-disclosures__title {
	margin: 0 0 8px;
	font-size: 1em;
	font-weight: bold;
}

.text-disclosures__note {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.text-disclosures__note--error {
	color: var(--color-error-text);
}

.text-disclosures__list {
	margin: 0;
	padding: 0;
	list-style: none;
}

.text-disclosures__item {
	display: flex;
	flex-direction: column;
	gap: 2px;
	padding: 8px 0;
	border-bottom: 1px solid var(--color-border-dark);
}

.text-disclosures__item:last-child {
	border-bottom: none;
}

.text-disclosures__service {
	font-weight: bold;
}

.text-disclosures__host {
	font-family: var(--font-face-monospace, monospace);
	word-break: break-all;
}

.text-disclosures__meta {
	display: flex;
	justify-content: space-between;
	gap: 8px;
	color: var(--color-text-maxcontrast);
}
</style>
