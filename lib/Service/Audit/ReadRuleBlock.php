<?php

/**
 * A schema's authorization block and version, as the read audit entry reads them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Kernel\Contracts\ReadRuleMatch;
use OCA\OpenRegister\Service\Rbac\McpScope;

/**
 * The `read` rules of one schema and the schema version a match is recorded against.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */
final class ReadRuleBlock {

	/**
	 * The verb whose rules are read.
	 */
	private const ACTION = 'read';

	/**
	 * Constructor.
	 *
	 * @param array|null  $authorization The schema's authorization block.
	 * @param string|null $version       The schema version, recorded with a match.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function __construct(
		public readonly ?array $authorization,
		public readonly ?string $version,
	) {
	}//end __construct()

	/**
	 * The entries of the `read` list that name a rule: none for a public schema, and
	 * never an MCP scope entry.
	 *
	 * @return array<array-key, array|string> The rule entries, keys kept.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function ruleEntries(): array {
		$entries = ($this->authorization[self::ACTION] ?? null);
		if (is_array($entries) === false || (($this->authorization['public'] ?? null) === true)) {
			return [];
		}

		return array_filter($entries, self::isRuleEntry(...));
	}//end ruleEntries()

	/**
	 * The first rule entry the judged requests admit, as a match on this version.
	 *
	 * @param ReadRuleRequests $requests The caller's requests, judged against this block.
	 *
	 * @return ReadRuleMatch|null The match, or null when no entry admits the caller.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function firstAdmitting(ReadRuleRequests $requests): ?ReadRuleMatch {
		foreach ($this->ruleEntries() as $entry) {
			if ($requests->admits(entry: $entry) === true) {
				return new ReadRuleMatch(rule: $entry, digest: RuleDigest::ofEntry(entry: $entry), version: $this->version);
			}
		}

		return null;
	}//end firstAdmitting()

	/**
	 * Whether one `read` entry names a rule: a group name or a rule object, not an MCP scope.
	 *
	 * @param mixed $entry One entry of the `read` list.
	 *
	 * @return bool True for a rule entry.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	private static function isRuleEntry(mixed $entry): bool {
		if (is_string($entry) === false && is_array($entry) === false) {
			return false;
		}

		return McpScope::isScopeEntry(entry: $entry) === false;
	}//end isRuleEntry()
}//end class
