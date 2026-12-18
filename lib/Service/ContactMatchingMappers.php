<?php

/**
 * The schema and register mappers contact matching searches through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * The schema and register mappers contact matching searches through.
 *
 * @spec openspec/specs/integration-contacts/spec.md
 */
final class ContactMatchingMappers {
	/**
	 * The contact-linked register/schema pairs, once read (per-request memo).
	 *
	 * @var list<array{register: int, schema: int}>|null
	 */
	private ?array $contactPairs = null;

	/**
	 * Bundle the collaborators.
	 *
	 * @param SchemaMapperInterface   $schemaMapper   Schema mapper.
	 * @param RegisterMapperInterface $registerMapper Register mapper.
	 *
	 * @spec openspec/specs/integration-contacts/spec.md
	 */
	public function __construct(
		public readonly SchemaMapperInterface $schemaMapper,
		public readonly RegisterMapperInterface $registerMapper,
	) {
	}//end __construct()

	/**
	 * The register/schema pairs whose schema declares `linkedTypes: ["contacts"]`, read once.
	 *
	 * `contacts` is the id a schema can store (the ContactsProvider id and the linked-entity-types
	 * vocabulary). Objects live in one table per register and schema, so matching searches each pair.
	 * Fails closed: when the schemas or registers cannot be read there is nothing to search.
	 *
	 * @return list<array{register: int, schema: int}> The pairs.
	 *
	 * @spec openspec/specs/integration-contacts/spec.md
	 */
	public function contactPairs(): array {
		if ($this->contactPairs === null) {
			try {
				$this->contactPairs = $this->readContactPairs();
			} catch (\Throwable $e) {
				$this->contactPairs = [];
			}
		}

		return $this->contactPairs;
	}//end contactPairs()

	/**
	 * Read the contact pairs from the schema and register mappers.
	 *
	 * @return list<array{register: int, schema: int}> The pairs.
	 *
	 * @spec openspec/specs/integration-contacts/spec.md
	 */
	private function readContactPairs(): array {
		$pairs = [];
		foreach ($this->schemaMapper->findAll(_multitenancy: false) as $schema) {
			$schemaId = $schema->getId();
			if ($schemaId === null || in_array('contacts', $schema->getLinkedTypes(), true) === false) {
				continue;
			}

			foreach ($this->registerMapper->getAllRegisterIdsWithSchema(schemaId: (int) $schemaId) as $registerId) {
				$pairs[] = ['register' => (int) $registerId, 'schema' => (int) $schemaId];
			}
		}

		return $pairs;
	}//end readContactPairs()
}//end class
