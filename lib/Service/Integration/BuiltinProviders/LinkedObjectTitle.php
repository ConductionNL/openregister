<?php

/**
 * LinkedObjectTitle — the name of an object, for the label of a link to it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\BuiltinProviders
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-14
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\BuiltinProviders;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\WriteCause;

/**
 * Reads an object's name, falling back to its uuid.
 */
class LinkedObjectTitle
{
	/**
	 * Constructor.
	 *
	 * @param TasksProviderServices $services The provider's collaborators (object lookup).
	 */
	public function __construct(
		private readonly TasksProviderServices $services,
	) {
	}//end __construct()

	/**
	 * The object's name, for the task's link label; the uuid when the object cannot be found.
	 *
	 * Object lookup is best-effort: the LINK label is cosmetic. A missing
	 * object still allows the task to be created with a synthetic fallback
	 * title; the linked-entity scan finds it via the X-OPENREGISTER-OBJECT
	 * uuid regardless.
	 *
	 * @param RegisterSchema $table    The object's register and schema.
	 * @param string         $objectId The object uuid.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	public function of(RegisterSchema $table, string $objectId): string {
		$objectEntity = (new WriteCause())->asLookup(fn () => $this->services->objectService->find(
			id: $objectId,
			options: new ObjectFindOptions(register: $table->register, schema: $table->schema)
		));

		return $objectEntity?->getName() ?? $objectId;
	}//end of()
}//end class
