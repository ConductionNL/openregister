<?php

/**
 * One filter condition of a related-row block, bound to its field expression and placeholder.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

/**
 * The comparison of one filter condition: the parser's operator (`eq`, `gte`, `in`, ...) and the value or values it compares with.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final readonly class RelatedRowComparison {

	/**
	 * Bundle the comparison.
	 *
	 * @param string $operator The parser's operator, not the SQL one.
	 * @param mixed  $value    The value or values.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public string $operator,
		public mixed $value,
	) {
	}//end __construct()
}//end class
