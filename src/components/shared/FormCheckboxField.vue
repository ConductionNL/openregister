<template>
	<div class="checkboxField">
		<NcCheckboxRadioSwitch v-bind="$attrs">
			{{ label }}
		</NcCheckboxRadioSwitch>
		<p class="field-hint">
			{{ hint }}
		</p>
	</div>
</template>

<script>
import { NcCheckboxRadioSwitch } from '@nextcloud/vue'

/**
 * A switch of a tabbed edit form with its hint below it. Every attribute
 * and listener goes to NcCheckboxRadioSwitch; `label` is the switch's
 * visible label.
 *
 * @spec exclude Presentational form field shared by the edit modals.
 */
export default {
	name: 'FormCheckboxField',
	components: { NcCheckboxRadioSwitch },
	inheritAttrs: false,

	props: {
		label: { type: String, required: true },
		hint: { type: String, default: '' },
	},
}
</script>

<style lang="scss" scoped>
@use '../../styles/modals.scss' as *;
@include tab-container-column;
</style>
