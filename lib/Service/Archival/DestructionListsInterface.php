<?php

/**
 * DestructionListsInterface: one role of RetentionServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ExecutedDestruction;

/**
 * Destruction lists: the objects already on a pending list, creating a list, and certifying an executed destruction.
 *
 * A role of {@see \OCA\OpenRegister\Service\RetentionServiceInterface}, which extends it.
 */
interface DestructionListsInterface {

	/**
	 * Get UUIDs of objects already on pending destruction lists.
	 *
	 * @return string[] Array of object UUIDs
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-generate-destruction-lists-via-a-background-job
	 */
	public function getObjectsOnPendingDestructionLists(): array;

	/**
	 * Create a destruction list as a register object.
	 *
	 * @param ObjectEntity[] $objects The objects to include in the destruction list
	 *
	 * @return array|null The destruction list data or null on failure
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function createDestructionList(array $objects): ?array;

	/**
	 * Generate a destruction certificate after execution.
	 *
	 * @param ExecutedDestruction $execution The destruction list data, the number destroyed and the ISO 8601 execution time
	 *
	 * @return array The destruction certificate data
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-generate-destruction-lists-via-a-background-job
	 * @spec openspec/specs/retention-management/spec.md
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function certify(ExecutedDestruction $execution): array;
}//end interface
