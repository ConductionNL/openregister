/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The pending change panel: a held change with its delta, submitter and approval task.
 *
 * @spec openspec/changes/records-change-held-for-approval/tasks.md#4.1
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import PendingChangePanel from './PendingChangePanel.vue'
import * as api from './draftsApi.js'

jest.mock('./draftsApi.js', () => ({
	...jest.requireActual('./draftsApi.js'),
	listDrafts: jest.fn(),
	readDraft: jest.fn(),
}))
jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn() },
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (match, key) =>
			key in vars ? String(vars[key]) : match,
		),
}))
jest.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
jest.mock('@nextcloud/vue', () => ({
	NcNoteCard: {
		name: 'NcNoteCard',
		props: ['type'],
		template: '<div class="note"><slot /></div>',
	},
}))

const PUBLISHED = {
	id: 'sup-1',
	name: 'Bakkerij Jansen',
	iban: 'NL91ABNA0417164300',
}
const PENDING = {
	key: 'pending-1',
	name: 'bank-details',
	createdBy: 'e2e-owner',
	created: '2026-12-05T08:00:00+00:00',
	changedFields: ['iban'],
}
const NAMED = {
	key: 'status-update',
	name: 'Status update',
	createdBy: 'medewerker-1',
	changedFields: ['status'],
}

/**
 * Mount the panel once its reads are answered.
 *
 * @param {Array<object>} drafts The drafts the list answers.
 * @param {Array<object>} tasks The open tasks the task list answers.
 * @return {Promise<object>} The wrapper.
 */
async function mountPanel(drafts, tasks = []) {
	api.listDrafts.mockResolvedValue(drafts)
	api.readDraft.mockResolvedValue({ ...PUBLISHED, iban: 'NL20INGB0001234567' })
	axios.get.mockResolvedValue({ data: { results: tasks } })
	const wrapper = mount(PendingChangePanel, {
		props: {
			register: '7',
			schema: '12',
			objectId: 'sup-1',
			published: PUBLISHED,
		},
		global: { stubs: { RouterLink: RouterLinkStub } },
	})
	await flushPromises()
	return wrapper
}

describe('PendingChangePanel', () => {
	beforeEach(() => jest.clearAllMocks())

	it('renders nothing when no change waits, and asks for no tasks', async () => {
		const wrapper = await mountPanel([NAMED])

		expect(wrapper.find('[data-testid="pending-change-panel"]').exists()).toBe(
			false,
		)
		expect(axios.get).not.toHaveBeenCalled()
	})

	it('shows the delta and the submitter of a held change', async () => {
		const wrapper = await mountPanel([PENDING, NAMED])

		const card = wrapper.find('[data-testid="pending-change-pending-1"]')
		expect(card.exists()).toBe(true)
		expect(card.text()).toContain('A change waits for approval')
		expect(card.text()).toContain('e2e-owner')
		const cells = card.findAll('tbody td').map((cell) => cell.text())
		expect(cells).toEqual(['iban', 'NL91ABNA0417164300', 'NL20INGB0001234567'])
		expect(
			wrapper.find('[data-testid="pending-change-status-update"]').exists(),
		).toBe(false)
	})

	it('links the open approval task of the record', async () => {
		const wrapper = await mountPanel(
			[PENDING],
			[{ uuid: 'task-9', title: 'Approve bank details' }],
		)

		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/flow-tasks',
			{
				params: {
					objectUuid: 'sup-1',
					scope: 'all',
					isTerminal: 'false',
					limit: 5,
				},
			},
		)
		const link = wrapper.findComponent(RouterLinkStub)
		expect(link.props('to')).toEqual({
			name: 'flow-task-detail',
			params: { uuid: 'task-9' },
		})
		expect(link.text()).toContain('Approve bank details')
	})

	it('says so when the caller cannot see the approval task', async () => {
		const wrapper = await mountPanel([PENDING], [])

		expect(wrapper.text()).toContain('The approval task is not visible to you.')
	})

	it('stays empty when the drafts cannot be read', async () => {
		api.listDrafts.mockRejectedValue(new Error('403'))
		const wrapper = mount(PendingChangePanel, {
			props: {
				register: '7',
				schema: '12',
				objectId: 'sup-1',
				published: PUBLISHED,
			},
			global: { stubs: { RouterLink: RouterLinkStub } },
		})
		await flushPromises()

		expect(wrapper.find('[data-testid="pending-change-panel"]').exists()).toBe(
			false,
		)
	})
})
