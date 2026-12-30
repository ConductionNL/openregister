<?php

/**
 * OpenRegister support log query parser
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BugReport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BugReport;

use InvalidArgumentException;
use OCP\IRequest;

/**
 * Turns the `requestIds`, `minutes` and `limit` query parameters into a LogQuery.
 *
 * `requestIds` is a comma-separated list of at most 20 alphanumeric ids of at
 * most 64 characters. `minutes` and `limit` are positive integers, capped at 60
 * and 200. Without request ids the window defaults to 15 minutes; with request
 * ids and no `minutes` there is no time window. A parameter sent as a list is
 * refused with `invalid_parameter`. Invalid input throws an
 * InvalidArgumentException whose message is a machine-readable error code.
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */
class LogQueryParser {

	public const MAX_REQUEST_IDS = 20;
	public const MAX_MINUTES = 60;
	public const DEFAULT_MINUTES = 15;
	public const MAX_LIMIT = 200;
	public const DEFAULT_LIMIT = 50;

	/**
	 * Parse the query parameters of a request.
	 *
	 * @param IRequest $request The request
	 *
	 * @return LogQuery The validated query
	 *
	 * @throws InvalidArgumentException With an error code as message on invalid input
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function parse(IRequest $request): LogQuery {
		$requestIds = $this->requestIds(raw: $this->stringParam(request: $request, name: 'requestIds'));
		$minutes    = $this->boundedInt(raw: $this->stringParam(request: $request, name: 'minutes'), cap: self::MAX_MINUTES);
		$limit      = $this->boundedInt(raw: $this->stringParam(request: $request, name: 'limit'), cap: self::MAX_LIMIT);
		if ($minutes === null && $requestIds === []) {
			$minutes = self::DEFAULT_MINUTES;
		}

		return new LogQuery(requestIds: $requestIds, minutes: $minutes, limit: $limit ?? self::DEFAULT_LIMIT);
	}//end parse()

	/**
	 * A query parameter as a string, '' when absent.
	 *
	 * @param IRequest $request The request
	 * @param string   $name    The parameter name
	 *
	 * @return string The value
	 *
	 * @throws InvalidArgumentException `invalid_parameter` when the value is a list or an object
	 */
	private function stringParam(IRequest $request, string $name): string {
		$value = $request->getParam($name, '');
		if (is_scalar($value) === false && $value !== null) {
			throw new InvalidArgumentException('invalid_parameter');
		}

		return (string)$value;
	}//end stringParam()

	/**
	 * The request ids of a comma-separated list.
	 *
	 * @param string $raw The parameter value
	 *
	 * @return list<string> The ids, empty when none were given
	 *
	 * @throws InvalidArgumentException `invalid_request_ids` on a bad id or more than 20 ids
	 */
	private function requestIds(string $raw): array {
		$raw = trim($raw);
		if ($raw === '') {
			return [];
		}

		$ids = array_values(array_unique(array_map('trim', explode(',', $raw))));
		$bad = array_filter($ids, static fn (string $id): bool => preg_match('/^[A-Za-z0-9]{1,64}$/', $id) !== 1);
		if ($bad !== [] || count($ids) > self::MAX_REQUEST_IDS) {
			throw new InvalidArgumentException('invalid_request_ids');
		}

		return $ids;
	}//end requestIds()

	/**
	 * A positive integer parameter, capped.
	 *
	 * @param string $raw The parameter value
	 * @param int    $cap The largest value returned
	 *
	 * @return int|null The value, or null when the parameter is absent
	 *
	 * @throws InvalidArgumentException `invalid_number` when the value is not a positive integer
	 */
	private function boundedInt(string $raw, int $cap): ?int {
		$raw = trim($raw);
		if ($raw === '') {
			return null;
		}

		if (preg_match('/^[0-9]{1,9}$/', $raw) !== 1 || (int)$raw < 1) {
			throw new InvalidArgumentException('invalid_number');
		}

		return min((int)$raw, $cap);
	}//end boundedInt()
}//end class
