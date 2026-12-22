<?php

/**
 * OpenRegister MergeGoldenRecord
 *
 * Computes the survivor's golden record over both objects' source records and the trust configuration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use Throwable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * Loads the trust-configuration rows of an entity type.
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */
class MergeTrustRows {

	/**
	 * Slug of the OR-owned trust-configuration register schema.
	 *
	 * @var string
	 */
	private const TRUST_CONFIGURATION_SCHEMA = 'trustConfiguration';

	/**
	 * Wire collaborators.
	 *
	 * @param ObjectOperationsInterface $objectService Collaborator.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Load the candidate trust-configuration rows for an entity type via the
	 * OR-owned `trustConfiguration` register (RBAC + tenant scoped).
	 *
	 * @param string $entityType Entity type to scope the lookup.
	 *
	 * @return array<int, array<string, mixed>> Trust-configuration rows.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.2
	 */
	public function loadTrustRows(string $entityType): array {
		if ($entityType === '') {
			return [];
		}

		$rows = [];
		foreach ($this->trustObjects(entityType: $entityType) as $object) {
			if ($object instanceof ObjectEntity) {
				$rows[] = $object->getObject();
			}
		}

		return $rows;
	}//end loadTrustRows()

	/**
	 * The trust-configuration objects of one entity type; none when they cannot be read.
	 *
	 * @param string $entityType The entity type.
	 *
	 * @return array<int, mixed> The objects found.
	 */
	private function trustObjects(string $entityType): array {
		try {
			$filters = ['schema' => self::TRUST_CONFIGURATION_SCHEMA, 'entityType' => $entityType];
			return $this->objectService->findAll(['filters' => $filters], _rbac: true, _multitenancy: true);
		} catch (Throwable) {
			return [];
		}

	}//end trustObjects()
}//end class
