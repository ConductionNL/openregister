<?php

/**
 * MagicUnionBatch
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * One UNION ALL statement of a multi-schema search: the query it answers, the
 * register+schema pairs it reads, the columns that order as text, and whether
 * it also counts its total and picks the page on its keys only.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-multi-schema-search-orders-the-same-on-every-path
 */
final readonly class MagicUnionBatch {

	/**
	 * Constructor.
	 *
	 * @param array         $query               Search parameters.
	 * @param array         $registerSchemaPairs Register+schema pairs, already bounded by the caller.
	 * @param array<string> $textColumns         The property columns that order as text.
	 * @param bool          $withTotal           Also count every row the statement matches before paging.
	 * @param bool          $pageKeysOnly        Project only the metadata and the order's property columns.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The total is asked for by the single-statement path only; the search paths pick their page on keys
	 */
	public function __construct(
		public array $query,
		public array $registerSchemaPairs,
		public array $textColumns=[],
		public bool $withTotal=false,
		public bool $pageKeysOnly=false,
	) {
	}//end __construct()
}//end class
