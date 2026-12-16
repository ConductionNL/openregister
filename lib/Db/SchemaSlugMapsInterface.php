<?php

/**
 * SchemaSlugMapsInterface: the schema id/slug maps of SchemaMapper.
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
 * Id-to-slug and slug-to-id lookups, and the number of registers per schema.
 *
 * A role of {@see SchemaMapperInterface}, which extends it.
 */
interface SchemaSlugMapsInterface {

	/**
	 * Get all schema ID to slug mappings
	 *
	 * @return array<string,string> Array mapping schema IDs to their slugs
	 */
	public function getIdToSlugMap(): array;

	/**
	 * Get all schema slug to ID mappings
	 *
	 * @return array<string,string> Array mapping schema slugs to their IDs
	 */
	public function getSlugToIdMap(): array;

	/**
	 * Resolve a bounded set of schema slugs to their primary-key ids.
	 *
	 * Deliberately NOT `getSlugToIdMap()`: that materialises every schema row
	 * on the instance (1931 on the reference instance) to answer a question
	 * about a handful of slugs. Filtered event subscription runs this on the
	 * object write path, so it must be bounded by the caller's declaration
	 * rather than by the size of the instance.
	 *
	 * A slug is not unique across apps — the same `decision` slug can exist in
	 * two registers — so each slug maps to a LIST of ids and the caller narrows
	 * further (typically by register). Matching is case-insensitive, mirroring
	 * {@see find()}; keys come back lower-cased.
	 *
	 * @param array<int,string> $slugs Schema slugs to resolve.
	 *
	 * @return array<string,array<int,string>> Lower-cased slug => matching ids.
	 *                                         Empty when $slugs is empty.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function findIdsBySlugs(array $slugs): array;

	/**
	 * Get the number of registers associated with each schema
	 *
	 * This method returns an associative array where the key is the schema ID
	 * and the value is the number of registers that reference that schema.
	 *
	 * @phpstan-return array<int,int>  Associative array of schema ID => register count
	 *
	 * @psalm-return array<int, int>
	 * @return int[]
	 */
	public function getRegisterCountPerSchema(): array;
}//end interface
