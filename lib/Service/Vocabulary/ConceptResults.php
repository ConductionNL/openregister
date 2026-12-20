<?php

/**
 * ConceptResults: the object data of concept search results.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Vocabulary
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Vocabulary;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Reads object search results as concept data: the object with its uuid, keyed by trimmed URI.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */
final class ConceptResults {
	/**
	 * The concepts among the search results, keyed by their trimmed URI.
	 *
	 * @param array<int, mixed> $results The search results.
	 *
	 * @return array<string, array<string, mixed>> The concepts.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function keyedByUri(array $results): array {
		$byUri = [];
		foreach ($results as $entity) {
			$data = $this->conceptData(entity: $entity);
			if ($data !== null) {
				$byUri[trim((string)$data['uri'])] = $data;
			}
		}

		return $byUri;
	}//end keyedByUri()

	/**
	 * A result's concept data with its uuid added, or null when it is not a concept with a URI.
	 *
	 * @param mixed $entity One search result.
	 *
	 * @return array<string, mixed>|null The concept data.
	 */
	private function conceptData(mixed $entity): ?array {
		$data = $this->entityData(entity: $entity);
		if ($data === null || trim((string)($data['uri'] ?? '')) === '') {
			return null;
		}

		return $data;
	}//end conceptData()

	/**
	 * A result's object data with its uuid added, or null when it is not an object with array data.
	 *
	 * @param mixed $entity One search result.
	 *
	 * @return array<string, mixed>|null The data.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function entityData(mixed $entity): ?array {
		if ($entity instanceof ObjectEntity === false) {
			return null;
		}

		$data = $entity->getObject();

		$data['@uuid'] = (string)$entity->getUuid();
		return $data;
	}//end entityData()
}//end class
