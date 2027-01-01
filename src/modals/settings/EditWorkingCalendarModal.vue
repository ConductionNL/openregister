<template>
	<CnDialog
		v-if="show"
		:name="dialogName"
		size="large"
		:noClose="saving"
		@closing="$emit('close')">
		<div class="calendar-form" data-testid="working-calendar-form">
			<NcNoteCard v-if="error" type="error" :text="error" />

			<!-- The notice is not decoration. Until
			     calendar-change-recomputes-timers lands, editing a rule moves
			     nothing that is already armed, and an administrator who
			     assumes otherwise has silently mis-set every running deadline. -->
			<NcNoteCard
				type="warning"
				:text="
					t(
						'openregister',
						'Deadlines that are already running keep the dates they were given. A change here applies to deadlines started after you save.',
					)
				" />

			<section class="calendar-form__block">
				<h4>{{ t('openregister', 'Identity') }}</h4>
				<NcTextField
					v-model="form.slug"
					:disabled="!isNew"
					:label="t('openregister', 'Slug')"
					:helperText="
						t(
							'openregister',
							'The stable name a timer refers to. It cannot change once deadlines point at it.',
						)
					"
					data-testid="working-calendar-slug" />
				<NcTextField
					v-model="form.title"
					:label="t('openregister', 'Title')"
					data-testid="working-calendar-title" />
				<NcTextField
					v-model="form.organisation"
					:label="t('openregister', 'Organisation')"
					:helperText="
						t(
							'openregister',
							'Leave empty for a calendar every organisation may use.',
						)
					"
					data-testid="working-calendar-organisation" />
				<NcSelect
					v-model="form.timezone"
					:options="timeZoneOptions"
					:inputLabel="t('openregister', 'Time zone')"
					:clearable="false"
					data-testid="working-calendar-timezone" />
			</section>

			<section class="calendar-form__block">
				<h4>{{ t('openregister', 'Working week') }}</h4>
				<div class="calendar-form__weekdays">
					<NcCheckboxRadioSwitch
						v-for="weekday in weekdayOptions"
						:key="weekday.iso"
						:modelValue="form.workingWeekdays.includes(weekday.iso)"
						:data-testid="'working-calendar-weekday-' + weekday.iso"
						@update:modelValue="toggleWeekday(weekday.iso)">
						{{ weekday.label }}
					</NcCheckboxRadioSwitch>
				</div>
				<NcTextField
					v-model="form.hoursPerWorkingDay"
					type="number"
					:label="t('openregister', 'Hours in a working day')"
					:helperText="
						t(
							'openregister',
							'Needed to convert a term in hours into a term in working days.',
						)
					"
					data-testid="working-calendar-hours" />
			</section>

			<section class="calendar-form__block">
				<h4>{{ t('openregister', 'Opening hours') }}</h4>
				<p class="calendar-form__hint">
					{{
						t(
							'openregister',
							'The hours of the day this calendar counts. A deadline in hours only advances while you are open, so a counter that closes over lunch does not count the break. Leave a day empty and it counts from the hour above instead.',
						)
					}}
				</p>

				<div
					v-for="weekday in openWeekdays"
					:key="'hours-' + weekday.iso"
					class="calendar-form__hours"
					:data-testid="'working-calendar-hours-' + weekday.iso">
					<h5 class="calendar-form__weekday">{{ weekday.label }}</h5>

					<div
						v-for="(window, index) in windowsFor(weekday.iso)"
						:key="'window-' + weekday.iso + '-' + index"
						class="calendar-form__row"
						data-testid="working-calendar-window">
						<NcTextField
							v-model="window.start"
							type="time"
							:label="t('openregister', 'Opens at')" />
						<NcTextField
							v-model="window.end"
							type="time"
							:label="t('openregister', 'Closes at')" />
						<CalendarRowButton
							action="remove"
							:label="t('openregister', 'Remove these hours')"
							@click="removeWindow(weekday.iso, index)" />
					</div>

					<CalendarRowButton
						:data-testid="'working-calendar-add-window-' + weekday.iso"
						:label="t('openregister', 'Add hours')"
						@click="addWindow(weekday.iso)" />
				</div>
			</section>

			<section class="calendar-form__block">
				<h4>{{ t('openregister', 'Rules') }}</h4>
				<p class="calendar-form__hint">
					{{
						t(
							'openregister',
							'Rules are computed every year, so the calendar never runs out. A calendar made only of single dates is refused.',
						)
					}}
				</p>

				<div
					v-for="(rule, index) in form.rules"
					:key="'rule-' + index"
					class="calendar-form__row"
					data-testid="working-calendar-rule">
					<NcSelect
						:modelValue="kindOption(rule.kind)"
						:options="kindOptions"
						:inputLabel="t('openregister', 'Kind')"
						:clearable="false"
						label="label"
						@update:modelValue="setRuleKind(index, $event)" />
					<NcTextField
						v-model="rule.name"
						:label="t('openregister', 'Name')" />
					<NcTextField
						v-if="rule.kind === 'easter'"
						v-model="rule.offset"
						type="number"
						:label="t('openregister', 'Days from Easter Sunday')" />
					<template v-else>
						<NcTextField
							v-model="rule.month"
							type="number"
							:label="t('openregister', 'Month')" />
						<NcTextField
							v-model="rule.day"
							type="number"
							:label="t('openregister', 'Day')" />
						<NcSelect
							:modelValue="weekdayOption(rule.shiftWeekday)"
							:options="shiftWeekdayOptions"
							:inputLabel="t('openregister', 'Moves when it falls on')"
							label="label"
							@update:modelValue="setShiftWeekday(index, $event)" />
						<NcTextField
							v-if="rule.shiftWeekday"
							v-model="rule.shiftDays"
							type="number"
							:label="t('openregister', 'Moves by days')" />
					</template>
					<CalendarRowButton
						action="remove"
						:label="t('openregister', 'Remove this rule')"
						@click="removeRule(index)" />
				</div>

				<CalendarRowButton
					data-testid="working-calendar-add-rule"
					:label="t('openregister', 'Add a rule')"
					@click="addRule" />
			</section>

			<section class="calendar-form__block">
				<h4>{{ t('openregister', 'Single closure days') }}</h4>
				<p class="calendar-form__hint">
					{{
						t(
							'openregister',
							'One date that is closed this year only, such as a local anniversary.',
						)
					}}
				</p>

				<div
					v-for="(exception, index) in form.exceptions"
					:key="'exception-' + index"
					class="calendar-form__row"
					data-testid="working-calendar-exception">
					<NcTextField
						v-model="exception.date"
						type="date"
						:label="t('openregister', 'Date')" />
					<NcTextField
						v-model="exception.name"
						:label="t('openregister', 'Why it is closed')" />
					<CalendarRowButton
						action="remove"
						:label="t('openregister', 'Remove this closure day')"
						@click="removeException(index)" />
				</div>

				<CalendarRowButton
					data-testid="working-calendar-add-exception"
					:label="t('openregister', 'Add a closure day')"
					@click="addException" />
			</section>

			<section class="calendar-form__block">
				<h4>{{ t('openregister', 'Preview a year') }}</h4>
				<p class="calendar-form__hint">
					{{
						t(
							'openregister',
							'Runs the rules above without saving, so you can read the dates before you commit to them.',
						)
					}}
				</p>
				<div class="calendar-form__row">
					<NcTextField
						v-model="previewYear"
						type="number"
						:label="t('openregister', 'Year')"
						data-testid="working-calendar-preview-year" />
					<NcButton
						variant="secondary"
						:disabled="previewing"
						data-testid="working-calendar-preview"
						@click="preview">
						<template #icon>
							<NcLoadingIcon v-if="previewing" :size="20" />
							<Calendar v-else :size="20" />
						</template>
						{{ t('openregister', 'Preview') }}
					</NcButton>
				</div>

				<p
					v-if="previewError"
					class="calendar-form__hint calendar-form__hint--bad"
					role="status">
					{{ previewError }}
				</p>

				<ul
					v-else-if="previewDates.length"
					class="calendar-form__preview"
					data-testid="working-calendar-preview-dates">
					<li v-for="entry in previewDates" :key="entry.date">
						<span class="calendar-form__date">{{ entry.date }}</span>
						<span>{{ entry.name }}</span>
					</li>
				</ul>
			</section>

			<TermDiagnosticPanel
				:key="(calendar && calendar.slug) || 'new'"
				:definitionOf="toDefinition"
				:initialSla="initialSla" />
		</div>

		<template #actions>
			<CloseCancelButton
				:label="t('openregister', 'Cancel')"
				:disabled="saving"
				@click="$emit('close')" />
			<SaveButton
				:saving="saving"
				:disabled="saving"
				data-testid="working-calendar-save"
				@click="save" />
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import Calendar from 'vue-material-design-icons/Calendar.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'
import SaveButton from '../../components/shared/SaveButton.vue'
import CalendarRowButton from './CalendarRowButton.vue'
import TermDiagnosticPanel from './TermDiagnosticPanel.vue'

/**
 * Edits one working calendar and previews what its rules mean in a year.
 *
 * The form writes through the objects API like any other client (design D-1):
 * there is no calendar store and no calendar CRUD endpoint, so the validation
 * this form meets is the same validation a script meets. The only endpoint of
 * its own is the preview, which stores nothing.
 *
 * The `observedShift` sub-object is flattened into two fields on the row while
 * it is being edited, because a nested object inside a repeated row is the
 * shape that produced half-written rules in the form this replaces. It is
 * rebuilt on the way out.
 */
/**
 * The IANA zone names this browser knows, with UTC, which some engines list
 * only as an alias. The server checks the choice against PHP's own list.
 *
 * @return {Array<string>} The zone names
 */
function availableTimeZones() {
	const zones =
		typeof Intl.supportedValuesOf === 'function'
			? Intl.supportedValuesOf('timeZone')
			: []
	return zones.includes('UTC') ? [...zones] : ['UTC', ...zones]
}

/**
 * The zone a new calendar starts in: the administrator's own, else UTC.
 *
 * @return {string} An IANA zone name
 */
function initialTimeZone() {
	return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'
}

/**
 * A stored calendar's working weekdays, Monday to Friday when it has none.
 *
 * @param {object} value The stored calendar
 * @return {Array<number>} The ISO weekdays, as a copy
 */
function storedWeekdays(value) {
	return Array.isArray(value.workingWeekdays)
		? [...value.workingWeekdays]
		: [1, 2, 3, 4, 5]
}

/**
 * One stored rule as a form row, its nested shift flattened.
 *
 * @param {object} rule The stored rule
 * @return {object} The form row
 */
function ruleToForm(rule) {
	return {
		kind: rule.kind === 'easter' ? 'easter' : 'fixed',
		name: rule.name || '',
		month: asText(rule.month),
		day: asText(rule.day),
		offset: asText(rule.offset),
		...shiftToForm(rule.observedShift),
	}
}

/**
 * A stored number as a form field's text, empty when it is absent.
 *
 * @param {number|string|null|undefined} value The stored value
 * @return {string} The text
 */
function asText(value) {
	return String(value ?? '')
}

/**
 * A stored rule's observed shift as the form row's two shift fields.
 *
 * @param {object|undefined} shift The stored `observedShift`
 * @return {{shiftWeekday: string, shiftDays: string}} The shift fields
 */
function shiftToForm(shift) {
	return {
		shiftWeekday: shift?.whenWeekday || '',
		shiftDays: asText(shift?.days),
	}
}

/**
 * The windows stored for one weekday: under the first of its keys that holds any.
 *
 * @param {object|undefined} stored The stored map
 * @param {Array<string|number>} keys The weekday's name, ISO number and that number as text
 * @return {Array|undefined} The stored windows
 */
function storedWindows(stored, keys) {
	return keys.map((key) => stored?.[key]).find(Boolean)
}

/**
 * The header fields of a stored calendar, with their defaults.
 *
 * @param {object} value The stored calendar
 * @return {object} The slug, title, organisation and timezone
 */
function headerToForm(value) {
	return {
		slug: value.slug || '',
		title: value.title || '',
		organisation: value.organisation || '',
		timezone: value.timezone || 'UTC',
	}
}

/**
 * One stored exception as a form row.
 *
 * @param {object} entry The stored exception
 * @return {object} The form row
 */
function exceptionToForm(entry) {
	return {
		date: entry.date || '',
		name: entry.name || '',
	}
}

/**
 * The exception rows that have a date, named `exception` when unnamed.
 *
 * @param {Array<object>} exceptions The form rows
 * @return {Array<object>} The exceptions as the engine stores them
 */
function datedExceptions(exceptions) {
	return exceptions
		.filter((entry) => entry.date)
		.map((entry) => ({
			date: entry.date,
			name: entry.name || 'exception',
		}))
}

/**
 * A fixed-date rule from its form row, with its observed shift when one is set.
 *
 * @param {object} rule The form row
 * @return {object} The rule as the engine stores it
 */
function fixedRule(rule) {
	const fixed = {
		kind: 'fixed',
		name: rule.name,
		month: Number(rule.month),
		day: Number(rule.day),
	}

	if (rule.shiftWeekday) {
		fixed.observedShift = {
			whenWeekday: rule.shiftWeekday,
			days: Number(rule.shiftDays),
		}
	}

	return fixed
}

/**
 * The windows of a day that have both a start and an end, as stored.
 *
 * @param {Array<object>} rows The day's rows in the form
 * @return {Array<{start: string, end: string}>} The complete windows
 */
function completeWindows(rows) {
	return rows
		.filter((row) => row.start && row.end)
		.map((row) => ({ start: row.start, end: row.end }))
}

/**
 * The working days a calendar definition yields in a year, from the server.
 *
 * @param {object} calendar The calendar definition
 * @param {number} year The year
 * @return {Promise<Array<string>>} The dates
 */
async function previewDates(calendar, year) {
	const response = await axios.post(
		generateUrl('/apps/openregister/api/v1/flow-timers/calendars/preview'),
		{ calendar, year },
	)
	return response.data?.dates || []
}

/**
 * Create a calendar, or update the existing one.
 *
 * @param {object|null} existing The calendar being edited, null for a new one
 * @param {object} definition The definition to store
 * @return {Promise<void>}
 */
async function storeCalendar(existing, definition) {
	const base = generateUrl(
		'/apps/openregister/api/v1/objects/flow-timers/working-calendar',
	)
	if (existing === null) {
		await axios.post(base, definition)
		return
	}
	const id = existing['@self'].id || existing['@self'].uuid
	await axios.put(`${base}/${id}`, definition)
}

export default {
	name: 'EditWorkingCalendarModal',

	components: {
		Calendar,
		CalendarRowButton,
		CloseCancelButton,
		NcButton,
		NcCheckboxRadioSwitch,
		CnDialog,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		NcTextField,
		SaveButton,
		TermDiagnosticPanel,
	},

	props: {
		show: {
			type: Boolean,
			default: false,
		},

		calendar: {
			type: Object,
			default: null,
		},

		/**
		 * A term the "Try a date" panel starts from, e.g. from a deep link.
		 */
		initialSla: {
			type: Object,
			default: null,
		},
	},

	emits: ['close', 'saved'],

	data() {
		return {
			form: this.blankForm(),
			saving: false,
			error: '',
			previewYear: String(new Date().getFullYear()),
			previewing: false,
			previewError: '',
			previewDates: [],
		}
	},

	computed: {
		/**
		 * Whether this is a calendar that does not exist yet.
		 *
		 * @return {boolean} True when the form creates rather than edits.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		isNew() {
			return !this.calendar || !this.calendar['@self']
		},

		/**
		 * The zones a calendar can count its days in, the current one kept.
		 *
		 * @return {Array<string>} IANA zone names.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-working-calendar-counts-its-days-in-a-named-time-zone
		 */
		timeZoneOptions() {
			const zones = availableTimeZones()
			return zones.includes(this.form.timezone)
				? zones
				: [this.form.timezone, ...zones]
		},

		/**
		 * The dialog's name.
		 *
		 * @return {string} The translated name.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		dialogName() {
			if (this.isNew) {
				return this.t('openregister', 'New working calendar')
			}
			return this.t('openregister', 'Working calendar {slug}', {
				slug: this.form.slug,
			})
		},

		/**
		 * The seven weekdays, ISO numbered.
		 *
		 * @return {Array<object>} Weekday options.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		weekdayOptions() {
			return [
				{ iso: 1, label: this.t('openregister', 'Monday') },
				{ iso: 2, label: this.t('openregister', 'Tuesday') },
				{ iso: 3, label: this.t('openregister', 'Wednesday') },
				{ iso: 4, label: this.t('openregister', 'Thursday') },
				{ iso: 5, label: this.t('openregister', 'Friday') },
				{ iso: 6, label: this.t('openregister', 'Saturday') },
				{ iso: 7, label: this.t('openregister', 'Sunday') },
			]
		},

		/**
		 * The weekday options an observed shift may name, plus "never".
		 *
		 * @return {Array<object>} Options for the shift weekday.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		shiftWeekdayOptions() {
			return [
				{ value: '', label: this.t('openregister', 'It never moves') },
				{ value: 'monday', label: this.t('openregister', 'Monday') },
				{ value: 'tuesday', label: this.t('openregister', 'Tuesday') },
				{ value: 'wednesday', label: this.t('openregister', 'Wednesday') },
				{ value: 'thursday', label: this.t('openregister', 'Thursday') },
				{ value: 'friday', label: this.t('openregister', 'Friday') },
				{ value: 'saturday', label: this.t('openregister', 'Saturday') },
				{ value: 'sunday', label: this.t('openregister', 'Sunday') },
			]
		},

		/**
		 * The rule kinds the engine understands.
		 *
		 * @return {Array<object>} Options for the rule kind.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		/**
		 * The weekdays that can carry opening hours: the ones this calendar
		 * works, and only those.
		 *
		 * The engine refuses a window on a day the calendar does not work
		 * rather than ignoring it, because a dropped window leaves somebody
		 * believing the counter is open on Saturday. Not offering the row is
		 * how the form says the same thing before the save does.
		 *
		 * @return {Array<object>} The working weekdays, in week order.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md
		 */
		openWeekdays() {
			return this.weekdayOptions.filter((weekday) =>
				this.form.workingWeekdays.includes(weekday.iso),
			)
		},

		kindOptions() {
			return [
				{
					value: 'fixed',
					label: this.t('openregister', 'A date every year'),
				},
				{
					value: 'easter',
					label: this.t('openregister', 'Counted from Easter'),
				},
			]
		},
	},

	watch: {
		/**
		 * @param {object} value The calendar being edited.
		 * @spec exclude watcher reloading the form when the parent hands it another calendar
		 */
		calendar: {
			immediate: true,
			/**
			 * @param {object} value The calendar being edited.
			 * @spec exclude watcher body reloading the form when the parent hands it another calendar
			 */
			handler(value) {
				this.form = this.toForm(value)
				this.error = ''
				this.previewError = ''
				this.previewDates = []
			},
		},
	},

	methods: {
		/**
		 * An empty form, for a calendar that does not exist yet.
		 *
		 * @return {object} The blank form state.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		blankForm() {
			return {
				slug: '',
				title: '',
				organisation: '',
				timezone: initialTimeZone(),
				workingWeekdays: [1, 2, 3, 4, 5],
				hoursPerWorkingDay: '8',
				serviceHours: {},
				rules: [],
				exceptions: [],
			}
		},

		/**
		 * The ISO weekday each stored `serviceHours` key names.
		 *
		 * @return {object} Weekday name to ISO number.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md
		 */
		weekdayKeys() {
			return {
				monday: 1,
				tuesday: 2,
				wednesday: 3,
				thursday: 4,
				friday: 5,
				saturday: 6,
				sunday: 7,
			}
		},

		/**
		 * The windows currently held for one weekday.
		 *
		 * @param {number} iso The ISO weekday.
		 * @return {Array<object>} The rows, created on first ask.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md
		 */
		windowsFor(iso) {
			return this.form.serviceHours[iso] || []
		},

		/**
		 * Add one window to a weekday.
		 *
		 * @param {number} iso The ISO weekday.
		 * @return {void}
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md
		 */
		addWindow(iso) {
			this.form.serviceHours = {
				...this.form.serviceHours,
				[iso]: [...this.windowsFor(iso), { start: '09:00', end: '17:00' }],
			}
		},

		/**
		 * Remove one window from a weekday.
		 *
		 * @param {number} iso The ISO weekday.
		 * @param {number} index The row.
		 * @return {void}
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md
		 */
		removeWindow(iso, index) {
			this.form.serviceHours = {
				...this.form.serviceHours,
				[iso]: this.windowsFor(iso).filter((row, at) => at !== index),
			}
		},

		/**
		 * Read a stored `serviceHours` map into the form, keyed by ISO number.
		 *
		 * @param {object|undefined} stored The stored map, keyed by weekday name.
		 * @return {object} The form's map, keyed by ISO weekday.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md
		 */
		serviceHoursToForm(stored) {
			const windows = {}
			for (const [name, iso] of Object.entries(this.weekdayKeys())) {
				const rows = storedWindows(stored, [name, iso, String(iso)])
				if (!Array.isArray(rows) || rows.length === 0) {
					continue
				}

				windows[iso] = rows.map((row) => ({
					start: row.start || '',
					end: row.end || '',
				}))
			}

			return windows
		},

		/**
		 * Build the `serviceHours` map the engine stores.
		 *
		 * An empty map is left OFF the definition rather than written as an
		 * empty object. A calendar that declares none counts hours the way it
		 * always did, and the absence is what says so; an empty object saved
		 * over a calendar that had windows would read the same and mean
		 * something else.
		 *
		 * @return {object|null} The map keyed by weekday name, or null when empty.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md
		 */
		serviceHoursToDefinition() {
			const declared = {}
			for (const [name, iso] of Object.entries(this.weekdayKeys())) {
				const windows = completeWindows(this.windowsFor(iso))
				if (windows.length > 0) declared[name] = windows
			}
			return Object.keys(declared).length === 0 ? null : declared
		},

		/**
		 * Read a stored calendar into the form, flattening each rule's shift.
		 *
		 * @param {object|null} value The stored object, or null for a new one.
		 * @return {object} The form state.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		toForm(value) {
			if (!value) {
				return this.blankForm()
			}

			return {
				...headerToForm(value),
				workingWeekdays: storedWeekdays(value),

				hoursPerWorkingDay: String(value.hoursPerWorkingDay ?? '8'),
				serviceHours: this.serviceHoursToForm(value.serviceHours),
				rules: (value.rules || []).map(ruleToForm),
				exceptions: (value.exceptions || []).map(exceptionToForm),
			}
		},

		/**
		 * Build the object the objects API and the preview both take.
		 *
		 * @return {object} The `working-calendar` definition.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-every-write-of-a-working-calendar-is-validated-the-same-way
		 */
		toDefinition() {
			const definition = {
				slug: this.form.slug.trim(),
				title: this.form.title.trim(),
				timezone: this.form.timezone,
				workingWeekdays: [...this.form.workingWeekdays].sort(
					(a, b) => a - b,
				),

				hoursPerWorkingDay: Number(this.form.hoursPerWorkingDay),
				rules: this.form.rules.map((rule) => this.toRule(rule)),
				exceptions: datedExceptions(this.form.exceptions),
			}

			this.addOptionalFields(definition)
			return definition
		},

		/**
		 * Add the organisation and the service hours to a definition, each
		 * only when the form sets it.
		 *
		 * @param {object} definition The definition being built.
		 * @return {void}
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-every-write-of-a-working-calendar-is-validated-the-same-way
		 */
		addOptionalFields(definition) {
			if (this.form.organisation.trim()) {
				definition.organisation = this.form.organisation.trim()
			}

			const serviceHours = this.serviceHoursToDefinition()
			if (serviceHours) {
				definition.serviceHours = serviceHours
			}
		},

		/**
		 * Rebuild one rule, restoring the nested shift the row flattened.
		 *
		 * @param {object} rule One form row.
		 * @return {object} The rule as the engine stores it.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-every-write-of-a-working-calendar-is-validated-the-same-way
		 */
		toRule(rule) {
			if (rule.kind === 'easter') {
				return {
					kind: 'easter',
					name: rule.name,
					offset: Number(rule.offset),
				}
			}

			return fixedRule(rule)
		},

		/**
		 * Turn a weekday on or off.
		 *
		 * @param {number} iso The ISO weekday.
		 * @return {void}
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		toggleWeekday(iso) {
			if (this.form.workingWeekdays.includes(iso)) {
				this.form.workingWeekdays = this.form.workingWeekdays.filter(
					(day) => day !== iso,
				)
				return
			}

			this.form.workingWeekdays = [...this.form.workingWeekdays, iso]
		},

		/**
		 * The option object a rule kind corresponds to.
		 *
		 * @param {string} kind The stored kind.
		 * @return {object} The matching option.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		kindOption(kind) {
			return (
				this.kindOptions.find((option) => option.value === kind)
				|| this.kindOptions[0]
			)
		},

		/**
		 * The option object a shift weekday corresponds to.
		 *
		 * @param {string} weekday The stored weekday name, or empty.
		 * @return {object} The matching option.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		weekdayOption(weekday) {
			return (
				this.shiftWeekdayOptions.find((option) => option.value === weekday)
				|| this.shiftWeekdayOptions[0]
			)
		},

		/**
		 * Change a rule's kind.
		 *
		 * @param {number} index The row.
		 * @param {object} option The chosen option.
		 * @return {void}
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		setRuleKind(index, option) {
			this.form.rules[index].kind = option?.value || 'fixed'
		},

		/**
		 * Change the weekday on which a rule's date moves.
		 *
		 * @param {number} index The row.
		 * @param {object} option The chosen option.
		 * @return {void}
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		setShiftWeekday(index, option) {
			this.form.rules[index].shiftWeekday = option?.value || ''
		},

		/**
		 * Append an empty rule row.
		 *
		 * @return {void}
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		addRule() {
			this.form.rules.push({
				kind: 'fixed',
				name: '',
				month: '1',
				day: '1',
				offset: '0',
				shiftWeekday: '',
				shiftDays: '-1',
			})
		},

		/**
		 * Drop a rule row.
		 *
		 * @param {number} index The row.
		 * @return {void}
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		removeRule(index) {
			this.form.rules.splice(index, 1)
		},

		/**
		 * Append an empty closure day.
		 *
		 * @return {void}
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		addException() {
			this.form.exceptions.push({ date: '', name: '' })
		},

		/**
		 * Drop a closure day.
		 *
		 * @param {number} index The row.
		 * @return {void}
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		removeException(index) {
			this.form.exceptions.splice(index, 1)
		},

		/**
		 * Ask the server what the unsaved rules mean in a year.
		 *
		 * @return {Promise<void>} Resolves when the preview has been read.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-working-calendars-are-administered-under-nextcloud-admin-settings
		 */
		async preview() {
			this.previewing = true
			this.previewError = ''
			this.previewDates = []
			try {
				this.previewDates = await previewDates(
					this.toDefinition(),
					Number(this.previewYear),
				)
			} catch (error) {
				this.previewError = this.previewFailure(error)
			} finally {
				this.previewing = false
			}
		},

		/**
		 * Why the preview failed: the server's reason, else a general message.
		 *
		 * @param {Error} error The failed request.
		 * @return {string} The message to show.
		 */
		previewFailure(error) {
			return (
				error.response?.data?.error
				|| this.t('openregister', 'The preview could not be computed.')
			)
		},

		/**
		 * Why the save failed. The server's message is the message: a generic
		 * "save failed" would hide the validator's sentence, which names the
		 * rule that is wrong.
		 *
		 * @param {Error} error The failed request.
		 * @return {string} The message to show.
		 */
		saveFailure(error) {
			return (
				error.response?.data?.error
				|| this.t('openregister', 'The calendar could not be saved.')
			)
		},

		/**
		 * Write the calendar through the objects API.
		 *
		 * @return {Promise<void>} Resolves when the save has been attempted.
		 *
		 * @spec openspec/specs/flow-business-timers/spec.md#requirement-every-write-of-a-working-calendar-is-validated-the-same-way
		 */
		async save() {
			this.saving = true
			this.error = ''
			try {
				await storeCalendar(
					this.isNew ? null : this.calendar,
					this.toDefinition(),
				)
				this.$emit('saved')
			} catch (error) {
				this.error = this.saveFailure(error)
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style scoped>
.calendar-form {
	display: flex;
	flex-direction: column;
	gap: 1rem;
	padding: 0 20px 12px 20px;
}

.calendar-form__block {
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
}

.calendar-form__block h4 {
	margin: 0;
	font-size: 1rem;
	color: var(--color-text);
}

.calendar-form__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.9rem;
}

.calendar-form__hint--bad {
	color: var(--color-error);
}

.calendar-form__hours {
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
	padding-block-end: 0.5rem;
}

.calendar-form__weekday {
	margin: 0;
	font-size: 0.9rem;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.calendar-form__weekdays {
	display: flex;
	flex-wrap: wrap;
	gap: 0.75rem;
}

.calendar-form__row {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: 0.5rem;
}

.calendar-form__row > * {
	flex: 1 1 8rem;
}

.calendar-form__preview {
	list-style: none;
	margin: 0;
	padding: 0;
	max-height: 16rem;
	overflow-y: auto;
}

.calendar-form__preview li {
	display: flex;
	gap: 1rem;
	padding: 2px 0;
	border-bottom: 1px solid var(--color-border);
}

.calendar-form__date {
	font-family: monospace;
	min-width: 7rem;
}
</style>
