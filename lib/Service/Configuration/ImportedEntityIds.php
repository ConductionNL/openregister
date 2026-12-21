<?php

/**
 * OpenRegister imported entity ids
 *
 * The part of a remote document a selection imports, and the ids a configuration tracks after the import.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCP\AppFramework\Db\Entity;

/**
 * What a selective configuration import takes and what it leaves tracked.
 */
final class ImportedEntityIds {
	/**
	 * The part of a remote document a selection names: all of it for an empty selection.
	 *
	 * @param array $remoteData The remote document.
	 * @param array $selection  The selection; empty = all.
	 *
	 * @return array|null The document to import, or null when the selection names nothing in it.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ImportSelection is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function selectedPart(array $remoteData, array $selection): ?array {
		if (ImportSelection::isEmpty(selection: $selection) === true) {
			return $remoteData;
		}

		$data = ImportSelection::filter(document: $remoteData, selection: $selection);
		if (ImportSelection::hasContent(filtered: $data) === false) {
			return null;
		}

		return $data;
	}//end selectedPart()

	/**
	 * How many registers, schemas and objects an import returned.
	 *
	 * @param array $result The import results.
	 *
	 * @return array{registers: int, schemas: int, objects: int} The counts.
	 */
	public function counts(array $result): array {
		return [
			'registers' => count($result['registers'] ?? []),
			'schemas' => count($result['schemas'] ?? []),
			'objects' => count($result['objects'] ?? []),
		];
	}//end counts()

	/**
	 * Add the ids of imported entities to a tracked id list, without duplicates.
	 *
	 * @param array|null $existing Ids already tracked.
	 * @param array $entities Entities the import returned.
	 *
	 * @return array<int, int>
	 */
	private function mergeIds(?array $existing, array $entities): array {
		$ids = array_values($existing ?? []);
		foreach ($this->idsOf(entities: $entities) as $id) {
			if (in_array($id, $ids, true) === false) {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end mergeIds()

	/**
	 * The ids of the entities an import returned, skipping anything that is not an entity or has no id.
	 *
	 * @param array $entities Entities the import returned.
	 *
	 * @return array<int, int>
	 */
	private function idsOf(array $entities): array {
		$ids = [];
		foreach ($entities as $entity) {
			if ($entity instanceof Entity && $entity->getId() !== null) {
				$ids[] = $entity->getId();
			}
		}

		return $ids;
	}//end idsOf()

	/**
	 * Add every register, schema and object an import returned to what the configuration tracks.
	 *
	 * @param Configuration $configuration The configuration; its tracked ids are set.
	 * @param array         $result        The import results.
	 *
	 * @return void
	 */
	public function track(Configuration $configuration, array $result): void {
		$configuration->setRegisters($this->mergeIds(existing: $configuration->getRegisters(), entities: $result['registers'] ?? []));
		$configuration->setSchemas($this->mergeIds(existing: $configuration->getSchemas(), entities: $result['schemas'] ?? []));
		$configuration->setObjects($this->mergeIds(existing: $configuration->getObjects(), entities: $result['objects'] ?? []));
	}//end track()
}//end class
