<?php

/**
 * KeywordChunkSearch: one keyword search over chunk text.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The query text, result cap and filters of one chunk keyword search, and
 * whether a platform without ranked search may answer with an unranked scan.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class KeywordChunkSearch {
	/**
	 * Bundle the search inputs.
	 *
	 * @param string $query                 Search query text.
	 * @param int    $limit                 Maximum number of results.
	 * @param array  $filters               Optional filters (source_type).
	 * @param bool   $unrankedFallback      When true, non-PostgreSQL platforms run an unranked
	 *                                      `LIKE` scan over `text_content` instead of returning `[]`.
	 * @param array  $termGroups            The query as groups of alternatives (a dictionary-expanded term,
	 *                                      #4038): a chunk matches when it holds one alternative of every
	 *                                      group. Empty: the query text as written.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parameter object: each flag is a named readonly field, the remedy this rule asks for.
	 */
	public function __construct(
		public readonly string $query,
		public readonly int $limit,
		public readonly array $filters=[],
		public readonly bool $unrankedFallback=false,
		public readonly array $termGroups=[],
	) {
	}//end __construct()

	/**
	 * The source type filter, when one is set.
	 *
	 * @return mixed The filter value; null when absent.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function sourceType(): mixed {
		return $this->filters['source_type'] ?? null;
	}//end sourceType()

	/**
	 * The SQL row cap: at least one.
	 *
	 * @return int The cap.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function rowCap(): int {
		return max(1, $this->limit);
	}//end rowCap()
}//end class
