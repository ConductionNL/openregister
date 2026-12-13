<?php

/**
 * The shape of a batch of object list reads: what is well formed and what is batched.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Validates `{reads: [{register, schema, query}]}` and names the reads kept out.
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
 */
final class ObjectReadList {

	/**
	 * Most reads one batch carries.
	 *
	 * @var int
	 */
	public const MAX_READS = 50;

	/**
	 * Query parameters read from the request below ObjectsController::index().
	 *
	 * Those readers hold the batch request, not the read's, so a batched read
	 * carrying one would be answered as if it did not: such a read is refused
	 * with `batchable: false` and sent as its GET. `register`, `schema`, `id`,
	 * `uuid` and `_route` name the route itself and may not come from a query.
	 *
	 * @var list<string>
	 */
	public const UNBATCHABLE_PARAMS = [
		'_translations',
		'_translationMeta',
		'_lang',
		'language',
		'_purpose',
		'_validate',
		'recurrenceOccurrences',
		'register',
		'schema',
		'id',
		'uuid',
		'_route',
	];

	/**
	 * The 400 for a batch that is not a list of well-formed reads, or null.
	 *
	 * @param mixed $reads The `reads` body parameter.
	 *
	 * @return JSONResponse|null The refusal, or null when the batch may run.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
	 */
	public function refusal(mixed $reads): ?JSONResponse {
		if (is_array($reads) === false || array_is_list($reads) === false) {
			return $this->badRequest(message: 'reads must be a list of { register, schema, query } entries');
		}

		if (count($reads) > self::MAX_READS) {
			return $this->badRequest(message: 'A batch carries at most ' . self::MAX_READS . ' reads');
		}

		return $this->malformedRefusal(reads: $reads);
	}//end refusal()

	/**
	 * The 400 for the first malformed read of a well-sized list, or null when every read is well formed.
	 *
	 * @param array<int, mixed> $reads The reads.
	 *
	 * @return JSONResponse|null The refusal.
	 */
	private function malformedRefusal(array $reads): ?JSONResponse {
		foreach ($reads as $index => $read) {
			if ($this->isWellFormed(read: $read) === false) {
				return $this->badRequest(
					message: 'Malformed read at index ' . $index . ': register and schema are required scalars and query is a string'
				);
			}
		}

		return null;
	}//end malformedRefusal()

	/**
	 * Whether a read names a register and a schema, with an optional query string.
	 *
	 * @param mixed $read One entry of `reads`.
	 *
	 * @return bool Whether it is well formed.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
	 */
	public function isWellFormed(mixed $read): bool {
		if (is_array($read) === false) {
			return false;
		}

		foreach (['register', 'schema'] as $ref) {
			if ($this->isReference(value: ($read[$ref] ?? null)) === false) {
				return false;
			}
		}

		return array_key_exists('query', $read) === false || is_string($read['query']) === true;
	}//end isWellFormed()

	/**
	 * Whether a register or schema reference is a non-empty string or an int.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return bool True when usable.
	 */
	private function isReference(mixed $value): bool {
		return (is_string($value) === true || is_int($value) === true) && (string)$value !== '';
	}//end isReference()

	/**
	 * Parameters naming the route itself: never taken from a read's query.
	 *
	 * @var list<string>
	 */
	public const ROUTE_PARAMS = ['register', 'schema', 'id', 'uuid', '_route'];

	/**
	 * The parameter that keeps a read out of the batch, or null.
	 *
	 * Code below the controller reads the BATCH request, so a request-read
	 * parameter is answered right exactly when the batch request carries the
	 * same value the read does: `POST /api/objects/reads?_lang=nl` answers
	 * reads carrying `_lang=nl` like their GETs. A read that differs from the
	 * batch request on one of them (it carries one the batch does not, a
	 * different value, or lacks one the batch carries) is kept out. Route keys
	 * are never batched.
	 *
	 * @param string                $query       The read's query string.
	 * @param array<string, string|null> $batchParams The batch request's own request-read parameters (name => value).
	 *
	 * @return string|null The first parameter that keeps it out.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-read-the-batch-cannot-answer-like-its-get-is-sent-as-its-get
	 */
	public function unbatchableParam(string $query, array $batchParams = []): ?string {
		$params = [];
		parse_str($query, $params);
		foreach (self::UNBATCHABLE_PARAMS as $name) {
			if ($this->paramDiffers(name: $name, sides: [$params, $batchParams]) === true) {
				return $name;
			}
		}

		return null;
	}//end unbatchableParam()

	/**
	 * Whether one unbatchable parameter keeps a read out of the batch: present on one side only,
	 * or present on both but a route parameter, not a string, or a different value.
	 *
	 * @param string                                    $name  The parameter.
	 * @param array{0: array<mixed>, 1: array<mixed>} $sides The read's own parameters and the batch's.
	 *
	 * @return bool True when the read cannot join the batch over this parameter.
	 */
	private function paramDiffers(string $name, array $sides): bool {
		[$params, $batchParams] = $sides;
		$inRead  = array_key_exists($name, $params);
		$inBatch = array_key_exists($name, $batchParams);
		if ($inRead !== $inBatch) {
			return true;
		}

		if ($inRead === false) {
			return false;
		}

		return in_array($name, self::ROUTE_PARAMS, true) === true
			|| is_string($params[$name]) === false
			|| $params[$name] !== $batchParams[$name];
	}//end paramDiffers()

	/**
	 * The request-read parameters a batch request carries itself.
	 *
	 * @param array<string, mixed> $requestParams The batch request's parameters (query and body).
	 *
	 * @return array<string, string|null> Name => value (null for a non-string value, which no read matches); route keys left out.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-read-the-batch-cannot-answer-like-its-get-is-sent-as-its-get
	 */
	public function batchParams(array $requestParams): array {
		$carried = [];
		foreach (self::UNBATCHABLE_PARAMS as $name) {
			if (in_array($name, self::ROUTE_PARAMS, true) === true || array_key_exists($name, $requestParams) === false) {
				continue;
			}

			$carried[$name] = null;
			if (is_string($requestParams[$name]) === true) {
				$carried[$name] = $requestParams[$name];
			}
		}

		return $carried;
	}//end batchParams()

	/**
	 * The key under which identical reads are answered once.
	 *
	 * @param array $read A well-formed read.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
	 */
	public function key(array $read): string {
		return json_encode(
			[(string)$read['register'], (string)$read['schema'], (string)($read['query'] ?? '')],
			JSON_THROW_ON_ERROR
		);
	}//end key()

	/**
	 * A 400 for a malformed batch.
	 *
	 * @param string $message What is wrong.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
	 */
	private function badRequest(string $message): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: Http::STATUS_BAD_REQUEST);
	}//end badRequest()
}//end class
