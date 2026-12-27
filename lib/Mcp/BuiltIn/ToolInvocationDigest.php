<?php

/**
 * The audit digest and result summary of one MCP tool invocation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\BuiltIn
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction BV
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\BuiltIn;

use Throwable;

/**
 * What the attribute and schema-derived providers write into an invocation
 * audit record: a digest of the arguments (never the raw arguments) and a
 * small outcome summary (never the raw result).
 */
final class ToolInvocationDigest {

	/**
	 * SHA-256 hex digest of the arguments, canonicalised by a recursive key
	 * sort so the digest does not depend on argument key order.
	 *
	 * @param array<string, mixed> $arguments Tool arguments.
	 *
	 * @return string The digest.
	 */
	public static function paramsDigest(array $arguments): string {
		$encoded = json_encode(
			self::deepKsort(value: $arguments),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);

		if ($encoded === false) {
			$encoded = '';
		}

		return hash('sha256', $encoded);
	}//end paramsDigest()

	/**
	 * The summary of a successful invocation that returned one record.
	 *
	 * @param array<string, mixed> $result The invocation result.
	 *
	 * @return array{isError: false, id: string|null} The summary.
	 */
	public static function idSummary(array $result): array {
		return [
			'isError' => false,
			'id' => self::resultId(result: $result),
		];
	}//end idSummary()

	/**
	 * The summary of a failed invocation.
	 *
	 * @param Throwable $error What the invocation threw.
	 *
	 * @return array{isError: true, errorClass: class-string, message: string} The summary.
	 */
	public static function errorSummary(Throwable $error): array {
		return [
			'isError' => true,
			'errorClass' => get_class($error),
			'message' => substr($error->getMessage(), 0, 300),
		];
	}//end errorSummary()

	/**
	 * The summary of an answer a tool returned instead of throwing.
	 *
	 * A refusal envelope (`isError: true`, or `error: {code, message}`) is summarised
	 * as a refusal with its code; anything else as success with the id of the record
	 * it names: its own `id`, or the `id` of the one object it wraps (e.g. `publication`).
	 *
	 * @param array<string, mixed> $result The tool's answer.
	 *
	 * @return array<string, mixed> The summary.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public static function answerSummary(array $result): array {
		$code = self::refusalCode(result: $result);
		if ($code !== null) {
			return ['isError' => true, 'error' => substr($code, 0, 64)];
		}

		return ['isError' => false, 'id' => (self::resultId(result: $result) ?? self::wrappedId(result: $result))];
	}//end answerSummary()

	/**
	 * The refusal code of an error envelope, or null when the answer is no refusal.
	 *
	 * @param array<string, mixed> $result The tool's answer.
	 *
	 * @return string|null The code ('' when the envelope names none).
	 */
	private static function refusalCode(array $result): string|null {
		$error = ($result['error'] ?? null);
		if (is_array($error) === true && is_string($error['code'] ?? null) === true) {
			return $error['code'];
		}

		if (($result['isError'] ?? false) !== true) {
			return null;
		}

		if (is_string($error) === true) {
			return $error;
		}

		return '';
	}//end refusalCode()

	/**
	 * The id of the single object an answer wraps, or null when it wraps none or several.
	 *
	 * @param array<string, mixed> $result The tool's answer.
	 *
	 * @return string|null The id.
	 */
	private static function wrappedId(array $result): ?string {
		$ids = [];
		foreach ($result as $value) {
			if (self::isObjectWithId(value: $value) === true) {
				$ids[] = $value['id'];
			}
		}

		if (count($ids) === 1) {
			return $ids[0];
		}

		return null;
	}//end wrappedId()

	/**
	 * Whether a value is an object (an associative array) with a string id.
	 *
	 * @param mixed $value One value of the answer.
	 *
	 * @return bool
	 */
	private static function isObjectWithId(mixed $value): bool {
		return is_array($value) === true && array_is_list($value) === false && is_string($value['id'] ?? null) === true;
	}//end isObjectWithId()

	/**
	 * The string id of a result, when it has one.
	 *
	 * @param array<string, mixed>|null $result The invocation result, or null on failure.
	 *
	 * @return string|null The id.
	 */
	public static function resultId(?array $result): ?string {
		if ($result !== null && is_string($result['id'] ?? null) === true) {
			return $result['id'];
		}

		return null;
	}//end resultId()

	/**
	 * Recursively sort an array by key for deterministic serialisation.
	 *
	 * @param array<array-key, mixed> $value The array to sort.
	 *
	 * @return array<array-key, mixed> The sorted array.
	 */
	private static function deepKsort(array $value): array {
		ksort($value);
		foreach ($value as $key => $item) {
			if (is_array($item) === true) {
				$value[$key] = self::deepKsort(value: $item);
			}
		}

		return $value;
	}//end deepKsort()
}//end class
