<template>
	<div class="viewModeSwitchContainer">
		<!-- eslint-disable @nextcloud/no-deprecated-library-props -- NcRadioGroup migration is a separate change -->
		<NcCheckboxRadioSwitch
			:modelValue="modelValue"
			:title="cardsTitle"
			:buttonVariant="true"
			value="cards"
			name="view_mode_radio"
			type="radio"
			buttonVariantGrouped="horizontal"
			@update:modelValue="$emit('update:modelValue', $event)">
			{{ t('openregister', 'Cards') }}
		</NcCheckboxRadioSwitch>
		<NcCheckboxRadioSwitch
			:modelValue="modelValue"
			:title="tableTitle"
			:buttonVariant="true"
			value="table"
			name="view_mode_radio"
			type="radio"
			buttonVariantGrouped="horizontal"
			@update:modelValue="$emit('update:modelValue', $event)">
			{{ t('openregister', 'Table') }}
		</NcCheckboxRadioSwitch>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcCheckboxRadioSwitch } from '@nextcloud/vue'

/**
 * Switches a list between its cards and its table.
 *
 * @spec exclude Presentational switch shared by the list pages.
 */
export default {
	name: 'ViewModeSwitch',
	components: {
		NcCheckboxRadioSwitch,
	},

	props: {
		modelValue: {
			type: String,
			required: true,
		},

		cardsTitle: {
			type: String,
			required: true,
		},

		tableTitle: {
			type: String,
			required: true,
		},
	},

	emits: ['update:modelValue'],
	methods: {
		t,
	},
}
</script>
