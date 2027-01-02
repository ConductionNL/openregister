<!--
  OpenRegister "No access" Reference Widget

  Renders the card for a link the viewer may not open, or whose target does
  not exist. The title arrives already translated from the server, and the
  card carries no field of the target.

  @category Reference
  @package  OCA.OpenRegister.Reference
  @license  EUPL-1.2
-->
<template>
	<a
		:href="url"
		class="openregister-no-access-widget"
		target="_blank"
		rel="noopener noreferrer">
		<h3 class="openregister-no-access-widget__title">
			{{ title }}
		</h3>
	</a>
</template>

<script>
export default {
	name: 'NoAccessReferenceWidget',

	props: {
		/**
		 * The full reference, as vue-richtext passes it.
		 */
		reference: {
			type: Object,
			default: () => ({}),
		},
	},

	computed: {
		/**
		 * The card title, already translated by the server.
		 *
		 * @return {string}
		 */
		title() {
			return this.reference?.openGraphObject?.name ?? ''
		},

		/**
		 * The link as it was pasted.
		 *
		 * @return {string}
		 */
		url() {
			return this.reference?.openGraphObject?.link ?? ''
		},
	},
}
</script>

<style scoped>
.openregister-no-access-widget {
	display: block;
	padding: 12px 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	color: var(--color-text-maxcontrast);
	text-decoration: none;
}

.openregister-no-access-widget__title {
	margin: 0;
	font-size: 1em;
	font-weight: bold;
}
</style>
