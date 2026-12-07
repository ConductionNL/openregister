import type { TEntityStats } from '../quotaUsage.types'

export type TSchema = {
	id?: string
	title: string
	version: string
	description: string
	summary: string
	required: string[]
	properties: Record<string, any>
	archive: Record<string, any>
	updated: string
	created: string
	slug: string // Slug for the schema
	configuration?: {
		objectNameField?: string // Field to use as object name
		objectDescriptionField?: string // Field to use as object description
		objectSummaryField?: string // Field to use as object summary
		objectImageField?: string // Field to use as object image
		objectSlugField?: string // Field (or '@schema.name') the object slug is derived from; frozen once set
		objectSlugSuffix?: boolean // Append a date-time suffix on a slug collision instead of leaving the object without a slug
		allowFiles?: boolean // Whether files are allowed for this schema
		allowedTags?: string[] // Array of allowed tags for files
		linkedTypes?: string[] // Nc entity types this schema can link to (mail, contacts, etc.)
		unique?: boolean // Whether objects must be unique
		facetCacheTtl?: number // Cache TTL for facets in seconds
	}
	hardValidation: boolean // Whether hard validation is enabled
	maxDepth: number // Maximum depth of the schema
	authorization?: Record<string, string[]> // RBAC authorization configuration
	allOf?: string[] // Schema refs (id, UUID, or slug) that this schema must validate against (inheritance/extension via JSON Schema allOf)
	oneOf?: string[] // Schema refs where instance must validate against EXACTLY ONE (mutually exclusive options)
	anyOf?: string[] // Schema refs where instance must validate against AT LEAST ONE (flexible composition)
	draft?: Record<string, unknown> | null // A pending edit of the definition, not yet published (modelling-schema-draft)
	classification?: string | null // Descriptive data classification for a catalogue (modelling-type-catalogue-metadata)
	catalogue?: Record<string, unknown> | null // Catalogue block: maintainer, contact, source system, update frequency, documentation link, labels
	stats?: TEntityStats
}
