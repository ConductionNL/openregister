<?php

/**
 * One register listing: the page, the raw search conditions and the organisation filter.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * What RegisterMapper::findListed() is asked: which page of which registers, under which filter.
 *
 * The parameter of {@see RegisterMapperInterface::findListed()}, so callers in any area
 * build it: a plain value object over {@see ListQuery}, counted to Kernel with the port.
 * A read that needs a page, raw search conditions or search parameters asks through it;
 * {@see RegisterMapperInterface::findAll()} takes only column filters and the organisation flag.
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
 */
final readonly class RegisterListing {
	/**
	 * Constructor.
	 *
	 * @param ListQuery    $query            Limit (unbounded for every row), offset and column filters.
	 * @param array<mixed> $searchConditions SQL fragments, joined with OR.
	 * @param array<mixed> $searchParams     Parameter name to value for those fragments.
	 * @param bool         $multitenancy     Whether the organisation filter applies.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The organisation filter is on or off.
	 */
	public function __construct(
		public ListQuery $query=new ListQuery(limit: ListQuery::UNBOUNDED, offset: 0),
		public array $searchConditions=[],
		public array $searchParams=[],
		public bool $multitenancy=true,
	) {
	}//end __construct()

	/**
	 * Whether this listing asks for every row, unfiltered: the list the request remembers.
	 *
	 * @return bool True for no page size, no offset, no column filter and no search condition.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function asksEveryRow(): bool {
		return $this->query->limitOrNull() === null
			&& ($this->query->offset ?? 0) === 0
			&& empty($this->query->filters) === true
			&& empty($this->searchConditions) === true;
	}//end asksEveryRow()

	/**
	 * OR this listing's raw search conditions into the query and bind their parameter values.
	 *
	 * Nothing is added, and no parameter is bound, when there are no conditions.
	 *
	 * @param IQueryBuilder $qb The query to add the conditions to.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function applySearchConditions(IQueryBuilder $qb): void {
		if (empty($this->searchConditions) === true) {
			return;
		}

		$qb->andWhere('(' . implode(' OR ', $this->searchConditions) . ')');
		foreach ($this->searchParams as $param => $value) {
			$qb->setParameter($param, $value);
		}
	}//end applySearchConditions()
}//end class
