<?php

/**
 * FieldOrder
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

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * One `_order` field of a search, bound to the query it orders: the field
 * as requested and its direction, ASC or DESC.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-multi-field-sorting-with-metadata-and-relevance-support
 */
final class FieldOrder {

	/**
	 * ASC or DESC.
	 *
	 * @var string
	 */
	public readonly string $direction;

	/**
	 * Constructor.
	 *
	 * @param IQueryBuilder $qb        The query the field orders.
	 * @param string        $field     The field as requested.
	 * @param mixed         $direction The direction as requested: ASC or DESC in any case, ASC for anything else.
	 */
	public function __construct(
		public readonly IQueryBuilder $qb,
		public readonly string $field,
		mixed $direction
	) {
		$this->direction = $this->sqlDirection(requested: $direction);
	}//end __construct()

	/**
	 * The SQL direction of a requested one: ASC or DESC in any case, ASC for anything else.
	 *
	 * @param mixed $requested The direction as requested.
	 *
	 * @return string ASC or DESC
	 */
	private function sqlDirection(mixed $requested): string {
		$direction = strtoupper($requested);
		if (in_array($direction, ['ASC', 'DESC'], true) === false) {
			return 'ASC';
		}

		return $direction;
	}//end sqlDirection()
}//end class
