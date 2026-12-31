<?php

/**
 * One search over the registers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\RegisterListing;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * A register search: the page and column filters, raw search conditions with their parameters, and the extensions.
 *
 * Read by {@see RegisterService::searchRegisters()} and {@see RegisterService::searchRegistersSerialized()}.
 *
 * @spec openspec/specs/register-service-extensions/spec.md
 */
final readonly class RegisterSearch {
	/**
	 * Constructor.
	 *
	 * @param ListQuery            $query            Limit (unbounded for every row), offset and column filters; every row by default.
	 * @param array<mixed>         $searchConditions SQL fragments, joined with OR.
	 * @param array<mixed>         $searchParams     Parameter name to value for those fragments.
	 * @param array<string>        $extend           Extension keys to apply when serializing (`schemas`, `@self.stats`).
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 */
	public function __construct(
		public ListQuery $query=new ListQuery(limit: ListQuery::UNBOUNDED, offset: 0),
		public array $searchConditions = [],
		public array $searchParams = [],
		public array $extend = [],
	) {
	}//end __construct()

	/**
	 * This search on one page: a null limit reads every row, null filters filter nothing.
	 *
	 * @param int|null   $limit   Maximum number of registers, or null for no limit.
	 * @param int|null   $offset  Number of registers to skip.
	 * @param array|null $filters Column filters.
	 *
	 * @return self The same search with that page and those filters.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 */
	public function paged(?int $limit, ?int $offset, ?array $filters): self {
		return new self(
			query: new ListQuery(limit: ($limit ?? ListQuery::UNBOUNDED), offset: $offset, filters: ($filters ?? [])),
			searchConditions: $this->searchConditions,
			searchParams: $this->searchParams,
			extend: $this->extend
		);
	}//end paged()

	/**
	 * The mapper listing for this search: its page (unbounded when no limit is set,
	 * offset 0 when none is set), filters and raw search conditions.
	 *
	 * @param bool $multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return RegisterListing The listing the register mapper reads.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 */
	public function listing(bool $multitenancy): RegisterListing {
		return new RegisterListing(
			query: new ListQuery(
				limit: ($this->query->limitOrNull() ?? ListQuery::UNBOUNDED),
				offset: ($this->query->offset ?? 0),
				filters: $this->query->filters
			),
			searchConditions: $this->searchConditions,
			searchParams: $this->searchParams,
			multitenancy: $multitenancy
		);
	}//end listing()
}//end class
