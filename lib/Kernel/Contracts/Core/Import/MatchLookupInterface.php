<?php
/**
 * MatchLookupInterface: the import's match-key lookup, as a caller outside Core asks it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core\Import;

/**
 * Which existing objects a mapped row's match key hits.
 *
 * Core's Service/Import/MatchResolver implements this port, and CoreServiceBindings
 * binds it there; the import preview types against this one.
 */
interface MatchLookupInterface {

	/**
	 * The uuids of the objects the query's match key hits, capped.
	 *
	 * @param MatchQuery $query The mapped object, the declared key and the target table.
	 *
	 * @return array<int, string> The uuids the key hit, capped.
	 *
	 * @throws MatchLookupFailedException When the lookup cannot run.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	public function matchesOf(MatchQuery $query): array;
}//end interface
