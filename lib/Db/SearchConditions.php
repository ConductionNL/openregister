<?php

/**
 * SearchConditions: the raw search conditions a mapper listing ORs into its query.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * The SQL conditions a listing ORs together, and the named parameters they bind.
 *
 * @spec exclude mapper read plumbing, not a capability of its own
 */
final class SearchConditions {
	/**
	 * Constructor
	 *
	 * @param array<int, string>   $conditions The conditions, ORed together; none adds no clause.
	 * @param array<string, mixed> $params     The named parameters the conditions bind.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly array $conditions=[],
		public readonly array $params=[],
	) {
	}//end __construct()

	/**
	 * Add the conditions, ORed together, to a query and bind their parameters; no condition adds nothing.
	 *
	 * @param IQueryBuilder $qb The query to narrow.
	 *
	 * @return void
	 *
	 * @spec exclude mapper read plumbing, not a capability of its own
	 */
	public function applyTo(IQueryBuilder $qb): void {
		if ($this->conditions === []) {
			return;
		}

		$qb->andWhere('(' . implode(' OR ', $this->conditions) . ')');
		foreach ($this->params as $name => $value) {
			$qb->setParameter($name, $value);
		}
	}//end applyTo()
}//end class
