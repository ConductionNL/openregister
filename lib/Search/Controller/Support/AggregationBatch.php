<?php

/**
 * Several aggregation reads answered in one request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Search\Controller\AggregationController;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Answers `POST /api/objects/aggregations/batch`.
 *
 * A dashboard of charts and tiles asked each aggregation in its own request,
 * so every one paid Nextcloud's bootstrap and queued for the same php-fpm
 * workers (an integriq Dashboard: 16 reads, 120-320 ms each). The batch takes
 * the reads a page asks together and answers each through the very action its
 * GET would reach (`value`, `grouped`, `timeseries`), with the read's own query
 * string as the parameters, as the same caller. So every read keeps its
 * validation, RBAC, multitenancy, filter spelling and cache, and its answer is
 * the body its GET returns; only the round trip is shared. Identical reads run
 * once.
 *
 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
 */
final class AggregationBatch {
	/**
	 * The most reads one batch may carry.
	 *
	 * @var int
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public const MAX_READS = 50;

	/**
	 * The actions a read may name.
	 *
	 * @var list<string>
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public const KINDS = ['value', 'grouped', 'timeseries'];

	/**
	 * Bind the batch request and the aggregation collaborators.
	 *
	 * @param IRequest                      $request  The batch request.
	 * @param AggregationControllerServices $services The runner, the ad-hoc validator and the logger.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly AggregationControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Answer the batch: one result per read, in the order asked.
	 *
	 * A missing or empty list answers `{results: []}`. A list that is not a
	 * list, longer than {@see MAX_READS}, or with a malformed read is refused
	 * whole with 400, naming the first bad index, so no read runs.
	 *
	 * @param mixed $reads The `reads` body parameter.
	 *
	 * @return JSONResponse `{results: [{status, data, cache}]}`, or the refusal.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public function respond(mixed $reads): JSONResponse {
		if ($reads === null || $reads === []) {
			return new JSONResponse(['results' => []]);
		}

		$refusal = self::refusalFor(reads: $reads);
		if ($refusal !== null) {
			return $refusal;
		}

		$answered = [];
		$results  = [];
		foreach ($reads as $read) {
			$key = self::readKey(read: $read);
			if (array_key_exists($key, $answered) === false) {
				$answered[$key] = $this->answer(read: $read);
			}

			$results[] = $answered[$key];
		}

		return new JSONResponse(['results' => $results]);
	}//end respond()

	/**
	 * The 400 a batch earns before any read runs, or null when every read can run.
	 *
	 * @param mixed $reads The non-empty `reads` body parameter.
	 *
	 * @return JSONResponse|null The refusal, naming the first bad index; null when the batch can run.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	private static function refusalFor(mixed $reads): ?JSONResponse {
		if (is_array($reads) === false || array_is_list($reads) === false) {
			return self::refusal(message: 'reads must be a list of { kind, register, schema, query } entries');
		}

		if (count($reads) > self::MAX_READS) {
			return self::refusal(message: 'A batch carries at most ' . self::MAX_READS . ' reads');
		}

		foreach ($reads as $index => $read) {
			if (self::isWellFormed(read: $read) === false) {
				return self::refusal(
					message: 'Malformed read at index ' . $index . ': kind is one of ' . implode(', ', self::KINDS)
						. ', register and schema are required scalars and query is a string'
				);
			}
		}

		return null;
	}//end refusalFor()

	/**
	 * Whether one read names a known action, a register, a schema and a query string.
	 *
	 * @param mixed $read One entry of the list.
	 *
	 * @return bool True when it can run.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	public static function isWellFormed(mixed $read): bool {
		if (is_array($read) === false) {
			return false;
		}

		if (in_array($read['kind'] ?? null, self::KINDS, true) === false) {
			return false;
		}

		foreach (['register', 'schema'] as $ref) {
			$value = ($read[$ref] ?? null);
			if ((is_string($value) === false && is_int($value) === false) || (string)$value === '') {
				return false;
			}
		}

		return array_key_exists('query', $read) === false || is_string($read['query']) === true;
	}//end isWellFormed()

	/**
	 * Run one read through the action its GET reaches.
	 *
	 * A read that throws answers 500 with a generic message and is logged;
	 * the other reads of the batch still answer.
	 *
	 * @param array<string, mixed> $read A well-formed read.
	 *
	 * @return array{status: int, data: mixed, cache: string|null} The read's answer.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	private function answer(array $read): array {
		$register = (string)$read['register'];
		$schema   = (string)$read['schema'];
		$action   = (string)$read['kind'];

		$controller = new AggregationController(
			request: new AggregationReadRequest(
				request: $this->request,
				query: (string)($read['query'] ?? ''),
				register: $register,
				schema: $schema
			),
			services: $this->services
		);

		try {
			$response = match ($action) {
				'value' => $controller->value(register: $register, schema: $schema),
				'grouped' => $controller->grouped(register: $register, schema: $schema),
				default => $controller->timeseries(register: $register, schema: $schema),
			};
		} catch (Throwable $e) {
			$this->services->logger?->warning(
				message: '[AggregationBatch] A ' . $action . ' read failed: ' . $e->getMessage(),
				context: ['register' => $register, 'schema' => $schema]
			);
			return ['status' => Http::STATUS_INTERNAL_SERVER_ERROR, 'data' => ['error' => 'The aggregation could not be computed'], 'cache' => null];
		}

		$headers = $response->getHeaders();
		return [
			'status' => $response->getStatus(),
			'data' => $response->getData(),
			'cache' => ($headers['X-OR-Cache'] ?? null),
		];
	}//end answer()

	/**
	 * The identity of a read: reads that would send the same GET share one answer.
	 *
	 * @param array<string, mixed> $read A well-formed read.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	private static function readKey(array $read): string {
		return json_encode(
			[$read['kind'], (string)$read['register'], (string)$read['schema'], (string)($read['query'] ?? '')],
			JSON_THROW_ON_ERROR
		);
	}//end readKey()

	/**
	 * A 400 for a batch that cannot run.
	 *
	 * @param string $message What is wrong.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/changes/aggregation-reads-in-one-request/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 */
	private static function refusal(string $message): JSONResponse {
		return new JSONResponse(['error' => $message], Http::STATUS_BAD_REQUEST);
	}//end refusal()
}//end class
