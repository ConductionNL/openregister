<template>
	<span v-if="standingIn" class="actionMenuStandInBox">
		<button
			type="button"
			class="actionMenuStandIn"
			:aria-label="t('openregister', 'Actions')"
			aria-haspopup="menu"
			@pointerenter="mountMenu"
			@focus="mountMenu($event, 'focus')"
			@click="mountMenu($event, 'open')">
			<DotsHorizontal :size="20" />
		</button>
	</span>
	<NcActions
		v-else
		:primary="primary"
		:forceName="inline || undefined"
		:inline="inline ? shownActions.length : undefined"
		:menuName="primary || inline ? t('openregister', 'Actions') : undefined">
		<template #icon>
			<DotsHorizontal :size="20" />
		</template>
		<NcActionButton
			v-for="action in shownActions"
			:key="action.label"
			:class="action.class"
			:title="action.title"
			closeAfterClick
			:disabled="action.disabled"
			@click="action.run()">
			<template #icon>
				<component :is="action.icon" :size="20" :class="action.iconClass" />
			</template>
			{{ action.label }}
		</NcActionButton>
	</NcActions>
</template>

<script>
import { NcActionButton, NcActions } from '@nextcloud/vue'
import DotsHorizontal from 'vue-material-design-icons/DotsHorizontal.vue'
import l10nMethods from '../../composables/l10nMethods.js'

/**
 * The element the menu mounts into: the menu replaces the stand-in's box
 * inside the same parent (the table cell), so its trigger is looked up there
 * once it mounts.
 *
 * @param {Event} [event] The pointerenter, focus or click event on the stand-in.
 * @return {Element|null} The stand-in box's parent, or null without one.
 * @spec openspec/changes/archive/2026-12-05-row-action-menus-on-demand/tasks.md#task-1.2
 */
function menuHostOf(event) {
	return event?.currentTarget?.parentElement?.parentElement ?? null
}

/**
 * The real menu's trigger inside the host.
 *
 * @param {Element} host The element the menu mounted into.
 * @return {HTMLElement|null} The menu toggle, else the first button, else null.
 * @spec openspec/changes/archive/2026-12-05-row-action-menus-on-demand/tasks.md#task-1.2
 */
function menuTriggerIn(host) {
	return (
		host.querySelector('.action-item__menutoggle')
		?? host.querySelector('button')
	)
}

/**
 * Hand the stand-in's focus to the real trigger; an activation opens the menu first.
 *
 * @param {HTMLElement} trigger The real menu's trigger.
 * @param {string} mode 'focus' or 'open'.
 * @return {void}
 * @spec openspec/changes/archive/2026-12-05-row-action-menus-on-demand/tasks.md#task-1.2
 */
function activateTrigger(trigger, mode) {
	if (mode === 'open') {
		trigger.click()
	}
	trigger.focus()
}

/**
 * The three-dots menu of a card or a table row.
 *
 * The plain dots menu (a table row's) mounts on demand: until it is pointed
 * at, focused or activated, a button drawn like the menu's own trigger stands
 * in, so a list renders without one closed NcActions (popover, trigger and
 * action vnodes) per row.
 *
 * @spec exclude Presentational wrapper around NcActions; the actions belong to the pages.
 */
export default {
	name: 'ActionMenu',
	components: {
		NcActions,
		NcActionButton,
		DotsHorizontal,
	},

	mixins: [l10nMethods],

	props: {
		/**
		 * Menu entries in display order: `{ label, icon, run }`, optionally
		 * `hidden`, `disabled`, `title`, `class` and `iconClass`.
		 */
		actions: {
			type: Array,
			required: true,
		},

		primary: {
			type: Boolean,
			default: false,
		},

		/** Shows every entry as a named button instead of behind the menu. */
		inline: {
			type: Boolean,
			default: false,
		},

		/**
		 * Mount the plain dots menu at once instead of when it is first
		 * pointed at, focused or activated. Primary and inline menus always
		 * mount at once: they show named buttons, which a stand-in would not
		 * draw the same.
		 */
		eager: {
			type: Boolean,
			default: false,
		},
	},

	data() {
		return {
			/** True once the real menu has been asked for. */
			menuMounted: false,
		}
	},

	computed: {
		shownActions() {
			return this.actions.filter((action) => !action.hidden)
		},

		/**
		 * Whether the stand-in trigger shows instead of the menu.
		 *
		 * @return {boolean} True until the plain menu is first needed.
		 * @spec openspec/changes/archive/2026-12-05-row-action-menus-on-demand/tasks.md#task-1.1
		 */
		standingIn() {
			return !this.eager && !this.primary && !this.inline && !this.menuMounted
		},
	},

	methods: {
		/**
		 * Mount the real menu in place of the stand-in. A pointer only mounts
		 * it, so it is there before the click lands; focus moves on to the
		 * real trigger; an activation (keyboard, assistive technology, a
		 * scripted click) opens the menu and focuses its trigger.
		 *
		 * @param {Event} [event] The pointerenter, focus or click event.
		 * @param {string} [mode] 'focus' or 'open'; nothing for a pointer.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-12-05-row-action-menus-on-demand/tasks.md#task-1.2
		 */
		async mountMenu(event, mode) {
			if (this.menuMounted) {
				return
			}
			const host = menuHostOf(event)
			this.menuMounted = true
			if (!mode || !host) {
				return
			}
			await this.$nextTick()
			const trigger = menuTriggerIn(host)
			if (trigger) {
				activateTrigger(trigger, mode)
			}
		},
	},
}
</script>

<style scoped>
/* Drawn like NcActions' tertiary icon trigger (an inline-block box around a
   flex button), so nothing moves when the menu mounts. */
.actionMenuStandInBox {
	display: inline-block;
}

.actionMenuStandIn {
	display: flex;
	align-items: center;
	justify-content: center;
	box-sizing: border-box;
	width: var(--default-clickable-area);
	height: var(--default-clickable-area);
	min-height: var(--default-clickable-area);
	/* Core's global button rule adds a margin; the menu's trigger has none. */
	margin: 0 !important;
	padding: 1px 0 0;
	border: none;
	border-radius: var(
		--border-radius-element,
		calc(var(--default-clickable-area) / 2)
	);
	background-color: transparent;
	color: var(--color-main-text);
	cursor: pointer;
}

.actionMenuStandIn:hover {
	background-color: var(--color-background-hover);
}

.actionMenuStandIn:focus-visible {
	outline: 2px solid var(--color-main-text);
	box-shadow: 0 0 0 4px var(--color-main-background);
}
</style>
