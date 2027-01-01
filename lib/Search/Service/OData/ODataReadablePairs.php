<?php

/**
 * ODataReadablePairs — the register/schema pairs an OData caller may read.
 *
 * A pair is readable when the schema belongs to the register, the caller may read
 * the schema, and the read-purpose guard (when one is configured) lets it through.
 * Split out of ODataService, which serves the documents and the entity sets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\OData
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\OData;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use Throwable;

/**
 * Resolves and lists the register/schema pairs the caller may read over OData.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */
class ODataReadablePairs {

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registers Finds and lists registers, with the caller's rights.
	 * @param SchemaMapperInterface   $schemas   Finds schemas, with the caller's rights.
	 * @param ODataEntityReads        $reads     The schema read rule and the purpose guard.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly ODataEntityReads $reads,
	) {
	}//end __construct()

	/**
	 * Resolve a pair the caller may read.
	 *
	 * @param string $registerRef The register's slug or id.
	 * @param string $schemaRef   The schema's slug or id.
	 *
	 * @return array{0: Register, 1: Schema}
	 *
	 * @throws ODataRefusal 404 when either is unknown or not readable; the purpose guard's own refusal.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function readablePair(string $registerRef, string $schemaRef): array {
		try {
			$register = $this->registers->find($registerRef);
			$schema = (new SchemaRefInRegister(schemas: $this->schemas, registers: $this->registers))
				->find(schemaRef: $schemaRef, register: $register);
		} catch (Throwable $e) {
			throw ODataRefusal::notFound();
		}

		if ($this->isReadableIn(register: $register, schema: $schema) === false) {
			throw ODataRefusal::notFound();
		}

		$this->reads->enforcePurpose(register: $register, schema: $schema);

		return [$register, $schema];
	}//end readablePair()

	/**
	 * Whether the register names the schema and the caller may read it.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return bool True when the pair is readable.
	 */
	private function isReadableIn(Register $register, Schema $schema): bool {
		return in_array($schema->getId(), array_map('intval', $register->getSchemas()), true) === true
			&& $this->reads->mayRead(schema: $schema) === true;
	}//end isReadableIn()

	/**
	 * Every register/schema pair the caller may read and needs no refused purpose for.
	 *
	 * The schemas are preloaded in one query (with the caller's organisation filter, as find()
	 * reads them), so each find() below is answered from the request's find cache.
	 *
	 * @return list<array{0: Register, 1: Schema}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 */
	public function readablePairs(): array {
		$pairs     = [];
		$registers = $this->registers->findAll();
		$this->schemas->preloadFiltered(ids: self::schemaIdsOf(registers: $registers));
		foreach ($registers as $register) {
			foreach (($register->getSchemas() ?? []) as $schemaId) {
				$schema = $this->readableSchema(register: $register, schemaId: $schemaId);
				if ($schema !== null) {
					$pairs[] = [$register, $schema];
				}
			}
		}

		return $pairs;
	}//end readablePairs()

	/**
	 * A schema of the register that the caller may read and needs no refused purpose for.
	 *
	 * @param Register $register The register that names the schema.
	 * @param mixed    $schemaId The schema id as the register stores it.
	 *
	 * @return Schema|null The schema, or null when it is unknown, not readable or its purpose is refused.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	private function readableSchema(Register $register, mixed $schemaId): ?Schema {
		try {
			$schema = $this->schemas->find((int)$schemaId);
		} catch (Throwable $e) {
			return null;
		}

		if ($this->reads->mayRead(schema: $schema) === false
			|| $this->reads->allowsPurpose(register: $register, schema: $schema) === false
		) {
			return null;
		}

		return $schema;
	}//end readableSchema()

	/**
	 * The schema ids the registers name, each once.
	 *
	 * @param array<int, Register> $registers The registers.
	 *
	 * @return array<int, int> The ids.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 */
	private static function schemaIdsOf(array $registers): array {
		$ids = [];
		foreach ($registers as $register) {
			foreach (($register->getSchemas() ?? []) as $schemaId) {
				if (is_numeric($schemaId) === true) {
					$ids[(int)$schemaId] = (int)$schemaId;
				}
			}
		}

		return array_values($ids);
	}//end schemaIdsOf()
}//end class
