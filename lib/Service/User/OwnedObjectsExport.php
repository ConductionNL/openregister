<?php

/**
 * The objects a person owns, for their personal data export.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\User
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\User;

use OCA\OpenRegister\Db\MagicMapper\MagicCrossTableReaderInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableLocatorInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Finds the objects whose owner is a person, across every register and schema.
 *
 * GDPR Article 20 gives a person their data in a portable form. The objects
 * they own (`@self.owner`) are part of it, from every organisation, not only
 * the active one (profile-actions: "Export includes cross-organisation
 * data"). The read rules stay on, so the search never returns an object the
 * person could not read.
 *
 * @spec openspec/specs/profile-actions/spec.md#requirement-personal-data-export-must-comply-with-gdpr-article-20
 */
class OwnedObjectsExport {

	/**
	 * The most objects one export carries.
	 *
	 * @var int
	 */
	public const LIMIT = 1000;

	/**
	 * Constructor.
	 *
	 * @param MagicTableLocatorInterface     $tables    Names every register and schema that has an object table.
	 * @param MagicCrossTableReaderInterface $reader    Searches several object tables at once.
	 * @param RegisterMapperInterface        $registers Loads the registers.
	 * @param SchemaMapperInterface          $schemas   Loads the schemas.
	 * @param LoggerInterface                $logger    Records a search that failed.
	 */
	public function __construct(
		private readonly MagicTableLocatorInterface $tables,
		private readonly MagicCrossTableReaderInterface $reader,
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The objects a person owns, serialised, at most {@see self::LIMIT}.
	 *
	 * @param string $userId The person.
	 *
	 * @return array<int, array<string, mixed>> The objects.
	 *
	 * @spec openspec/specs/profile-actions/spec.md#requirement-personal-data-export-must-comply-with-gdpr-article-20
	 */
	public function forUser(string $userId): array {
		if ($userId === '') {
			return [];
		}

		try {
			$pairs = $this->pairs();
			if ($pairs === []) {
				return [];
			}

			$objects = $this->reader->searchAcrossMultipleTables(
				query: ['@self' => ['owner' => $userId], '_limit' => self::LIMIT, '_offset' => 0, '_rbac' => true, '_multitenancy' => false],
				registerSchemaPairs: $pairs
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[OwnedObjectsExport] Could not collect the owned objects: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}

		return array_values(array_map(static fn ($object): array => $object->jsonSerialize(), $objects));
	}//end forUser()

	/**
	 * Every register and schema that has an object table, as entities.
	 *
	 * @return array<int, array{register: \OCA\OpenRegister\Db\Register, schema: \OCA\OpenRegister\Db\Schema}>
	 */
	private function pairs(): array {
		$ids = $this->tables->getAllRegisterSchemaPairs();
		if ($ids === []) {
			return [];
		}

		$registers = $this->byId(entities: $this->registers->findMultipleOptimized(array_values(array_unique(array_column($ids, 'registerId')))));
		$schemas = $this->byId(entities: $this->schemas->findMultipleOptimized(array_values(array_unique(array_column($ids, 'schemaId')))));

		$pairs = [];
		foreach ($ids as $pair) {
			$register = ($registers[(int)$pair['registerId']] ?? null);
			$schema = ($schemas[(int)$pair['schemaId']] ?? null);
			if ($register !== null && $schema !== null) {
				$pairs[] = ['register' => $register, 'schema' => $schema];
			}
		}

		return $pairs;
	}//end pairs()

	/**
	 * Entities keyed by their id.
	 *
	 * @param array<array-key, \OCA\OpenRegister\Db\Register|\OCA\OpenRegister\Db\Schema> $entities The entities.
	 *
	 * @return array<int, \OCA\OpenRegister\Db\Register|\OCA\OpenRegister\Db\Schema>
	 */
	private function byId(array $entities): array {
		$keyed = [];
		foreach ($entities as $entity) {
			$keyed[(int)$entity->getId()] = $entity;
		}

		return $keyed;
	}//end byId()
}//end class
