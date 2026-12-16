<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -->
<template>
	<div class="mail-message-tab">
		<div v-if="loading" class="mail-message-tab__loading">
			<NcLoadingIcon :size="44" />
		</div>

		<TabErrorState
			v-else-if="error"
			:name="t('openregister', 'Failed to load the message')"
			:description="errorMessage" />

		<div v-else-if="message" class="mail-message-tab__message">
			<h3 class="mail-message-tab__subject">
				{{ message.subject || t('openregister', '(no subject)') }}
			</h3>
			<p class="mail-message-tab__meta">
				{{ meta }}
			</p>

			<NcNoteCard
				v-if="message.remoteHeld > 0 && !message.remoteAllowed"
				type="info"
				class="mail-message-tab__held">
				<p>
					{{
						t(
							'openregister',
							'External images and content are blocked to protect your privacy.',
						)
					}}
				</p>
				<NcButton
					variant="secondary"
					:disabled="allowing"
					@click="allowRemote">
					{{ t('openregister', 'Show external content for this message') }}
				</NcButton>
			</NcNoteCard>

			<iframe
				v-if="message.html !== null && message.html !== ''"
				class="mail-message-tab__body"
				sandbox="allow-popups allow-popups-to-escape-sandbox"
				referrerpolicy="no-referrer"
				:title="t('openregister', 'Message body')"
				:src="frameSrc"
				:srcdoc="frameSrc ? undefined : document" />
			<pre v-else class="mail-message-tab__plain">{{
				message.plainText || ''
			}}</pre>
		</div>
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import TabErrorState from '../shared/TabErrorState.vue'
import { fileTab } from './fileTabFetch.js'

/**
 * The document the sandboxed frame renders: the cleaned body behind a content
 * security policy that, while remote references are held, lets nothing leave
 * the message.
 *
 * @param {string} html The cleaned body markup from the server
 * @param {boolean} remoteAllowed Whether the reader allowed remote references
 * @return {string} The frame's document
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */
export function frameDocument(html, remoteAllowed) {
	const policy = remoteAllowed
		? "default-src 'none'; img-src data: cid: https: http:; style-src 'unsafe-inline' https: http:; font-src data: https: http:"
		: "default-src 'none'; img-src data: cid:; style-src 'unsafe-inline'; font-src data:"
	return (
		'<!doctype html><html><head><meta charset="utf-8">'
		+ `<meta http-equiv="Content-Security-Policy" content="${policy}">`
		+ '<meta name="referrer" content="no-referrer">'
		+ '<style>body{font-family:sans-serif;margin:8px;overflow-wrap:anywhere}img{max-width:100%;height:auto}</style>'
		+ `</head><body>${html}</body></html>`
	)
}

/**
 * The Files sidebar tab showing a collected `.eml` message. Remote images and
 * other remote references stay blocked until the reader allows them for this
 * one message; the server records that choice.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */
export default {
	name: 'MailMessageTab',

	components: {
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		TabErrorState,
	},

	mixins: [fileTab('fetchMessage')],

	data() {
		return {
			message: null,
			allowing: false,
		}
	},

	computed: {
		/**
		 * Sender, recipient and date on one line.
		 *
		 * @return {string} The line
		 * @spec exclude display helper, UI plumbing
		 */
		meta() {
			if (!this.message) {
				return ''
			}
			return [this.message.from, this.message.to, this.message.date]
				.filter(Boolean)
				.join(' · ')
		},

		/**
		 * The frame's document.
		 *
		 * @return {string} The document
		 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
		 */
		document() {
			return frameDocument(
				this.message?.html || '',
				this.message?.remoteAllowed === true,
			)
		},

		/**
		 * The frame's own route once the reader allowed remote content: a
		 * `srcdoc` frame inherits the Files page's policy, which blocks every
		 * remote image, so an allowed message is served with its own policy.
		 * Null while remote references are held (the inline document is stricter).
		 *
		 * @return {string|null} The url, or null
		 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
		 */
		frameSrc() {
			if (this.message?.remoteAllowed !== true) {
				return null
			}
			return this.messageUrl('/frame')
		},
	},

	methods: {
		t,

		/**
		 * The message endpoint of the shown file.
		 *
		 * @param {string} suffix What follows `message`
		 * @return {string} The url
		 * @spec exclude url helper, UI plumbing
		 */
		messageUrl(suffix = '') {
			return generateUrl(
				'/apps/openregister/api/files/{fileId}/message' + suffix,
				{ fileId: this.fileId },
			)
		},

		/**
		 * Load the shown message, remote references held unless allowed before.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
		 */
		async fetchMessage() {
			this.message = null
			this.loading = true
			this.error = false
			this.errorMessage = ''
			try {
				const response = await axios.get(this.messageUrl())
				this.message = response.data
			} catch (err) {
				this.error = true
				this.errorMessage = err.response?.data?.error || err.message
			} finally {
				this.loading = false
			}
		},

		/**
		 * Allow remote references for this message; the server records it.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
		 */
		async allowRemote() {
			this.allowing = true
			try {
				const response = await axios.post(this.messageUrl('/remote-content'))
				this.message = response.data
			} catch (err) {
				this.error = true
				this.errorMessage = err.response?.data?.error || err.message
			} finally {
				this.allowing = false
			}
		},
	},
}
</script>

<style scoped lang="scss">
.mail-message-tab {
	padding: 10px;
}

.mail-message-tab__loading {
	display: flex;
	justify-content: center;
	align-items: center;
	min-height: 100px;
}

.mail-message-tab__subject {
	margin: 0 0 4px;
	overflow-wrap: anywhere;
}

.mail-message-tab__meta {
	margin: 0 0 12px;
	font-size: 0.85em;
	color: var(--color-text-maxcontrast);
	overflow-wrap: anywhere;
}

.mail-message-tab__held p {
	margin: 0 0 8px;
}

.mail-message-tab__body {
	width: 100%;
	min-height: 360px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 6px);
	background-color: #fff;
}

.mail-message-tab__plain {
	white-space: pre-wrap;
	overflow-wrap: anywhere;
	font-family: inherit;
	margin: 0;
}
</style>
