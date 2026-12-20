<?php

/**
 * OpenRegister GeneratedIdentifierDeclarations
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclarationInterface;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclarationReader;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The generated-identifier declarations an object's schema carries.
 *
 * Built by {@see GeneratedIdentifierListener}; the create path (fill) and the
 * update path (freeze) both ask it, so the two halves of the rule always see
 * the same set of declared properties.
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
 */
final class GeneratedIdentifierDeclarations {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper Resolves the object's schema.
	 * @param LoggerInterface $logger PSR logger.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Every property of the object's schema that declares a generated identifier.
	 *
	 * @param ObjectEntity $object The object being written.
	 *
	 * @return array<string, GeneratedIdentifierDeclarationInterface> Property name to its declaration; empty without a schema.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	public function forObject(ObjectEntity $object): array {
		$schema = $this->loadSchema(object: $object);
		if ($schema === null) {
			return [];
		}

		return $this->declarationsOf(schema: $schema, schemaId: (int)$object->getSchema());

	}//end forObject()

	/**
	 * Every property of a schema that declares a generated identifier.
	 *
	 * The schema id is passed IN rather than read off the entity: `getId()` on a
	 * Nextcloud Entity is answered by `__call`, so a test double cannot be told
	 * what to return for it, and a log line is not worth an untestable branch.
	 *
	 * A malformed declaration is skipped here rather than thrown: the schema
	 * save already refused it, so one that reaches this path came from a
	 * schema written before the validation existed, and refusing every create
	 * on that schema would be a worse answer than issuing no number.
	 *
	 * @param Schema $schema The object's schema.
	 * @param int $schemaId The schema's id, as the object carries it.
	 *
	 * @return array<string, GeneratedIdentifierDeclarationInterface> Property name to its declaration.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `fromProperty()` is a named constructor.
	 *                                       Injecting a factory to build a value object
	 *                                       from an array it already has would add a
	 *                                       collaborator that answers one question and
	 *                                       holds no state.
	 */
	private function declarationsOf(Schema $schema, int $schemaId): array {
		$properties = $schema->getProperties();

		$declarations = [];
		foreach (array_filter($properties, 'is_array') as $name => $property) {
			try {
				$declarations[(string)$name] = GeneratedIdentifierDeclarationReader::fromProperty(property: $property, path: (string)$name);
			} catch (Throwable $failure) {
				$message = '[GeneratedIdentifierListener] schema '.(string)$schemaId.' property '.$name.' has an unusable declaration: ';
				$this->logger->warning(message: $message.$failure->getMessage(), context: ['file' => __FILE__, 'line' => __LINE__]);
			}
		}

		return array_filter($declarations, static fn ($declaration): bool => $declaration !== null);

	}//end declarationsOf()

	/**
	 * Resolve the object's schema, or null when it cannot be read.
	 *
	 * Read WITHOUT the writer's RBAC and multitenancy. The write itself was
	 * already authorised; the schema is only consulted for its declarations.
	 * Read as the writer, a user whose organisation does not own the schema
	 * (a case made from a mail by a municipal adviser) got no declarations,
	 * so the object was stored without the number it declares.
	 *
	 * @param ObjectEntity $object The object being written.
	 *
	 * @return Schema|null The schema, or null.
	 */
	private function loadSchema(ObjectEntity $object): ?Schema {
		$schemaId = (int)$object->getSchema();
		if ($schemaId === 0) {
			return null;
		}

		try {
			return $this->schemaMapper->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $failure) {
			$this->logger->debug(
				sprintf('[GeneratedIdentifierListener] schema %d not readable: %s', $schemaId, $failure->getMessage())
			);
			return null;
		}

	}//end loadSchema()

}//end class
