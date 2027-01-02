<?php

/**
 * OpenRegister MergeSchemaConfig
 *
 * Reads the merge and survivorship annotations of an object's schema.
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
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use Throwable;

/**
 * Reads the merge and survivorship annotations of an object's schema.
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */
class MergeSchemaConfig {

	/**
	 * Default field the merge status is read from when the annotation omits `statusField`.
	 *
	 * @var string
	 */
	public const DEFAULT_STATUS_FIELD = 'status';

	/**
	 * Wire collaborators.
	 *
	 * @param SchemaMapperInterface $schemaMapper Collaborator.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
	) {
	}//end __construct()

	/**
	 * Look up the schema referenced by an object instance.
	 *
	 * @param ObjectEntity $object Object whose schema reference to resolve.
	 *
	 * @return Schema|null Resolved schema, or null on lookup failure.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function loadSchema(ObjectEntity $object): ?Schema {
		$ref = $object->getSchema();
		if ($ref === null || $ref === '') {
			return null;
		}

		try {
			// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
			return $this->schemaMapper->find($ref, _multitenancy: false, _rbac: false);
		} catch (Throwable) {
			return null;
		}
	}//end loadSchema()

	/**
	 * Read the `x-openregister-merge` configuration block.
	 *
	 * @param Schema|null $schema Schema to inspect.
	 *
	 * @return array<string, mixed> Merge config (empty array when absent — callers fall back to defaults).
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function getMergeConfig(?Schema $schema): array {
		if ($schema === null) {
			return [];
		}

		$config = ($schema->getConfiguration() ?? []);
		$value = ($config['x-openregister-merge'] ?? null);
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end getMergeConfig()

	/**
	 * Read the `x-openregister-survivorship` configuration block.
	 *
	 * @param Schema|null $schema Schema to inspect.
	 *
	 * @return array<string, mixed> Survivorship config (empty array when absent).
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function getSurvivorshipConfig(?Schema $schema): array {
		if ($schema === null) {
			return [];
		}

		$config = ($schema->getConfiguration() ?? []);
		$value = ($config['x-openregister-survivorship'] ?? null);
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end getSurvivorshipConfig()

	/**
	 * The fields the merge machinery owns on a schema: status, golden record and provenance.
	 *
	 * @param Schema|null $schema The schema, when known.
	 *
	 * @return array<int, string> Field names.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function engineFields(?Schema $schema): array {
		$survivorship = $this->getSurvivorshipConfig(schema: $schema);

		return [
			(string)($this->getMergeConfig(schema: $schema)['statusField'] ?? self::DEFAULT_STATUS_FIELD),
			(string)($survivorship['goldenRecordField'] ?? 'goldenRecord'),
			(string)($survivorship['provenanceField'] ?? 'attributeProvenance'),
		];
	}//end engineFields()

	/**
	 * The machinery-owned fields of the schema an object is stored under.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<int, string> Field names.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function engineFieldsOf(ObjectEntity $object): array {
		return $this->engineFields(schema: $this->loadSchema(object: $object));
	}//end engineFieldsOf()
}//end class
