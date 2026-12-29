<?php

/**
 * OpenRegister export run filters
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

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Core\DateInputParserInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The filters of the export run listing: which query parameters narrow it and how its period is read.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ExportRunFilters {
	/**
	 * The query parameters that narrow the listing, in the order they are passed on.
	 *
	 * @var array<int, string>
	 */
	private const FILTER_KEYS = ['register', 'schema', 'profile', 'source', 'status', 'format', 'actor', 'from', 'until'];

	/**
	 * The filters that bound the period the export was produced in; they must parse as dates.
	 *
	 * @var array<int, string>
	 */
	private const PERIOD_KEYS = ['from', 'until'];

	/**
	 * Bundle the request.
	 *
	 * @param IRequest                    $request The request.
	 * @param DateInputParserInterface $dates   Parses the period bounds.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly DateInputParserInterface $dates,
	) {
	}//end __construct()

	/**
	 * The non-blank filter parameters of the request, as text.
	 *
	 * @return array<string, string> The filters, in the order of FILTER_KEYS
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function requested(): array {
		$filters = [];
		foreach (self::FILTER_KEYS as $key) {
			$value = $this->request->getParam(key: $key);
			if ($value !== null && $value !== '') {
				$filters[$key] = (string)$value;
			}
		}

		return $filters;
	}//end requested()


	/**
	 * Refuse a period bound that is not a date: dropping it would widen the list.
	 *
	 * @param array<string, string> $filters The requested filters
	 *
	 * @return JSONResponse|null A 400 naming the first bound that does not parse, or null
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function periodRefusal(array $filters): ?JSONResponse {
		foreach (self::PERIOD_KEYS as $key) {
			if (isset($filters[$key]) === true && $this->isDate(value: $filters[$key]) === false) {
				return new JSONResponse(
					data: ['error' => sprintf('The %s date "%s" is not a date.', $key, $filters[$key])],
					statusCode: Http::STATUS_BAD_REQUEST
				);
			}
		}

		return null;
	}//end periodRefusal()


	/**
	 * Whether a period bound parses as a date.
	 *
	 * @param string $value The bound as given
	 *
	 * @return bool True when it parses
	 */
	private function isDate(string $value): bool {
		return $this->dates->normalize(value: $value) !== null;
	}//end isDate()

	/**
	 * The period bounds of the filters as dates.
	 *
	 * @param array<string, string> $filters The requested filters, period bounds already checked
	 *
	 * @return array<string, DateTime> The bounds present
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function period(array $filters): array {
		$period = [];
		foreach (self::PERIOD_KEYS as $key) {
			if (isset($filters[$key]) === true) {
				$bound = $this->dates->normalize(value: $filters[$key]);
				if ($bound !== null) {
					$period[$key] = DateTime::createFromImmutable($bound);
				}
			}
		}

		return $period;
	}//end period()

	/**
	 * The listing query: the requested page (limit 1 to 200, default 50; offset at least 0) and the
	 * filters with their period bounds as dates.
	 *
	 * @param array<string, string> $filters The requested filters, period bounds already checked
	 *
	 * @return ListQuery
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function listQuery(array $filters): ListQuery {
		$limit  = (int)($this->request->getParam(key: 'limit') ?? 50);
		$offset = (int)($this->request->getParam(key: 'offset') ?? 0);

		return new ListQuery(
			limit: max(1, min($limit, 200)),
			offset: max(0, $offset),
			filters: array_merge($filters, $this->period(filters: $filters))
		);
	}//end listQuery()
}//end class
