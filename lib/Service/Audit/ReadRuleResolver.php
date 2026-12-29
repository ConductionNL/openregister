<?php

/**
 * Which of a schema's read rules let the caller see an object.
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

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadRuleMatch;
use OCA\OpenRegister\Kernel\Contracts\ReadRuleResolverInterface;
use OCA\OpenRegister\Service\ConditionMatcherInterface;
use OCA\OpenRegister\Service\Rbac\McpScope;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Names the first entry of the schema's `read` list the caller matched.
 *
 * Runs after the read was allowed, for the read audit entry only: it never grants or
 * refuses anything. Each entry is judged by {@see ReadRuleRequests}, through the same per-entry
 * matcher the permission check uses, so the named rule is one the check could have
 * granted on. No rule mediated the read, and none is named, for an administrator, the
 * object's owner, or a schema without read rules (or one opting in with `public: true`).
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */
final class ReadRuleResolver implements ReadRuleResolverInterface {

	/**
	 * The verb whose rules are read.
	 */
	private const ACTION = 'read';

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemas          Loads the object's schema.
	 * @param ReadRuleCallers       $callers          The signed-in reader, their groups and administrator flag.
	 * @param ConditionMatcherInterface $conditionMatcher The shared `match` evaluator.
	 * @param LoggerInterface       $logger           Logs a schema that could not be read.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly ReadRuleCallers $callers,
		private readonly ConditionMatcherInterface $conditionMatcher,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The rule that let the signed-in caller read the object, or null when no rule mediated it.
	 *
	 * Fail-soft: a schema that cannot be loaded names no rule rather than failing the read.
	 *
	 * @param ObjectEntityInterface $object The object that was read.
	 *
	 * @return ReadRuleMatch|null The rule, or null.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	#[\Override]
	public function resolve(ObjectEntityInterface $object): ?ReadRuleMatch {
		$schema = $this->schemaOrNull(schemaId: $object->getSchema());
		if ($schema === null) {
			return null;
		}

		return $this->matchFor(
			authorization: $schema->getAuthorization(),
			version: $schema->getVersion(),
			object: $object,
			caller: $this->callers->current()
		);
	}//end resolve()

	/**
	 * The schema of a read object, or null when it has none or (logged) when it cannot be loaded.
	 *
	 * @param string|null $schemaId The object's schema id.
	 *
	 * @return Schema|null The schema, or null.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	private function schemaOrNull(?string $schemaId): ?Schema {
		if ($schemaId === null || $schemaId === '') {
			return null;
		}

		try {
			return $this->schemas->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ReadRuleResolver] schema of a read object could not be loaded; the read entry names no rule',
				context: ['schema' => $schemaId, 'exception' => $e::class]
			);
			return null;
		}
	}//end schemaOrNull()

	/**
	 * The first `read` entry of an authorization block that admits the caller to the object.
	 *
	 * @param array<string, mixed>|null $authorization The schema's authorization block.
	 * @param string|null               $version       The schema version.
	 * @param ObjectEntityInterface     $object        The object read.
	 * @param ReadRuleCaller            $caller        The reader and their groups.
	 *
	 * @return ReadRuleMatch|null The rule, or null when none mediated the read.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function matchFor(?array $authorization, ?string $version, ObjectEntityInterface $object, ReadRuleCaller $caller): ?ReadRuleMatch {
		$entries = $this->admissibleEntries(authorization: $authorization, object: $object, caller: $caller);
		if ($entries === []) {
			return null;
		}

		$requests = (new ReadRuleRequests(caller: $caller, object: $object))
			->forBlock(authorization: (array)$authorization, conditionMatcher: $this->conditionMatcher);
		return self::firstAdmitting(entries: $entries, requests: $requests, version: $version);
	}//end matchFor()

	/**
	 * The rule entries that could admit this caller's read, none when the caller bypasses the rules.
	 *
	 * @param array<string, mixed>|null $authorization The schema's authorization block.
	 * @param ObjectEntityInterface     $object        The object read.
	 * @param ReadRuleCaller            $caller        The reader and their groups.
	 *
	 * @return array<int|string, array<mixed>|string> The rule entries, in order.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	private function admissibleEntries(?array $authorization, ObjectEntityInterface $object, ReadRuleCaller $caller): array {
		if ($this->bypassesRules(object: $object, caller: $caller) === true) {
			return [];
		}

		return self::ruleEntries(authorization: $authorization);
	}//end admissibleEntries()

	/**
	 * The match of the first entry the requests admit, in the block's order.
	 *
	 * @param array<int|string, array<mixed>|string> $entries  The rule entries.
	 * @param ReadRuleRequests                       $requests The caller's requests against the block.
	 * @param string|null                            $version  The schema version.
	 *
	 * @return ReadRuleMatch|null The rule, or null when none admits the read.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	private static function firstAdmitting(array $entries, ReadRuleRequests $requests, ?string $version): ?ReadRuleMatch {
		foreach ($entries as $entry) {
			if ($requests->admits(entry: $entry) === true) {
				return new ReadRuleMatch(rule: $entry, digest: RuleDigest::ofEntry(entry: $entry), version: $version);
			}
		}

		return null;
	}//end firstAdmitting()

	/**
	 * The `read` entries of an authorization block a read can be admitted by, in order.
	 *
	 * A block without `read` entries, or one that is public, mediates no read: it yields none.
	 *
	 * @param array<string, mixed>|null $authorization The schema's authorization block.
	 *
	 * @return array<int|string, array<mixed>|string> The rule entries.
	 */
	private static function ruleEntries(?array $authorization): array {
		$entries = ($authorization[self::ACTION] ?? null);
		if (is_array($entries) === false || (($authorization['public'] ?? null) === true)) {
			return [];
		}

		return array_filter($entries, self::isRuleEntry(...));
	}//end ruleEntries()

	/**
	 * Whether an entry is a rule a read can be admitted by: a string or an object, and not an MCP scope entry.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return bool
	 */
	private static function isRuleEntry(mixed $entry): bool {
		if (is_string($entry) === false && is_array($entry) === false) {
			return false;
		}

		return McpScope::isScopeEntry(entry: $entry) === false;
	}//end isRuleEntry()

	/**
	 * Whether the caller reads without a rule: an administrator, or the object's owner.
	 *
	 * @param ObjectEntityInterface $object The object read.
	 * @param ReadRuleCaller $caller The reader.
	 *
	 * @return bool True for a bypass.
	 */
	private function bypassesRules(ObjectEntityInterface $object, ReadRuleCaller $caller): bool {
		if ($caller->userId === null) {
			return false;
		}

		return $caller->isAdministrator() === true || $object->getOwner() === $caller->userId;
	}//end bypassesRules()
}//end class
