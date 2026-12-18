/**
 * @spec openspec/specs/tenant-lifecycle/spec.md
 */
import { lifecycleActionsFor, runLifecycleAction } from './organisationLifecycle.js'

jest.mock('@nextcloud/router', () => ({
	generateUrl: (path, params) =>
		path.replace(/\{(\w+)\}/g, (match, key) => params[key]),
}))
jest.mock('@nextcloud/auth', () => ({ getRequestToken: () => 'token' }))

describe('lifecycleActionsFor', () => {
	it('offers suspend and remove for an active organisation, also when the status is unset', () => {
		expect(lifecycleActionsFor({ status: 'active' })).toEqual([
			'suspend',
			'deprovision',
		])
		expect(lifecycleActionsFor({})).toEqual(['suspend', 'deprovision'])
	})

	it('offers reactivate and remove for a suspended organisation', () => {
		expect(lifecycleActionsFor({ status: 'suspended' })).toEqual([
			'activate',
			'deprovision',
		])
	})

	it('offers remove for a retained organisation', () => {
		expect(lifecycleActionsFor({ status: 'retained' })).toEqual(['deprovision'])
	})

	it('offers nothing for an organisation on its way out, the default one or none', () => {
		expect(lifecycleActionsFor({ status: 'deprovisioning' })).toEqual([])
		expect(lifecycleActionsFor({ status: 'archived' })).toEqual([])
		expect(lifecycleActionsFor({ status: 'active', isDefault: true })).toEqual(
			[],
		)
		expect(lifecycleActionsFor(null)).toEqual([])
	})
})

describe('runLifecycleAction', () => {
	afterEach(() => {
		delete global.fetch
	})

	it('PUTs the action with the request token and answers the body', async () => {
		global.fetch = jest.fn(async () => ({
			ok: true,
			status: 200,
			json: async () => ({ uuid: 'u1', status: 'suspended' }),
		}))
		await expect(runLifecycleAction('u1', 'suspend')).resolves.toEqual({
			uuid: 'u1',
			status: 'suspended',
		})
		const [url, init] = global.fetch.mock.calls[0]
		expect(url).toBe('/apps/openregister/api/organisations/u1/suspend')
		expect(init.method).toBe('PUT')
		expect(init.headers.requesttoken).toBe('token')
	})

	it('throws the server error on a refusal', async () => {
		global.fetch = jest.fn(async () => ({
			ok: false,
			status: 400,
			json: async () => ({ error: 'Invalid transition' }),
		}))
		await expect(runLifecycleAction('u1', 'activate')).rejects.toThrow(
			'Invalid transition',
		)
	})

	it('throws the status when the refusal has no body', async () => {
		global.fetch = jest.fn(async () => ({
			ok: false,
			status: 403,
			json: async () => {
				throw new Error('no json')
			},
		}))
		await expect(runLifecycleAction('u1', 'deprovision')).rejects.toThrow(
			'HTTP 403',
		)
	})

	it('refuses an unknown action without a request', async () => {
		global.fetch = jest.fn()
		await expect(runLifecycleAction('u1', 'retain')).rejects.toThrow(
			'Unknown lifecycle action',
		)
		expect(global.fetch).not.toHaveBeenCalled()
	})
})

describe('runLifecycleAction failure message', () => {
	it('falls back from the error to the message', async () => {
		global.fetch = jest.fn(async () => ({
			ok: false,
			status: 409,
			json: async () => ({ message: 'Still has members' }),
		}))
		await expect(runLifecycleAction('u1', 'deprovision')).rejects.toThrow(
			'Still has members',
		)
	})

	it('prefers the error over the message', async () => {
		global.fetch = jest.fn(async () => ({
			ok: false,
			status: 409,
			json: async () => ({ error: 'E', message: 'M' }),
		}))
		await expect(runLifecycleAction('u1', 'suspend')).rejects.toThrow(/^E$/)
	})
})
