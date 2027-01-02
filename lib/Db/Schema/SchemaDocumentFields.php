<?php

/**
 * A schema's JSON Schema document columns: properties, required, composition, facets, hooks and draft.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

/**
 * A schema's JSON Schema document columns: properties, required, composition, facets, hooks and draft.
 *
 * The properties stay Schema columns: Nextcloud's Entity reads and writes them through
 * its magic accessors, which see a trait's properties as the class's own.
 */
trait SchemaDocumentFields {
	/**
	 * Required fields of the schema
	 *
	 * @var array|null Required fields of the schema
	 */
	protected ?array $required = [];

	/**
	 * Properties of the schema
	 *
	 * @var array|null Properties of the schema
	 */
	protected ?array $properties = [];

	/**
	 * Archive data of the schema
	 *
	 * @var array|null Archive data of the schema
	 */
	protected ?array $archive = [];

	/**
	 * Facets configuration for the schema
	 *
	 * @var array|string|null
	 */
	protected $facets = null;

	/**
	 * Whether hard validation is enabled
	 *
	 * @var boolean Whether hard validation is enabled
	 */
	protected bool $hardValidation = true;

	/**
	 * Maximum depth of the schema
	 *
	 * @var integer Maximum depth of the schema
	 */
	protected int $maxDepth = 0;

	/**
	 * Configuration data for the schema
	 *
	 * @var array|string|null
	 */
	protected $configuration = null;

	/**
	 * Array of schema references that this schema must validate against (all schemas).
	 * Implements JSON Schema 'allOf' for multiple inheritance/composition.
	 * The instance must validate against ALL schemas in the array.
	 * Only additional constraints are allowed (Liskov Substitution Principle).
	 * Metadata (title, description, order) can be overridden.
	 *
	 * @var array|null Array of schema IDs, UUIDs, or slugs
	 */
	protected ?array $allOf = null;

	/**
	 * Array of schema references where instance must validate against exactly one.
	 * Implements JSON Schema 'oneOf' for mutually exclusive options.
	 * The instance must validate against EXACTLY ONE schema in the array.
	 *
	 * @var array|null Array of schema IDs, UUIDs, or slugs
	 */
	protected ?array $oneOf = null;

	/**
	 * Array of schema references where instance must validate against at least one.
	 * Implements JSON Schema 'anyOf' for flexible composition.
	 * The instance must validate against AT LEAST ONE schema in the array.
	 *
	 * @var array|null Array of schema IDs, UUIDs, or slugs
	 */
	protected ?array $anyOf = null;

	/**
	 * Hooks configuration for the schema
	 *
	 * @var array|null Hooks configuration
	 */
	protected ?array $hooks = null;

	/**
	 * A pending edit of this schema's definition, held beside the published one.
	 *
	 * Validation never reads it; publishing applies it through the normal update.
	 * Only SchemasController's draft routes write it, never hydrate().
	 *
	 * @var array|null The draft body, or null when there is none
	 */
	protected ?array $draft = null;

	/**
	 * The slugs this schema answered to before it was renamed, oldest first.
	 *
	 * Only the `renameSchema` migration writes it, never hydrate(): a former slug
	 * keeps an old API path and an app re-import pointing at this schema.
	 *
	 * @var array|null The former slugs, or null when the schema was never renamed
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	protected ?array $formerSlugs = null;

	/**
	 * An array defining group-based permissions for CRUD actions.
	 * The keys are the CRUD actions ('create', 'read', 'update', 'delete'),
	 * and the values are arrays of group IDs that are permitted to perform that action.
	 * If an action is not present as a key, or its value is an empty array,
	 * it is assumed that all users have permission for that action.
	 *
	 * Example:
	 * [
	 *   'create' => ['group-admin', 'group-editors'],
	 *   'read'   => ['group-viewers'],
	 *   'update' => ['group-editors'],
	 *   'delete' => ['group-admin']
	 * ]
	 *
	 * @var array<string, array<string>>|null
	 */
	protected ?array $groups = [];
}//end trait
