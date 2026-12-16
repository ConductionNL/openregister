<?php
/**
 * SearchResultOrderDateInterface: the ordering date a schema declares for its search results.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Reads the ordering date a result's schema declares, as the platform search provider does to break
 * relevance ties.
 *
 * Core owns the declarations (SearchResultDeclarations); the search area asks through this contract.
 *
 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-schema-declares-its-result-title-subline-and-ordering-date-req-psp-002
 */
interface SearchResultOrderDateInterface {

	/**
	 * The ordering date the schema declares, read from one rendered object, as a timestamp.
	 *
	 * @param int                  $schemaId The object's schema.
	 * @param array<string, mixed> $object   The rendered object.
	 *
	 * @return int|null The timestamp, or null when the schema declares none or the object has none.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-schema-declares-its-result-title-subline-and-ordering-date-req-psp-002
	 */
	public function orderDate(int $schemaId, array $object): ?int;
}//end interface
