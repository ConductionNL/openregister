<?php

/**
 * RenderObjectInterface: what callers outside the Service component ask of RenderObject.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;

/**
 * The rendering calls ObjectService and the objects and trash controllers make. What each
 * call strips, resolves or checks stays in RenderObject; this only names them.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
interface RenderObjectInterface {

	/**
	 * Attach the lightweight `\@self.files` ID list to a batch of un-rendered rows.
	 *
	 * @param array $rows Result rows by reference. Each row is mutated in place.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function attachLightweightFilesToRows(array &$rows): void;

	/**
	 * Resolve translatable properties on a batch of un-rendered list rows.
	 *
	 * @param array $rows Result rows by reference. Each row is mutated in place.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function resolveTranslationsForRows(array &$rows): void;

	/**
	 * Replace the stored temporal calculation values on a batch of un-rendered list rows with today's values.
	 *
	 * @param array $rows Result rows by reference. Each entity row is changed in place.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function applyTemporalValuesToRows(array &$rows): void;

	/**
	 * Resolve the declared lenses on a batch of un-rendered list rows.
	 *
	 * @param array $rows  Result rows by reference; ObjectEntity rows are mutated in place.
	 * @param bool  $_rbac Whether the reader's access to the referenced object is checked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lenses/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function applyLensesToRows(array &$rows, bool $_rbac=true): void;

	/**
	 * Strip writeOnly properties from a batch of list rows, on every read.
	 *
	 * @param array $rows  Result rows by reference, mutated in place.
	 * @param bool  $_rbac Whether this is a user-facing read (true) or system context (false).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function redactWriteOnlyFromRows(array &$rows, bool $_rbac = true): void;

	/**
	 * Render a page of entities with one selection: extensions, filters and field selections.
	 *
	 * @param array           $entities      Array of ObjectEntity instances to render.
	 * @param RenderSelection $selection     What every row shows: extend, filter, fields and unset.
	 * @param bool            $_rbac         Whether to apply RBAC checks (default: true).
	 * @param bool            $_multitenancy Whether to apply multitenancy filtering (default: true).
	 *
	 * @return ObjectEntity[]
	 *
	 * @psalm-return list<ObjectEntity>
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy, deleted rows), passed by name.
	 */
	public function renderRows(array $entities, RenderSelection $selection, bool $_rbac = true, bool $_multitenancy = true): array;

	/**
	 * Render one entity with the extensions, filters and field selection given as loose arguments.
	 *
	 * @param ObjectEntity      $entity        The entity to render.
	 * @param array|string|null $_extend       Properties to extend the entity with.
	 * @param int               $depth         The depth level for nested rendering.
	 * @param array|null        $filter        Filters to apply to the rendered entity.
	 * @param array|null        $fields        Specific fields to include in the output.
	 * @param array|null        $unset         Properties to remove from the rendered entity.
	 * @param array|null        $registers     Preloaded registers to use.
	 * @param array|null        $schemas       Preloaded schemas to use.
	 * @param array|null        $objects       Preloaded objects to use.
	 * @param array|null        $visitedIds    All ids already handled.
	 * @param bool              $_rbac         Whether to apply RBAC checks (default: true).
	 * @param bool              $_multitenancy Whether to apply multitenancy filtering (default: true).
	 *
	 * @return ObjectEntity The rendered entity.
	 *
	 * @deprecated Since this release; removed in the next major. Call render() with a RenderRequest instead.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Mirrors RenderObject::renderEntity(), kept for its callers.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy), passed by name.
	 */
	public function renderEntity(
		ObjectEntity $entity,
		array|string|null $_extend = [],
		int $depth = 0,
		array|null $filter = [],
		array|null $fields = [],
		array|null $unset = [],
		array|null $registers = [],
		array|null $schemas = [],
		array|null $objects = [],
		array|null $visitedIds = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
	): ObjectEntity;

	/**
	 * Render one entity with the selection, preloads and path a request carries.
	 *
	 * @param ObjectEntity  $entity        The entity to render.
	 * @param RenderRequest $request       The selection, the preloaded registers, schemas and objects, and the path.
	 * @param bool          $_rbac         Whether to apply RBAC checks (default: true).
	 * @param bool          $_multitenancy Whether to apply multitenancy filtering (default: true).
	 *
	 * @return ObjectEntity The rendered entity.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Query-scope flags (RBAC, tenancy), passed by name.
	 */
	public function render(ObjectEntity $entity, RenderRequest $request, bool $_rbac = true, bool $_multitenancy = true): ObjectEntity;

	/**
	 * The objects loaded while rendering (through _extend), indexed by UUID and serialised as arrays.
	 *
	 * @return array<string, array>
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function getObjectsCache(): array;
}//end interface
