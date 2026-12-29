<?php

/**
 * Reads stored relation rows with their labels resolved, and the relation a schema property declares.
 *
 * The read half of ObjectRelationService: the vocabulary key of a row is resolved
 * against the schema that declares it, so a renamed type renames every row at once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Relation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Relation;

use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\Schema;
use Psr\Log\LoggerInterface;

/**
 * Renders relation rows and relation declarations for a client.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
class RelationRowReader implements ObjectRelationReaderInterface {
	/**
	 * Shapes the fields of the rows this class writes or reads.
	 *
	 * @var RelationRowFields
	 */
	private readonly RelationRowFields $fields;

	/**
	 * Constructor.
	 *
	 * @param ObjectRelationStores $stores The relation row mapper, the schema mapper and the vocabulary.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function __construct(
		private readonly ObjectRelationStores $stores,
		private readonly LoggerInterface $logger,
	) {
		$this->fields = new RelationRowFields();
	}//end __construct()

	/**
	 * The relation declaration one property of one schema carries.
	 *
	 * The caller asking is a controller that holds a schema id and a property
	 * name and needs the inheritance and the type the schema declares for it.
	 *
	 * @param int|null $schemaId The schema holding the property.
	 * @param string $property The property name.
	 * @param string $language The BCP-47 tag.
	 *
	 * @return array<string, mixed>|null The descriptor.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function declarationFor(?int $schemaId, string $property, string $language = 'nl'): ?array {
		// No schema reads as no declaration: the resolver answers null for it.
		$schema = $this->schemaOrNull(schemaId: $schemaId);
		return $this->stores->relationTypes->descriptorFor(schema: $schema, property: $property, language: $language);
	}//end declarationFor()

	/**
	 * The schema behind an id, or null when there is none or it cannot be found.
	 *
	 * Metadata only, so the read is not scoped to the caller.
	 *
	 * @param int|null $schemaId The schema id.
	 *
	 * @return Schema|null The schema.
	 */
	private function schemaOrNull(?int $schemaId): ?Schema {
		if ($schemaId === null) {
			return null;
		}

		try {
			return $this->stores->schemaMapper->find($schemaId, _rbac: false, _multitenancy: false);
		} catch (\Exception $e) {
			return null;
		}
	}//end schemaOrNull()

	/**
	 * Every stored relation row touching an object, with its labels resolved.
	 *
	 * Rows where the object is the SOURCE read with the near label; rows where
	 * it is the TARGET read with the inverse. Both are returned together
	 * because that is how a panel shows them, and asking the caller to make
	 * two calls and merge them is asking the caller to get the direction wrong.
	 *
	 * @param string $objectUuid The object.
	 * @param string $language The BCP-47 tag to resolve labels in.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function relationsFor(string $objectUuid, string $language = 'nl'): array {
		$rows = [];

		foreach ($this->stores->mapper->findBySource(sourceUuid: $objectUuid) as $row) {
			$rows[] = $this->render(row: $row, direction: RelationTypeResolverInterface::DIRECTION_OUTGOING, language: $language);
		}

		foreach ($this->stores->mapper->findByTarget(targetUuid: $objectUuid) as $row) {
			$rows[] = $this->render(row: $row, direction: RelationTypeResolverInterface::DIRECTION_INCOMING, language: $language);
		}

		return $rows;
	}//end relationsFor()

	/**
	 * One stored row as a client reads it.
	 *
	 * The vocabulary key is resolved against the schema that declares it, not
	 * against what the row was stored with, so renaming a relation type in a
	 * schema renames it everywhere at once rather than only on rows written
	 * after the rename.
	 *
	 * @param ObjectRelation $row The stored row.
	 * @param string $direction One of RelationTypeResolverInterface::DIRECTION_*.
	 * @param string $language The BCP-47 tag.
	 *
	 * @return array<string, mixed> The rendered row.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function render(ObjectRelation $row, string $direction, string $language = 'nl'): array {
		$descriptor = $this->descriptorOf(row: $row, language: $language);
		$relation   = $this->stores->relationTypes->row(descriptor: $descriptor, direction: $direction, path: null);

		return $this->withRelation(row: $row, relation: $relation);
	}//end render()

	/**
	 * The row as JSON with its relation reading, origin and kind under `relation`.
	 *
	 * @param ObjectRelation       $row      The relation row.
	 * @param array<string, mixed> $relation The reading of the relation in one direction.
	 *
	 * @return array<string, mixed> The rendered row.
	 */
	private function withRelation(ObjectRelation $row, array $relation): array {
		$rendered = $row->jsonSerialize();
		$relation['origin'] = $row->getOrigin();
		$relation['kind']   = $row->getKind();
		$rendered['relation'] = $relation;

		return $rendered;
	}//end withRelation()

	/**
	 * Resolve a row's labels: from the schema when it names a type, from the
	 * row itself otherwise.
	 *
	 * A stored row ALWAYS resolves to a descriptor, never to null: a row that
	 * names no type and carries no label still reads by its origin, because
	 * "split from" is a better answer than an empty line, and because a caller
	 * that has to handle null is a caller that will render nothing.
	 *
	 * @param ObjectRelation $row The stored row.
	 * @param string $language The BCP-47 tag.
	 *
	 * @return array<string, mixed> The descriptor.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function descriptorOf(ObjectRelation $row, string $language): array {
		return ($this->vocabularyDescriptor(row: $row, language: $language) ?? $this->storedDescriptor(row: $row));
	}//end descriptorOf()

	/**
	 * The descriptor the row's relation type has in its source schema's vocabulary, when it resolves.
	 *
	 * @param ObjectRelation $row      The stored row.
	 * @param string         $language The BCP-47 tag.
	 *
	 * @return array<string, mixed>|null The descriptor.
	 */
	private function vocabularyDescriptor(ObjectRelation $row, string $language): array|null {
		if ($row->getRelationType() === null || $row->getSourceSchema() === null) {
			return null;
		}

		return $this->typeInSchema(row: $row, language: $language);
	}//end vocabularyDescriptor()

	/**
	 * The descriptor of a row's relation type in its source schema's vocabulary; null when it or the schema does not resolve.
	 *
	 * @param ObjectRelation $row      The stored row, naming a relation type and a source schema.
	 * @param string         $language The BCP-47 tag.
	 *
	 * @return array<string, mixed>|null The descriptor.
	 */
	private function typeInSchema(ObjectRelation $row, string $language): array|null {
		$schemaId = (int)$row->getSourceSchema();
		$type     = (string)$row->getRelationType();
		try {
			$schema = $this->stores->schemaMapper->find($schemaId, _rbac: false, _multitenancy: false);
			$descriptors = $this->stores->relationTypes->descriptors(schema: $schema, language: $language);
			return $this->fields->descriptorOfType(descriptors: $descriptors, type: $type);
		} catch (\Exception $e) {
			$this->logger->debug(
				message: '[ObjectRelationService] Could not resolve a relation type against its schema',
				context: ['file' => __FILE__, 'line' => __LINE__, 'type' => $type]
			);
			return null;
		}
	}//end typeInSchema()

	/**
	 * The descriptor a stored row carries itself, for a type no vocabulary resolves.
	 *
	 * @param ObjectRelation $row The stored row.
	 *
	 * @return array<string, mixed> The descriptor.
	 */
	private function storedDescriptor(ObjectRelation $row): array {
		$label = $row->getLabel();
		if ($label === null || trim($label) === '') {
			$label = $this->defaultLabelFor(origin: (string)$row->getOrigin());
		}

		return [
			'property' => null,
			'type' => $row->getRelationType(),
			'label' => $label,
			'inverseLabel' => ($row->getInverseLabel() ?? RelationTypeResolverInterface::FALLBACK_INVERSE_LABEL),
			'symmetric' => (bool)$row->getSymmetric(),
			'inherits' => [],
		];
	}//end storedDescriptor()

	/**
	 * What a row reads as when nothing named it.
	 *
	 * @param string $origin The row's origin.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	private function defaultLabelFor(string $origin): string {
		return match ($origin) {
			ObjectRelation::ORIGIN_SPLIT => 'split from',
			ObjectRelation::ORIGIN_DERIVE => 'part of',
			ObjectRelation::ORIGIN_PROSE => 'mentions',
			default => 'related to',
		};
	}//end defaultLabelFor()

}//end class
