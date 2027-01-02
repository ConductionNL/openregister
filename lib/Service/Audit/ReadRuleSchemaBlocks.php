<?php

/**
 * Loads the read-rule block of the schema a read object belongs to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The read-rule block of an object's schema, loaded without RBAC or multitenancy.
 *
 * Fail-soft: an object without a schema, or a schema that cannot be loaded, has no block,
 * so the read entry names no rule rather than failing the read.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */
final class ReadRuleSchemaBlocks {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemas Loads the object's schema.
	 * @param LoggerInterface       $logger  Logs a schema that could not be read.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The block of the object's schema.
	 *
	 * @param ObjectEntityInterface $object The object that was read.
	 *
	 * @return ReadRuleBlock|null The block, or null without a loadable schema.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function of(ObjectEntityInterface $object): ?ReadRuleBlock {
		$schemaId = $object->getSchema();
		if ($schemaId === null || $schemaId === '') {
			return null;
		}

		$schema = $this->schemaOrNull(schemaId: $schemaId);
		if ($schema === null) {
			return null;
		}

		return new ReadRuleBlock(authorization: $schema->getAuthorization(), version: $schema->getVersion());
	}//end of()

	/**
	 * The schema with this id, or null (logged) when it cannot be loaded.
	 *
	 * @param string $schemaId The object's schema id.
	 *
	 * @return Schema|null The schema.
	 */
	private function schemaOrNull(string $schemaId): ?Schema {
		try {
			return $this->schemas->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ReadRuleResolver] schema of a read object could not be loaded; the read entry names no rule',
				context: ['schema' => $schemaId, 'exception' => $e::class]
			);
			return null;
		}
	}//end schemaOrNull()
}//end class
