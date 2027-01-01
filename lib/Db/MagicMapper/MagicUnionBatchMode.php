<?php

/**
 * MagicUnionBatchMode
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * How one UNION ALL statement runs: whether it also counts its total, and
 * whether it picks the page on its keys only.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-multi-schema-search-orders-the-same-on-every-path
 */
final readonly class MagicUnionBatchMode {

	/**
	 * Constructor.
	 *
	 * @param bool $withTotal    Also count every row the statement matches before paging.
	 * @param bool $pageKeysOnly Project only the metadata and the order's property columns.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The total is asked for by the single-statement path only; the search paths pick their page on keys
	 */
	public function __construct(
		public bool $withTotal=false,
		public bool $pageKeysOnly=false,
	) {
	}//end __construct()
}//end class
