<?php

/**
 * Deny resolver — the single definition of a rule that TAKES a verb away.
 *
 * Every rule in the authorization chain before this one ADDS. A register
 * default grants, a schema rule grants, a role grants, a per-object grant
 * grants, and an ancestor's grant reaches its descendants. So the only way to
 * remove a right was to stop granting it somewhere else, which is the opposite
 * of what an administrator is looking at when they ask "why can this person
 * still open that dossier".
 *
 * A deny is NOT a grant with a lower score. It removes the verb inside its
 * scope and no broader grant puts it back, including a grant inherited from an
 * ancestor object. That single precedence rule is the whole design: letting a
 * more specific grant override a broader deny gives an administrator two rules
 * to reason about at once, and is how a deny quietly stops working.
 *
 * WHY IT LIVES IN ONE CLASS. The verb has to be taken away in the same four
 * places the `private` scope is honoured — the single-object verdict, the
 * relation-path verdict, and both list emitters. A deny honoured on the object
 * read but not in the list is the worst of both answers: the caller sees the
 * row, learns the identifier, and is refused on the read. So the vocabulary,
 * the PHP match and the SQL predicate are defined here exactly once and every
 * path is a caller, for the reasons {@see ObjectScopeResolver} sets out at
 * length.
 *
 * STORAGE. A deny is the `deny` key of an authorization block, and the block
 * under it uses the SAME grammar as the grants beside it:
 *
 *   {
 *     "read":   ["behandelaars"],
 *     "deny":   { "read": ["waarnemers", "user:bob"] }
 *   }
 *
 * One grammar, one expander, one matcher. `deny.roles` expands through the same
 * role expander as the grants do, so a deny may name a role rather than the
 * groups behind it.
 *
 * The key is read at three levels — register, schema and the object's own
 * `_authorization` column — and the three UNION rather than override. An object
 * block that replaced the schema's deny would let an object undo a deny written
 * above it, which is the same "a more specific rule puts it back" failure in
 * another coat.
 *
 * FAIL-CLOSED. An entry this version cannot read still denies when it names one
 * of the caller's principals. Over-denying hides a row the caller was entitled
 * to, which is visible the moment somebody looks for it; under-denying leaks
 * one, which is not.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Resolves the denied verbs of an authorization block and emits the matching SQL.
 */
class DenyResolver implements DenyResolverInterface {

	/**
	 * The matcher that reads the deny VOCABULARY — whether one entry reaches one caller.
	 *
	 * @param DenyEntryMatcher $matcher The deny-entry matcher, autowired by Nextcloud.
	 * @param DenyRowSql       $rowSql  The builder of the not-denied row predicate, autowired by Nextcloud.
	 */
	public function __construct(
		private readonly DenyEntryMatcher $matcher = new DenyEntryMatcher(),
		private readonly DenyRowSql $rowSql = new DenyRowSql(),
	) {
	}//end __construct()

	/**
	 * The deny sub-block of one authorization block.
	 *
	 * @param array|null $authorization An authorization block, or null.
	 *
	 * @return array<string, array> The deny block, keyed by action; empty when none is declared.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function denyBlock(?array $authorization): array {
		if (is_array($authorization) === false) {
			return [];
		}

		$deny = ($authorization[self::DENY_KEY] ?? null);
		if (is_array($deny) === false) {
			return [];
		}

		return $deny;
	}//end denyBlock()

	/**
	 * Whether a block declares any denial at all.
	 *
	 * The whole deny pass is skipped when this is false, so an instance that
	 * declares no deny resolves exactly as it did before this capability
	 * existed — which is the backwards-compatibility promise, made structural
	 * rather than asserted.
	 *
	 * @param array|null $authorization An authorization block, or null.
	 *
	 * @return bool True when at least one action carries a non-empty deny list.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function declaresAnyDeny(?array $authorization): bool {
		foreach ($this->denyBlock(authorization: $authorization) as $entries) {
			if (is_array($entries) === true && $entries !== []) {
				return true;
			}
		}

		return false;
	}//end declaresAnyDeny()

	/**
	 * The deny entries written for one action.
	 *
	 * @param array|null $authorization An authorization block, or null.
	 * @param string     $action        The verb being decided.
	 *
	 * @return array<int, mixed> The entries, in declaration order.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function entriesFor(?array $authorization, string $action): array {
		$entries = ($this->denyBlock(authorization: $authorization)[$action] ?? null);
		if (is_array($entries) === false) {
			return [];
		}

		return array_values($entries);
	}//end entriesFor()

	/**
	 * Union two deny blocks, so a narrower level can only ADD denials.
	 *
	 * The grant side of the cascade replaces action by action: a key on the
	 * object takes the schema's place. A deny may not work that way. If an
	 * object's own block could replace the deny written on its schema, then
	 * writing a deny on the object would REMOVE one, and the precedence rule
	 * this whole class exists to keep would hold everywhere except the one
	 * level an author is most likely to edit.
	 *
	 * @param array|null $baseline The deny block resolved from the schema or register.
	 * @param array|null $override The deny block declared closer to the object.
	 *
	 * @return array<string, array> The union, keyed by action.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function mergeDeny(?array $baseline, ?array $override): array {
		$merged = [];

		foreach ([$baseline, $override] as $block) {
			$merged = self::withBlock(merged: $merged, block: $block);
		}

		return $this->deduplicate(block: $merged);
	}//end mergeDeny()

	/**
	 * The union so far with one more level's readable actions appended.
	 *
	 * @param array<string, array> $merged The union so far.
	 * @param array|null           $block  One level's deny block.
	 *
	 * @return array<string, array> The union including this level.
	 */
	private static function withBlock(array $merged, ?array $block): array {
		if (is_array($block) === false) {
			return $merged;
		}

		foreach ($block as $action => $entries) {
			if (is_array($entries) === false) {
				continue;
			}

			$merged[$action] = array_merge(($merged[$action] ?? []), array_values($entries));
		}

		return $merged;
	}//end withBlock()

	/**
	 * Drop entries repeated by the union, keeping declaration order.
	 *
	 * @param array<string, array> $block The merged deny block.
	 *
	 * @return array<string, array> The same block without duplicates.
	 */
	private function deduplicate(array $block): array {
		$result = [];

		foreach ($block as $action => $entries) {
			$result[$action] = self::uniqueEntries(entries: $entries);
		}

		return $result;
	}//end deduplicate()

	/**
	 * One action's entries without repeats, keeping declaration order.
	 *
	 * An entry that cannot be fingerprinted is kept as it is.
	 *
	 * @param array $entries The action's deny entries.
	 *
	 * @return array The entries, each kept once.
	 */
	private static function uniqueEntries(array $entries): array {
		$seen = [];
		$kept = [];
		foreach ($entries as $entry) {
			$fingerprint = json_encode($entry);
			if ($fingerprint !== false && array_key_exists($fingerprint, $seen) === true) {
				continue;
			}

			if ($fingerprint !== false) {
				$seen[$fingerprint] = true;
			}

			$kept[] = $entry;
		}

		return $kept;
	}//end uniqueEntries()

	/**
	 * The principal names a deny entry may use to reach one caller.
	 *
	 * `public` is always present: a deny written for the public pseudo-group
	 * takes the verb from everybody it would otherwise have reached, and an
	 * authenticated caller inherits `public` rights on almost every schema, so
	 * a deny that stopped at the anonymous door would be a deny in name only.
	 *
	 * @param string|null $userId     The caller, or null when anonymous.
	 * @param string[]    $userGroups The caller's group IDs.
	 *
	 * @return string[] The principal names, deduplicated.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function principalsFor(?string $userId, array $userGroups): array {
		$principals = array_merge(
			[self::PRINCIPAL_PUBLIC],
			self::userPrincipals(userId: $userId),
			self::groupPrincipals(userGroups: $userGroups)
		);

		return array_values(array_unique($principals));
	}//end principalsFor()

	/**
	 * The names a signed-in caller is reached by; none for an anonymous caller.
	 *
	 * @param string|null $userId The caller, or null when anonymous.
	 *
	 * @return string[] `authenticated` and `user:<id>`, or nothing.
	 */
	private static function userPrincipals(?string $userId): array {
		if ($userId === null || $userId === '') {
			return [];
		}

		return [self::PRINCIPAL_AUTHENTICATED, (self::USER_PREFIX . $userId)];
	}//end userPrincipals()

	/**
	 * The caller's usable group ids, in order.
	 *
	 * @param array<mixed> $userGroups The caller's group IDs.
	 *
	 * @return string[] The non-empty string ids.
	 */
	private static function groupPrincipals(array $userGroups): array {
		$groups = [];
		foreach ($userGroups as $groupId) {
			if (is_string($groupId) === false || $groupId === '') {
				continue;
			}

			$groups[] = $groupId;
		}

		return $groups;
	}//end groupPrincipals()

	/**
	 * Whether one deny entry names one of these principals.
	 *
	 * @param mixed    $entry      A single deny entry.
	 * @param string[] $principals The caller's principal names.
	 *
	 * @return string|null The principal the entry named, or null when it names none.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function entryNames(mixed $entry, array $principals): ?string {
		return $this->matcher->entryNames(entry: $entry, principals: $principals);
	}//end entryNames()

	/**
	 * The deny entries for one action that reach this caller.
	 *
	 * Each result is a provenance record, not a bare entry: the rule as written,
	 * the principal it named, the action it removes and whether it carries a
	 * `match` clause. That record is what an answer carries when it has to say
	 * WHY a verb is absent.
	 *
	 * @param array|null   $authorization The resolved authorization block.
	 * @param DenyQuestion $question      The verb being decided and the caller's principal names.
	 *
	 * @return array<int, array{rule: mixed, principal: string, action: string, conditional: bool}> The matching denials.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function matchingDenials(?array $authorization, DenyQuestion $question): array {
		return $this->matcher->matchingDenials(
			entries: $this->entriesFor(authorization: $authorization, action: $question->action),
			question: $question
		);
	}//end matchingDenials()

	/**
	 * The first denial that removes the verb outright, whatever the object.
	 *
	 * A conditional denial removes the verb only for the rows its `match` clause
	 * selects, so it is never the answer here.
	 *
	 * @param array|null   $authorization The resolved authorization block.
	 * @param DenyQuestion $question      The verb being decided and the caller's principal names.
	 *
	 * @return array{rule: mixed, principal: string, action: string, conditional: bool}|null The denial, or null.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function unconditionalDenial(?array $authorization, DenyQuestion $question): ?array {
		$denials = $this->matchingDenials(authorization: $authorization, question: $question);

		$unconditional = array_filter($denials, static fn (array $denial): bool => $denial['conditional'] === false);

		return (array_values($unconditional)[0] ?? null);
	}//end unconditionalDenial()

	/**
	 * The denials that only bite on the rows their `match` clause selects.
	 *
	 * @param array|null   $authorization The resolved authorization block.
	 * @param DenyQuestion $question      The verb being decided and the caller's principal names.
	 *
	 * @return array<int, array{rule: mixed, principal: string, action: string, conditional: bool}> The conditional denials.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function conditionalDenials(?array $authorization, DenyQuestion $question): array {
		$denials = $this->matchingDenials(authorization: $authorization, question: $question);

		return array_values(array_filter($denials, static fn (array $denial): bool => $denial['conditional'] === true));
	}//end conditionalDenials()

	/**
	 * One platform-appropriate predicate for "this row is NOT denied to this caller".
	 *
	 * Built by {@see DenyRowSql}; kept here so every enforcement path reaches the deny through this class.
	 *
	 * @param DenyRowTest $test       The `_authorization` column (qualified by the caller), the verb and the platform.
	 * @param string[]    $principals The caller's principal names.
	 *
	 * @return string A SQL predicate true for rows this caller is not denied.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function notDeniedRowSql(DenyRowTest $test, array $principals): string {
		return $this->rowSql->notDeniedRowSql(test: $test, principals: $principals);
	}//end notDeniedRowSql()
}//end class
