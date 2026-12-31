<?php

/**
 * BurnedFindings
 *
 * The text findings behind the image regions a redaction burned.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;

/**
 * Reads the entity findings whose relations were burned out of an image.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */
class BurnedFindings {

	/**
	 * Constructor.
	 *
	 * @param EntityRelationMapperInterface $entityRelationMapper Reads the findings of a file.
	 */
	public function __construct(
		private readonly EntityRelationMapperInterface $entityRelationMapper,
	) {
	}//end __construct()

	/**
	 * The text findings behind the burned regions: their entity, type and value.
	 *
	 * A region a detector drew (a face, a signature) has no text value and adds none.
	 *
	 * @param int                                                    $fileId  The source file.
	 * @param list<\OCA\OpenRegister\Service\File\ImageRegion> $regions The burned regions.
	 *
	 * @return list<array{entity_id: int, entity_type: string, entity_value: string}> The findings.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-written-copy-cannot-be-read-back-req-rrs-001-carried-from-filinq-req-rwb-01
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function rows(int $fileId, array $regions): array {
		$burned = $this->relationIds(regions: $regions);
		if ($fileId <= 0 || $burned === []) {
			return [];
		}

		$rows = [];
		foreach ($this->entityRelationMapper->findEntitiesForFile($fileId) as $row) {
			$finding = $this->findingOf(row: $row, burned: $burned);
			if ($finding !== null) {
				$rows[] = $finding;
			}
		}

		return $rows;
	}//end rows()

	/**
	 * The burned values as a replacement map onto the empty string, for the residual-text check.
	 *
	 * @param array<int, array<string, mixed>> $burned The burned rows.
	 *
	 * @return array<string, string> Each burned value mapped to ''.
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function values(array $burned): array {
		$values = [];
		foreach ($burned as $row) {
			$values[(string)$row['entity_value']] = '';
		}

		return $values;
	}//end values()

	/**
	 * The relation ids of the burned regions, as a set.
	 *
	 * @param list<\OCA\OpenRegister\Service\File\ImageRegion> $regions The burned regions.
	 *
	 * @return array<int, true> The relation ids, as keys.
	 */
	private function relationIds(array $regions): array {
		$burned = [];
		foreach ($regions as $region) {
			$burned[(int)$region->relationId] = true;
		}

		return $burned;
	}//end relationIds()

	/**
	 * One entity row as a burned finding, or null when it has no text value or
	 * its relation was not burned.
	 *
	 * @param array<string, mixed> $row    The entity row of the file.
	 * @param array<int, true>     $burned The burned relation ids.
	 *
	 * @return array{entity_id: int, entity_type: string, entity_value: string}|null The finding.
	 */
	private function findingOf(array $row, array $burned): ?array {
		$value = (string)($row['entity_value'] ?? '');
		if ($value === '' || isset($burned[(int)($row['relation_id'] ?? 0)]) === false) {
			return null;
		}

		return ['entity_id' => (int)($row['entity_id'] ?? 0), 'entity_type' => (string)($row['entity_type'] ?? ''), 'entity_value' => $value];
	}//end findingOf()

}//end class
