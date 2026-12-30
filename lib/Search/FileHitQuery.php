<?php

/**
 * OpenRegister FileHitQuery
 *
 * What the file arm of the unified search looks for: the term and the schemas
 * a file's object must belong to.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-searches-file-content-beside-object-data
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

/**
 * The trimmed term and the searchable schemas of one {@see FileHitSearch::search()} call.
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-searches-file-content-beside-object-data
 */
final class FileHitQuery {

	/**
	 * The search term, trimmed.
	 *
	 * @var string
	 */
	public readonly string $term;

	/**
	 * The searched schema ids, as keys.
	 *
	 * @var array<int, int>
	 */
	private readonly array $allowed;

	/**
	 * Build a query.
	 *
	 * @param string           $term      The search term.
	 * @param list<int|string> $schemaIds The searchable schemas, already narrowed by the scopes.
	 */
	public function __construct(string $term, array $schemaIds) {
		$this->term    = trim($term);
		$this->allowed = array_flip(array_map('intval', $schemaIds));
	}//end __construct()

	/**
	 * Whether the query cannot match anything: no term or no schema.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-searches-file-content-beside-object-data
	 */
	public function isEmpty(): bool {
		return $this->term === '' || $this->allowed === [];
	}//end isEmpty()

	/**
	 * Whether an object of this schema is among the searched schemas.
	 *
	 * @param int $schemaId The object's schema id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-searches-file-content-beside-object-data
	 */
	public function allows(int $schemaId): bool {
		return isset($this->allowed[$schemaId]);
	}//end allows()
}//end class
