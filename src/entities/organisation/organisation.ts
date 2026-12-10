import type { ZodSafeParseResult } from 'zod'
import type { TQuota, TUsage } from '../quotaUsage.types'
import type { TOrganisation } from './organisation.types'

import { z } from 'zod'
import { COPY, NO_QUOTA, NO_USAGE, withFallbacks } from '../withFallbacks.js'

const FALLBACKS = {
	id: COPY,
	uuid: '',
	name: '',
	slug: '',
	description: '',
	users: [],
	groups: [],
	isDefault: false,
	active: COPY,
	owner: '',
	parent: null,
	children: [],
	quota: NO_QUOTA,
	usage: NO_USAGE,
	status: 'active',
	suspendedAt: null,
	deprovisionedAt: null,
	retainedAt: null,
	authorization: {
		register: { create: [], read: [], update: [], delete: [] },
		schema: { create: [], read: [], update: [], delete: [] },
		object: { create: [], read: [], update: [], delete: [] },
		view: { create: [], read: [], update: [], delete: [] },
		agent: { create: [], read: [], update: [], delete: [] },
		configuration: { create: [], read: [], update: [], delete: [] },
		application: { create: [], read: [], update: [], delete: [] },
		agent_use: ['*'],
		llm_use: ['*'],
	},
	created: '',
	updated: '',
}

const CRUD_SCHEMA = z.object({
	create: z.array(z.string()).optional(),
	read: z.array(z.string()).optional(),
	update: z.array(z.string()).optional(),
	delete: z.array(z.string()).optional(),
})

const ORGANISATION_SCHEMA = z.object({
	id: z.number().optional(),
	uuid: z.string().optional(),
	name: z.string().min(1, 'Organisation name is required'),
	slug: z.string().optional(),
	description: z.string().optional(),
	users: z.array(z.string()).optional(),
	groups: z.array(z.string()).optional(),
	isDefault: z.boolean().optional(),
	active: z.boolean().optional(),
	owner: z.string().optional(),
	status: z.string().optional(),
	suspendedAt: z.string().nullable().optional(),
	deprovisionedAt: z.string().nullable().optional(),
	retainedAt: z.string().nullable().optional(),
	quota: z
		.object({
			storage: z.number().nullable().optional(),
			bandwidth: z.number().nullable().optional(),
			requests: z.number().nullable().optional(),
			users: z.number().nullable().optional(),
			groups: z.number().nullable().optional(),
		})
		.optional(),
	usage: z
		.object({
			storage: z.number().optional(),
			bandwidth: z.number().optional(),
			requests: z.number().optional(),
			users: z.number().optional(),
			groups: z.number().optional(),
		})
		.optional(),
	authorization: z
		.object({
			register: CRUD_SCHEMA.optional(),
			schema: CRUD_SCHEMA.optional(),
			object: CRUD_SCHEMA.optional(),
			view: CRUD_SCHEMA.optional(),
			agent: CRUD_SCHEMA.optional(),
			configuration: CRUD_SCHEMA.optional(),
			application: CRUD_SCHEMA.optional(),
			agent_use: z.array(z.string()).optional(),
			llm_use: z.array(z.string()).optional(),
		})
		.optional(),
	created: z.string().optional(),
	updated: z.string().optional(),
})

export class Organisation implements TOrganisation {
	public id?: number
	public uuid?: string
	public name!: string
	public slug?: string
	public description?: string
	public users?: string[]
	public groups?: string[]
	public isDefault?: boolean
	public active?: boolean
	public owner?: string
	public parent?: string | null
	public children?: string[]
	public quota?: TQuota
	public usage?: TUsage
	/** The tenant lifecycle status (active, suspended, deprovisioning, ...). */
	public status?: string
	/** When the organisation was suspended, began removal or was retained (ISO 8601). */
	public suspendedAt?: string | null
	public deprovisionedAt?: string | null
	public retainedAt?: string | null

	public authorization?: TOrganisation['authorization']
	public created?: string
	public updated?: string

	/**
	 * @param organisation
	 * @spec exclude Entity model field-copy boilerplate: copies typed fields off the input with || defaults; no standalone behavioural contract.
	 */
	constructor(organisation: TOrganisation) {
		Object.assign(this, withFallbacks(organisation, FALLBACKS))
		this.active = organisation.active !== false
	}

	public validate(): ZodSafeParseResult<unknown> {
		return ORGANISATION_SCHEMA.safeParse(this)
	}
}
