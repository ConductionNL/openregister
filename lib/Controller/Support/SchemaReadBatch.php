<?php

/**
 * SchemaReadBatch: several schema reads answered in one request.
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
 * @spec openspec/changes/schema-reads-in-one-request/specs/runtime-schema-api/spec.md#requirement-several-schema-reads-can-be-asked-in-one-request
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http\JSONResponse;

/**
 * Validates a `POST /api/schemas/reads` body and answers each read through the
 * single read the controller hands in, in the order asked.
 *
 * A page asks OpenRegister one schema per object-list widget
 * (`GET /api/schemas/{schema}?register={register}`), each its own request
 * paying Nextcloud's bootstrap; this lets the page ask them together.
 *
 * @spec openspec/changes/schema-reads-in-one-request/specs/runtime-schema-api/spec.md#requirement-several-schema-reads-can-be-asked-in-one-request
 */
final class SchemaReadBatch {
	/**
	 * The most reads one batch may carry.
	 */
	public const MAX_READS = 50;

	/**
	 * Answer the batch.
	 *
	 * @param mixed    $reads   The `reads` body parameter: a list of `{schema, register?, _extend?}`.
	 * @param callable $readOne Answers one read: (string $schema, ?string $register, array $extend) => JSONResponse.
	 *
	 * @return JSONResponse `{results: [{status, data}]}`, or a 400 for a malformed batch.
	 *
	 * @spec openspec/changes/schema-reads-in-one-request/specs/runtime-schema-api/spec.md#requirement-several-schema-reads-can-be-asked-in-one-request
	 */
	public function respond(mixed $reads, callable $readOne): JSONResponse {
		$refusal = $this->refusal(reads: $reads);
		if ($refusal !== null) {
			return new JSONResponse(data: ['error' => $refusal], statusCode: 400);
		}

		$answered = [];
		$results  = [];
		foreach ($reads as $read) {
			$entry = $this->entry(read: $read);
			$key   = json_encode($entry);
			if (isset($answered[$key]) === false) {
				$response       = $readOne($entry['schema'], $entry['register'], $entry['extend']);
				$answered[$key] = ['status' => $response->getStatus(), 'data' => $response->getData()];
			}

			$results[] = $answered[$key];
		}

		return new JSONResponse(data: ['results' => $results]);
	}//end respond()

	/**
	 * Why the batch is refused, or null when every read is well formed.
	 *
	 * @param mixed $reads The `reads` body parameter.
	 *
	 * @return string|null The refusal.
	 *
	 * @spec openspec/changes/schema-reads-in-one-request/specs/runtime-schema-api/spec.md#requirement-several-schema-reads-can-be-asked-in-one-request
	 */
	private function refusal(mixed $reads): ?string {
		if (is_array($reads) === false || array_is_list($reads) === false || $reads === []) {
			return 'reads must be a non-empty list of { schema, register?, _extend? } entries';
		}

		if (count($reads) > self::MAX_READS) {
			return 'at most ' . self::MAX_READS . ' reads per request';
		}

		foreach ($reads as $index => $read) {
			if ($this->isRead(read: $read) === false) {
				return 'Malformed read at index ' . $index . ': schema is a required scalar, register an optional scalar, _extend an optional list of strings';
			}
		}

		return null;
	}//end refusal()

	/**
	 * Whether one read names a scalar schema, an optional scalar register and an optional list of strings to extend.
	 *
	 * @param mixed $read One read.
	 *
	 * @return bool
	 */
	private function isRead(mixed $read): bool {
		if (is_array($read) === false || is_scalar($read['schema'] ?? null) === false || (string) $read['schema'] === '') {
			return false;
		}

		$register = ($read['register'] ?? null);
		if ($register !== null && is_scalar($register) === false) {
			return false;
		}

		$extend = ($read['_extend'] ?? []);
		if (is_array($extend) === false || array_is_list($extend) === false) {
			return false;
		}

		return array_filter($extend, fn ($value): bool => is_string($value) === false) === [];
	}//end isRead()

	/**
	 * One well-formed read as the single read takes it.
	 *
	 * @param array<string, mixed> $read One read.
	 *
	 * @return array{schema: string, register: string|null, extend: array<int, string>}
	 */
	private function entry(array $read): array {
		$register = null;
		if (isset($read['register']) === true && (string) $read['register'] !== '') {
			$register = (string) $read['register'];
		}

		return [
			'schema'   => (string) $read['schema'],
			'register' => $register,
			'extend'   => array_values($read['_extend'] ?? []),
		];
	}//end entry()
}//end class
