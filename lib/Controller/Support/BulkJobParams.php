<?php

/**
 * BulkJobParams
 *
 * The request parameters of the bulk-job endpoints.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\QueryPage;
use OCP\IRequest;

/**
 * Reads the request parameters of BulkJobsController: page size and offset, the
 * member filter, array and integer parameters and the justification.
 *
 * Split from BulkJobsController, which builds it; parsing is unchanged.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 */
final class BulkJobParams {

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request being served.
	 * @param int      $maxPage The largest page a caller may ask for.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly int $maxPage,
	) {
	}//end __construct()

	/**
	 * The outcome filter and page of the members request.
	 *
	 * @return OutcomeFilter The filter.
	 */
	public function memberFilter(): OutcomeFilter {
		$outcome = $this->nullableString(value: $this->request->getParam('outcome'));
		$limit = $this->pageSize(value: $this->request->getParam('limit'), fallback: 100);
		$offset = $this->pageOffset(value: $this->request->getParam('offset'));

		return new OutcomeFilter(outcome: $outcome, page: new QueryPage(limit: $limit, offset: $offset));
	}//end memberFilter()

	/**
	 * Read an array-shaped request parameter.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return array<string, mixed> The parameter, or an empty array.
	 */
	public function arrayParam(string $name): array {
		$value = $this->request->getParam($name);

		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end arrayParam()

	/**
	 * Read a page-size parameter, bounded by the largest page.
	 *
	 * @param mixed $value The raw parameter.
	 * @param int $fallback The value to use when none was sent.
	 *
	 * @return int The page size.
	 */
	public function pageSize(mixed $value, int $fallback): int {
		if ($value === null || is_numeric($value) === false) {
			return $fallback;
		}

		return (int)max(1, min($this->maxPage, (int)$value));
	}//end pageSize()

	/**
	 * Read an offset parameter.
	 *
	 * Deliberately NOT bounded by the page size: a job may carry a thousand
	 * members, and capping the offset at one page would make the members
	 * beyond it unreachable while the route still answered 200.
	 *
	 * @param mixed $value The raw parameter.
	 *
	 * @return int The offset.
	 */
	public function pageOffset(mixed $value): int {
		if ($value === null || is_numeric($value) === false) {
			return 0;
		}

		return (int)max(0, (int)$value);
	}//end pageOffset()

	/**
	 * The optional justification parameter.
	 *
	 * @return string|null The justification, or null when none was sent.
	 */
	public function justification(): ?string {
		return $this->nullableString(value: $this->request->getParam('justification'));
	}//end justification()

	/**
	 * Read an optional string parameter.
	 *
	 * @param mixed $value The raw parameter.
	 *
	 * @return string|null The value, or null when none was sent.
	 */
	public function nullableString(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end nullableString()

	/**
	 * Read an optional numeric parameter.
	 *
	 * @param mixed $value The raw parameter.
	 *
	 * @return int|null The value, or null.
	 */
	public function nullableInt(mixed $value): ?int {
		if ($value === null || is_numeric($value) === false) {
			return null;
		}

		return (int)$value;
	}//end nullableInt()
}//end class
