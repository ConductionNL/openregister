<?php

/**
 * OpenRegister schema-migration list parameters
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\QueryPage;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\IRequest;

/**
 * The paging and outcome filter of the schema-migration list routes, read from the request.
 *
 * `_limit` and `_offset` are read as integers, and are absent when they are missing or not numeric.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class MigrationListParams {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The list query of a changelog or run listing: unbounded without a `_limit`.
	 *
	 * @return ListQuery
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function listQuery(): ListQuery {
		$ints = new RequestIntParam(request: $this->request);

		return new ListQuery(limit: ($ints->read(name: '_limit') ?? ListQuery::UNBOUNDED), offset: $ints->read(name: '_offset'));
	}//end listQuery()

	/**
	 * The filter of a run's entries: the `outcome` when it is a string, and the page.
	 *
	 * @return OutcomeFilter
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function outcomeFilter(): OutcomeFilter {
		$ints    = new RequestIntParam(request: $this->request);
		$outcome = $this->request->getParam('outcome');
		if (is_string($outcome) === false) {
			$outcome = null;
		}

		return new OutcomeFilter(
			outcome: $outcome,
			page: new QueryPage(limit: $ints->read(name: '_limit'), offset: $ints->read(name: '_offset'))
		);
	}//end outcomeFilter()
}//end class
