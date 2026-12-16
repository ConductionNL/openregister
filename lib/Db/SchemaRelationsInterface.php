<?php

/**
 * SchemaRelationsInterface: the schema relations of SchemaMapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * How schemas refer to and extend each other, and where their properties come from.
 *
 * A role of {@see SchemaMapperInterface}, which extends it.
 */
interface SchemaRelationsInterface {

	/**
	 * Find schemas that have properties referencing the given schema
	 *
	 * This method searches through all schemas to find ones that have properties
	 * with $ref pointing to the target schema, indicating a relationship.
	 *
	 * @param Schema|int|string $schema The target schema to find references to
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the target schema does not exist
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple target schemas are found
	 * @throws \OCP\DB\Exception If a database error occurs
	 *
	 * @return Schema[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Schema>
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function getRelated(Schema|int|string $schema): array;

	/**
	 * Recursively check if properties contain a reference to the target schema
	 *
	 * This method searches through properties recursively to find $ref values
	 * that match the target schema's ID, files: UUID, rbac: or slug.
	 *
	 * @param array  $properties The properties array to search through
	 * @param Schema $target     The schema whose id, uuid or slug a reference names
	 *
	 * @return bool True if a reference to the target schema is found
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)      Recursive reference checking requires many conditions
	 */
	public function hasReferenceToSchema(array $properties, Schema $target): bool;

	/**
	 * Get property source metadata for a schema
	 *
	 * Returns metadata about each property indicating whether it's native (defined in this schema)
	 * or inherited (from a parent schema via allOf). For inherited properties, shows the source schema.
	 *
	 * @param Schema $schema The schema to analyze
	 *
	 * @return array<string, array<string, string|null>> Property metadata keyed by property name
	 *
	 * @psalm-return array<string,
	 *     array{source: 'native'|'inherited', inheritedFrom: string|null}>
	 */
	public function getPropertySourceMetadata(Schema $schema): array;

	/**
	 * Find schemas that compose with a given schema
	 *
	 * Returns an array of schema UUIDs for schemas that reference the given schema
	 * in their allOf, oneOf, or anyOf composition patterns.
	 *
	 * @param Schema|int|string $schema The schema, or its ID, UUID or slug to look it up by.
	 *
	 * @return array Array of schema UUIDs that compose with this schema
	 *
	 * @psalm-return list{0?: mixed,...}
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)      Schema composition search requires many conditional checks
	 */
	public function findExtendedBy(Schema|int|string $schema): array;

	/**
	 * Find all schema extension relationships in a single query
	 *
	 * Scans all schemas for allOf/oneOf/anyOf references and builds a reverse map
	 * of which schemas extend which. Replaces N individual findExtendedBy() calls
	 * with 1 query.
	 *
	 * @return array<int, string[]> Map of targetSchemaId => [extendingSchemaUuid, ...]
	 */
	public function findAllExtendedBy(): array;
}//end interface
