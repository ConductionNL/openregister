<?php

/**
 * The notification history request: which page of history the caller may read, and the request's parameters.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\IRequest;

/**
 * Reads one page of notification history for NotificationHistoryController.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class NotificationHistoryRequest {

	/**
	 * Query parameters the list passes on to the mapper as filters.
	 *
	 * `subjectType`/`subjectId` are the bell's axis: what a notice is ABOUT,
	 * which is not the same question as which schema's rule produced it.
	 * `eventId` reads one firing's transports together: the in-app notice and
	 * the outbound call that came from the same event share it, which is the
	 * only way to ask "what else happened when this fired". The last three are
	 * the list-state switches, present as strings and read as booleans by the
	 * mapper, so `?unreadOnly=true` works from a plain query string.
	 */
	private const FILTER_KEYS = [
		'ruleId',
		'channel',
		'recipient',
		'objectUuid',
		'schemaId',
		'registerId',
		'status',
		'subjectType',
		'subjectId',
		'eventId',
		'unreadOnly',
		'includeArchived',
		'includeSnoozed',
	];

	/**
	 * Page size when none or an invalid one is asked for.
	 */
	private const DEFAULT_LIMIT = 50;

	/**
	 * Largest page size, so "give me everything" cannot spike memory.
	 */
	private const MAX_LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param NotificationHistoryControllerServices $services The history mapper and the group manager.
	 * @param IRequest                              $request  The request.
	 */
	public function __construct(
		private readonly NotificationHistoryControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * One page of the history the caller may read: their own, or anyone's for an admin.
	 *
	 * @param string $uid The caller.
	 *
	 * @return array{results: array<int, mixed>, total: int, limit: int, offset: int} The page.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function page(string $uid): array {
		return $this->historyPage(filters: $this->visibleFilters(uid: $uid));
	}//end page()

	/**
	 * The query's filters, with the recipient forced to the caller unless they are an admin.
	 *
	 * @param string $uid The signed-in caller's uid.
	 *
	 * @return array<string, mixed>
	 */
	private function visibleFilters(string $uid): array {
		$filters = $this->extractFilters();

		// SECURITY: non-admins may only read their OWN history. Force the
		// `recipient` filter to the current UID regardless of any value
		// the caller supplied — without this, any authed Bob could query
		// `?recipient=alice` and read Alice's full notification stream
		// (recipient list, channels, ruleId, dispatch timestamps), a
		// privacy + recon vector across tenants.
		if ($this->services->groupManager->isAdmin($uid) === false) {
			$filters['recipient'] = $uid;
		}

		return $filters;
	}//end visibleFilters()

	/**
	 * One page of the history the filters select, with the total.
	 *
	 * @param array<string, mixed> $filters The filters, recipient already scoped.
	 *
	 * @return array{results: array<int, mixed>, total: int, limit: int, offset: int} The results, total, limit and offset.
	 */
	private function historyPage(array $filters): array {
		$limit = $this->resolveLimit();
		$offset = $this->resolveOffset();

		$results = $this->services->mapper->findFiltered(query: new ListQuery(limit: $limit, offset: $offset, filters: $filters));
		$total = $this->services->mapper->countFiltered(filters: $filters);

		return [
			'results' => array_map(static fn ($entity) => $entity->jsonSerialize(), $results),
			'total' => $total,
			'limit' => $limit,
			'offset' => $offset,
		];
	}//end historyPage()

	/**
	 * The request parameters among `$names` that are non-empty strings, keyed by name.
	 *
	 * @param array<int, string> $names The parameter names, in the order they are read.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function stringParams(array $names): array {
		$values = [];
		foreach ($names as $name) {
			$value = $this->request->getParam($name);
			if (is_string($value) === true && $value !== '') {
				$values[$name] = $value;
			}
		}

		return $values;
	}//end stringParams()

	/**
	 * A request parameter that is a non-negative integer, given as an int or a
	 * string of digits; null otherwise.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return int|null
	 */
	private function naturalParam(string $name): ?int {
		$raw = $this->request->getParam($name);
		if (is_string($raw) === true && ctype_digit($raw) === true) {
			return (int)$raw;
		}

		if (is_int($raw) === true && $raw >= 0) {
			return $raw;
		}

		return null;
	}//end naturalParam()

	/**
	 * Extract supported filter values from the request.
	 *
	 * @return array<string, string|null> Filter map.
	 */
	private function extractFilters(): array {
		return $this->stringParams(names: self::FILTER_KEYS);
	}//end extractFilters()

	/**
	 * Resolve the limit parameter.
	 *
	 * Defaults to 50 when missing, zero or invalid; capped at 500 to prevent
	 * accidental "give me everything" queries from spiking memory.
	 *
	 * @return int Resolved limit.
	 */
	private function resolveLimit(): int {
		$value = $this->naturalParam(name: 'limit');
		if ($value === null || $value === 0) {
			return self::DEFAULT_LIMIT;
		}

		return min($value, self::MAX_LIMIT);
	}//end resolveLimit()

	/**
	 * Resolve the offset parameter.
	 *
	 * Defaults to 0 when missing or invalid.
	 *
	 * @return int Resolved offset.
	 */
	private function resolveOffset(): int {
		return ($this->naturalParam(name: 'offset') ?? 0);
	}//end resolveOffset()
}//end class
