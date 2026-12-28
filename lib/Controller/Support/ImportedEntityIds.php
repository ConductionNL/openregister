<?php

/**
 * OpenRegister imported entity ids
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Db\Entity;

/**
 * Reads the ids out of an import result list, whether it holds entities or bare ids.
 *
 * @spec openspec/specs/configuration-import/spec.md#requirement-the-import-endpoint-answers-in-json-req-cim-001
 * @spec openspec/specs/configuration-import/spec.md#requirement-the-import-results-ids-are-read-from-either-shape-req-cim-002
 */
final class ImportedEntityIds {

	/**
	 * The ids of an import result list, whether it holds entities or ids.
	 *
	 * @param mixed $items Entities, ids, or a mix of the two.
	 *
	 * @return array<int, int|string> The ids, with anything unusable dropped.
	 *
	 * @spec openspec/specs/configuration-import/spec.md#requirement-the-import-results-ids-are-read-from-either-shape-req-cim-002
	 */
	public function of(mixed $items): array {
		if (is_array($items) === false) {
			return [];
		}

		$ids = [];
		foreach ($items as $item) {
			if ($this->isEntityWithId(item: $item) === true) {
				$ids[] = $item->getId();
			} elseif ($this->isBareId(item: $item) === true) {
				$ids[] = $item;
			}
		}

		return $ids;
	}//end of()

	/**
	 * Whether an import result item is an entity that carries its id.
	 *
	 * A Nextcloud entity answers getId() through __call, so method_exists() is
	 * false for every Register, Schema and ObjectEntity; it is matched by type.
	 *
	 * @param mixed $item The import result item.
	 *
	 * @return bool True for a Nextcloud entity or an object with a getId() method.
	 */
	private function isEntityWithId(mixed $item): bool {
		if ($item instanceof Entity) {
			return true;
		}

		return is_object($item) === true && method_exists($item, 'getId') === true;
	}//end isEntityWithId()

	/**
	 * Whether an import result item is a bare id.
	 *
	 * @param mixed $item The import result item.
	 *
	 * @return bool True for an int or string.
	 */
	private function isBareId(mixed $item): bool {
		return is_int($item) === true || is_string($item) === true;
	}//end isBareId()

}//end class
