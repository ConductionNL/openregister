<?php

/**
 * OpenRegister search trail query parameters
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
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Core\DateInputParserInterface;
use OCA\OpenRegister\Service\SearchPeriod;
use OCP\IRequest;

/**
 * Reads the pagination, filter, sort, search and date parameters the search
 * trail routes take from the request.
 *
 * @spec openspec/specs/datetime-input-handling/spec.md
 */
final class SearchTrailQueryParams {
	/**
	 * Request keys that are pagination, search or sort, each in a plain and an underscore-prefixed form.
	 */
	private const PREFIXABLE_KEYS = ['limit', 'offset', 'page', 'search', 'sort', 'order'];

	/**
	 * Request keys that are dates or system fields.
	 */
	private const SYSTEM_KEYS = ['from', 'to', '_route', 'id'];

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request The request the parameters come from.
	 * @param DateInputParserInterface $dates   Reads the date parameters.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly DateInputParserInterface $dates,
	) {
	}//end __construct()

	/**
	 * Extract pagination, filter, and search parameters from request
	 *
	 * @return array Request parameters including pagination and filters
	 *
	 * @spec openspec/specs/datetime-input-handling/spec.md
	 */
	public function all(): array {
		$params = $this->request->getParams();

		return $this->positionParams(params: $params) + [
			'filters' => $this->filterParams(params: $params),
			'sort' => $this->sortParams(params: $params),
			// Prioritize the underscore-prefixed search parameter.
			'search' => $params['_search'] ?? $params['search'] ?? null,
			// An invalid date is ignored.
			'from' => $this->dateParam(params: $params, name: 'from'),
			'to' => $this->dateParam(params: $params, name: 'to'),
		];
	}//end all()

	/**
	 * The date range of the request, as a search period; an invalid date is ignored.
	 *
	 * @return SearchPeriod The period.
	 *
	 * @spec openspec/specs/datetime-input-handling/spec.md
	 */
	public function period(): SearchPeriod {
		$params = $this->request->getParams();

		return new SearchPeriod(from: $this->dateParam(params: $params, name: 'from'), to: $this->dateParam(params: $params, name: 'to'));
	}//end period()

	/**
	 * The next and previous page links of a listing, rewritten from the URI of the request.
	 *
	 * @return SearchTrailPageLinks The links.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-3
	 */
	public function pageLinks(): SearchTrailPageLinks {
		return new SearchTrailPageLinks(currentUrl: $this->request->getRequestUri());
	}//end pageLinks()

	/**
	 * The limit, offset and page of the request; a page without an offset sets the offset.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array{limit: int, offset: int|null, page: int|null} The position parameters.
	 */
	private function positionParams(array $params): array {
		// The plain name wins over the underscore-prefixed one.
		$limit = $this->intParam(params: $params, name: 'limit') ?? 20;
		$offset = $this->intParam(params: $params, name: 'offset');
		$page = $this->intParam(params: $params, name: 'page');
		if ($page !== null && $offset === null) {
			$offset = ($page - 1) * $limit;
		}

		return ['limit' => $limit, 'offset' => $offset, 'page' => $page];
	}//end positionParams()

	/**
	 * The sort of the request: newest first, plus the requested field (underscore-prefixed forms win).
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The sort, by field.
	 */
	private function sortParams(array $params): array {
		$sort = ['created' => 'DESC'];
		if (($params['_sort'] ?? null) !== null || (($params['sort'] ?? null) !== null) === true) {
			$sortField = $params['_sort'] ?? $params['sort'] ?? 'created';
			$sortOrder = $params['_order'] ?? $params['order'] ?? 'DESC';
			$sort[$sortField] = $sortOrder;
		}

		return $sort;
	}//end sortParams()

	/**
	 * The request parameters that are filters, without pagination, search, sort, date and system fields.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The filter parameters.
	 */
	private function filterParams(array $params): array {
		$reserved = self::SYSTEM_KEYS;
		foreach (self::PREFIXABLE_KEYS as $key) {
			$reserved[] = $key;
			$reserved[] = '_' . $key;
		}

		return array_filter(
			$params,
			static fn ($key): bool => !in_array($key, $reserved),
			ARRAY_FILTER_USE_KEY
		);
	}//end filterParams()

	/**
	 * Read an integer request parameter, preferring the plain name over its underscore-prefixed form.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param string               $name   The parameter name without underscore.
	 *
	 * @return int|null The value, or null when neither form is set.
	 */
	private function intParam(array $params, string $name): ?int {
		if (($params[$name] ?? null) !== null) {
			return (int)$params[$name];
		}

		if (($params['_' . $name] ?? null) !== null) {
			return (int)$params['_' . $name];
		}

		return null;
	}//end intParam()

	/**
	 * Read a date request parameter.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param string               $name   The parameter name.
	 *
	 * @return DateTime|null The date, or null when it is not set or not a valid date.
	 */
	private function dateParam(array $params, string $name): ?DateTime {
		try {
			return $this->optionalDate(value: $params[$name] ?? null);
		} catch (\Exception $e) {
			return null;
		}
	}//end dateParam()

	/**
	 * A date from a request value.
	 *
	 * An empty or whitespace-only value is no date: PHP would read it as "now",
	 * and a cleanup with `before=` would then remove every trail.
	 *
	 * @param mixed $value The request value.
	 *
	 * @return DateTime|null The date, or null when the value is null or blank.
	 *
	 * @throws InvalidArgumentException When the value is not a valid date.
	 *
	 * @spec openspec/specs/datetime-input-handling/spec.md
	 */
	public function optionalDate(mixed $value): ?DateTime {
		if (self::isBlank(value: $value) === true) {
			return null;
		}

		$date = $this->dates->normalize(value: $value);
		if ($date === null) {
			throw new InvalidArgumentException('The value is not a valid date.');
		}

		return DateTime::createFromImmutable($date);
	}//end optionalDate()

	/**
	 * Whether a request value names no date: null, or a blank string.
	 *
	 * @param mixed $value The request value.
	 *
	 * @return bool True when the value is absent.
	 *
	 * @spec openspec/specs/datetime-input-handling/spec.md
	 */
	private static function isBlank(mixed $value): bool {
		return $value === null || (is_string($value) === true && trim($value) === '');
	}//end isBlank()
}//end class
