/**
 * Golden record of DeleteObject::deleteObject: the type it registers, the
 * delete it asks the store for and the state it leaves, for complete and
 * incomplete objects, a refused and a thrown delete.
 *
 * @spec exclude Golden record of client-side modal orchestration.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import DeleteObject from './DeleteObject.vue'
import { objectStore } from '../../store/store.js'

jest.mock('../../store/store.js', () => ({
	navigationStore: { setDialog: jest.fn() },
	objectStore: {},
}))
jest.mock('@nextcloud/l10n', () => ({ translate: (app, s) => s }))
jest.mock('../shared/ConfirmDialogFrame.vue', () => ({}))

const ITEMS = {
	complete: { '@self': { register: 2, schema: 3, id: 'o1' } },
	knownType: { '@self': { register: 2, schema: 4, id: 'o2' } },
	noId: { '@self': { register: 2, schema: 3 } },
	noSelf: {},
	none: null,
}
const ANSWERS = {
	deleted: () => Promise.resolve(true),
	refusedWithError: () => Promise.resolve(false),
	refusedPlain: () => Promise.resolve(false),
	thrown: () => Promise.reject(new Error('gone')),
	thrownNoMessage: () => Promise.reject(new Error('')),
}

/**
 * A bare DeleteObject context.
 *
 * @return {object} The context
 */
function context() {
	const ctx = {}
	for (const mixin of DeleteObject.mixins) {
		Object.assign(ctx, mixin.data.call({}))
		for (const [name, method] of Object.entries(mixin.methods)) {
			ctx[name] = method.bind(ctx)
		}
	}
	for (const [name, method] of Object.entries(DeleteObject.methods)) {
		ctx[name] = method.bind(ctx)
	}
	return ctx
}

beforeEach(() => {
	jest.useFakeTimers()
})
afterEach(() => {
	jest.useRealTimers()
})

describe('DeleteObject::deleteObject (golden)', () => {
	for (const [itemName, item] of Object.entries(ITEMS)) {
		for (const answerName of Object.keys(ANSWERS)) {
			it(`deletes ${itemName}, answering ${answerName}`, async () => {
				const trace = []
				objectStore.objectItem = item
				objectStore.objectTypes = ['object-2-4']
				objectStore.errors =
					answerName === 'refusedWithError'
						? { 'object-2-3': 'locked', 'object-2-4': 'held' }
						: {}
				objectStore.createObjectTypeSlug = (register, schema) =>
					`object-${register}-${schema}`
				objectStore.registerObjectType = (...args) =>
					trace.push(['register', ...args])
				objectStore.deleteObject = (...args) => {
					trace.push(['delete', ...args])
					return ANSWERS[answerName]()
				}
				objectStore.refetchSearchCollection = () => trace.push(['refetch'])
				objectStore.setObjectItem = (value) => trace.push(['select', value])
				const ctx = context()
				await ctx.deleteObject()
				expect({
					trace,
					success: ctx.success,
					error: ctx.error,
					loading: ctx.loading,
					closing: ctx.closeModalTimeout !== null,
				}).toMatchSnapshot()
			})
		}
	}

	it('leaves the deleted object\'s deep-link address (openregister#774)', async () => {
		objectStore.objectItem = ITEMS.complete
		objectStore.objectTypes = ['object-2-3']
		objectStore.errors = {}
		objectStore.createObjectTypeSlug = (register, schema) => `object-${register}-${schema}`
		objectStore.deleteObject = () => Promise.resolve(true)
		objectStore.refetchSearchCollection = () => {}
		const selected = []
		objectStore.setObjectItem = (value) => selected.push(value)
		const replace = jest.fn(() => Promise.resolve())
		const ctx = context()
		ctx.$route = { name: 'objectDetail', params: { register: '2', schema: '3', id: 'o1' } }
		ctx.$router = { replace }
		await ctx.deleteObject()
		expect(selected).toEqual([null])
		expect(replace).toHaveBeenCalledWith({ path: '/objects' })
	})

	it('stays on the page when the deleted object was picked from the list', async () => {
		objectStore.objectItem = ITEMS.complete
		objectStore.deleteObject = () => Promise.resolve(true)
		objectStore.setObjectItem = () => {}
		const replace = jest.fn(() => Promise.resolve())
		const ctx = context()
		ctx.$route = { name: 'objects', path: '/objects', params: {} }
		ctx.$router = { replace }
		await ctx.deleteObject()
		expect(replace).not.toHaveBeenCalled()
	})
})
