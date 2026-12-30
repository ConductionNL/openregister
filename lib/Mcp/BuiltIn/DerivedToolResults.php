<?php

/**
 * Shapes what a schema-derived tool call returns.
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

/**
 * The search results and audit summary of a derived tool call, split out of {@see SchemaDerivedToolProvider}.
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */
final class DerivedToolResults {

	/**
	 * String values longer than this are truncated (with an ellipsis
	 * marker) in `search` results to keep token cost sane.
	 */
	private const TRUNCATE_LENGTH = 500;

	/**
	 * The found objects serialised, with long strings truncated.
	 *
	 * @param array $objects The found objects.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function truncated(array $objects): array {
		return array_map(
			callback: fn ($object) => $this->truncateStrings(data: $object->jsonSerialize()),
			array: $objects
		);
	}//end truncated()
	/**
	 * Truncate long top-level string values in a serialized object so a
	 * `search` page cannot burn an unbounded token budget.
	 *
	 * @param array<string, mixed> $data The serialized object.
	 *
	 * @return array<string, mixed> The same object, long strings truncated.
	 */
	private function truncateStrings(array $data): array {
		foreach ($data as $key => $value) {
			if (is_string($value) === true && strlen($value) > self::TRUNCATE_LENGTH) {
				$data[$key] = substr($value, 0, self::TRUNCATE_LENGTH) . '…';
			}
		}

		return $data;
	}//end truncateStrings()
	/**
	 * Build a small structured outcome summary for a successful invocation
	 * (never raw object payloads — REQ-DERIVED-006).
	 *
	 * @param string $verb The invoked verb.
	 * @param array<string, mixed> $result The verb's return value.
	 *
	 * @return array<string, mixed> The result summary.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ToolInvocationDigest is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function summary(string $verb, array $result): array {
		if ($verb === 'search') {
			return [
				'isError' => false,
				'count' => count($result['results'] ?? []),
				'total' => ($result['total'] ?? null),
				'hasMore' => ($result['hasMore'] ?? null),
			];
		}

		return ToolInvocationDigest::idSummary(result: $result);
	}//end summary()

}//end class
