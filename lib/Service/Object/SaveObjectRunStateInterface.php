<?php

/**
 * The per-run state of SaveObject: created sub-objects, caches and the slug handler.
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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;

/**
 * What one save run remembers, and how a caller resets it.
 *
 * Every method is described on the implementation of SaveObjectInterface.
 */
interface SaveObjectRunStateInterface {

	/**
	 * Get sub-objects created during cascade operations.
	 *
	 * Returns an array of sub-objects indexed by their UUID, suitable for
	 * inclusion in the parent object's @self.objects property.
	 *
	 * @return array<string, array> Sub-objects indexed by UUID
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function getCreatedSubObjects(): array;

	/**
	 * Clear the created sub-objects cache.
	 *
	 * Should be called before processing a new parent object to ensure
	 * sub-objects from previous operations are not included.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function clearCreatedSubObjects(): void;

	/**
	 * Track a created sub-object for inclusion in @self.objects.
	 *
	 * This method is called by CascadingHandler when creating related objects
	 * during pre-validation cascading.
	 *
	 * @param string $uuid The UUID of the created sub-object
	 * @param array $objectData The serialized object data
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function trackCreatedSubObject(string $uuid, array $objectData): void;

	/**
	 * Clear all request-scoped caches.
	 *
	 * Should be called at the start of a new top-level save operation to ensure
	 * caches from previous operations don't interfere. This clears:
	 * - Created sub-objects cache
	 * - Schema entity cache
	 * - Register entity cache
	 * - Schema reference cache
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function clearAllCaches(): void;

	/**
	 * Clear the request-scoped reference-existence cache.
	 *
	 * Provided for long-running CLI processes (e.g. background jobs that
	 * iterate over hundreds of objects) that should not let cached
	 * verdicts leak across logical request boundaries.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function clearReferenceValidationCache(): void;

	/**
	 * The slug handler this save pipeline uses, so the bulk path shares one instance.
	 *
	 * @return ObjectSlugHandler The handler.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 */
	public function getSlugHandler(): ObjectSlugHandler;
}//end interface
