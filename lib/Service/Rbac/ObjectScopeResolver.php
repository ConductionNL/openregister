<?php

/**
 * Object scope resolver — the single definition of the `private` scope.
 *
 * An object's SCOPE answers a different question from an authorization RULE.
 * A rule says "who does this admit"; the scope says "does this object answer to
 * the schema's rules at all". `private` means it does not: the owner, Nextcloud
 * administrators, and principals invited on that one object are the only way in.
 *
 * WHY this lives in one class rather than in each enforcement path. The scope has
 * to be honoured in FOUR places — the single-object verdict
 * ({@see \OCA\OpenRegister\Service\Object\PermissionHandlerInterface}), the relation-path
 * verdict ({@see \OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::hasPermission()}),
 * and both list emitters (QueryBuilder and raw SQL). The predecessor change found
 * TWO real divergences between those paths in a single week: a dotted dynamic
 * token honoured only on `find`, and the `authenticated` pseudo-group honoured
 * only on `list`. A principal honoured on some paths and not others is an
 * access-control defect in both directions — over-filtering hides objects a
 * caller is entitled to, under-filtering leaks objects they are not. So the
 * vocabulary, the PHP verdict, and the SQL predicate are defined here exactly
 * once and every path is a caller.
 *
 * STORAGE. The scope is the `scope` key of an authorization block, at two levels:
 *
 *   - the object's `_authorization` column — `{"scope": "private"}`
 *   - the schema's (or register's) `authorization` block — the DEFAULT for
 *     objects of that schema
 *
 * The object wins. This mirrors `inheritFromPublic`, which is already a
 * non-action key in the same block with its own cascade, so no new storage
 * concept is introduced. The schema value is a DEFAULT, not a ceiling: an owner
 * may put their own object back to `organisation`, exactly as a Files user may
 * share a file that started out private.
 *
 * FAIL-CLOSED. Only `organisation` is recognised as non-private. Any other
 * present value — a typo, a boolean, a renamed scope from a future version — is
 * treated as private. That direction hides an object that should have been
 * visible, which is recoverable; the other direction leaks one, which is not.
 * An ABSENT value is not the same as an unrecognised one: absent falls through
 * to the level below, and an object with nothing set anywhere is decided exactly
 * as it was before this capability existed.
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
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/private-object-scope/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCP\IGroupManager;

/**
 * Resolves the effective object scope and emits the matching SQL predicate.
 */
class ObjectScopeResolver implements ObjectScopeResolverInterface {

	/**
	 * The administrator group that bypasses every RBAC decision.
	 *
	 * @var string
	 */
	private const ADMIN_GROUP = 'admin';

	/**
	 * Constructor.
	 *
	 * @param IGroupManager|null $groupManager Nextcloud's group manager. With it, a named caller is
	 *                                         an administrator only when Nextcloud says so, which
	 *                                         applies `allowed_admin_ranges`; without it the
	 *                                         caller's group list is read as before.
	 */
	public function __construct(
		private readonly ?IGroupManager $groupManager = null,
	) {
	}//end __construct()

	/**
	 * Read the scope declared by one authorization block.
	 *
	 * `null` and the empty string mean UNSET — the caller falls through to the
	 * next level. Every other value is a declaration, and only the exact string
	 * `organisation` declares a non-private scope.
	 *
	 * @param array|null $authorization An authorization block, or null.
	 *
	 * @return string|null The declared scope, or null when the block declares none.
	 */
	#[\Override]
	public function declaredScope(?array $authorization): ?string {
		$raw = self::blockValue(authorization: $authorization, key: self::SCOPE_KEY);
		if ($raw === null || $raw === '') {
			return null;
		}

		return self::scopeDeclaredBy(raw: $raw);
	}//end declaredScope()

	/**
	 * One key of an authorization block, or null when there is no block or no such key.
	 *
	 * @param array|null $authorization An authorization block, or null.
	 * @param string     $key           The key.
	 *
	 * @return mixed The raw value.
	 */
	private static function blockValue(?array $authorization, string $key): mixed {
		if (is_array($authorization) === false) {
			return null;
		}

		return ($authorization[$key] ?? null);
	}//end blockValue()

	/**
	 * The scope a set `scope` value declares: only the exact string `organisation`
	 * is non-private.
	 *
	 * @param mixed $raw The set (non-null, non-empty) value.
	 *
	 * @return string One of the SCOPE_* constants.
	 */
	private static function scopeDeclaredBy(mixed $raw): string {
		if (is_string($raw) === true && $raw === self::SCOPE_ORGANISATION) {
			return self::SCOPE_ORGANISATION;
		}

		// Present but unrecognised — including a non-string value. Fail closed.
		return self::SCOPE_PRIVATE;
	}//end scopeDeclaredBy()

	/**
	 * Resolve the effective scope for one object.
	 *
	 * Precedence: the object's own declaration, then the schema's default, then
	 * `organisation`.
	 *
	 * @param array|null $objectAuthorization The object's `_authorization` column.
	 * @param array|null $schemaAuthorization The schema's (or register's) authorization block.
	 *
	 * @return string One of the SCOPE_* constants.
	 */
	#[\Override]
	public function effectiveScope(?array $objectAuthorization, ?array $schemaAuthorization): string {
		$onObject = $this->declaredScope(authorization: $objectAuthorization);
		if ($onObject !== null) {
			return $onObject;
		}

		$onSchema = $this->declaredScope(authorization: $schemaAuthorization);
		if ($onSchema !== null) {
			return $onSchema;
		}

		return self::SCOPE_ORGANISATION;
	}//end effectiveScope()

	/**
	 * Whether one object is private.
	 *
	 * @param array|null $objectAuthorization The object's `_authorization` column.
	 * @param array|null $schemaAuthorization The schema's authorization block.
	 *
	 * @return bool True when the object answers only to owner, admins and invitations.
	 */
	#[\Override]
	public function isPrivate(?array $objectAuthorization, ?array $schemaAuthorization): bool {
		return $this->effectiveScope(
			objectAuthorization: $objectAuthorization,
			schemaAuthorization: $schemaAuthorization
		) === self::SCOPE_PRIVATE;
	}//end isPrivate()

	/**
	 * Whether a schema makes its objects private by default.
	 *
	 * The list emitters need this as a PHP-side constant: the schema default is
	 * known when the query is BUILT, so it selects which of the two row
	 * predicates {@see notPrivateSql()} emits, rather than being tested per row.
	 *
	 * @param array|null $schemaAuthorization The schema's authorization block.
	 *
	 * @return bool True when objects of this schema are private unless they say otherwise.
	 */
	#[\Override]
	public function schemaDefaultIsPrivate(?array $schemaAuthorization): bool {
		return $this->declaredScope(authorization: $schemaAuthorization) === self::SCOPE_PRIVATE;
	}//end schemaDefaultIsPrivate()

	/**
	 * Whether a caller is admitted to a private object without an invitation.
	 *
	 * The owner and administrators, and nobody else. This is evaluated BEFORE
	 * any scope or rule evaluation and is never conditional on either — an owner
	 * who makes their own object private must not thereby lock themselves out of
	 * it, which is the failure mode that makes a privacy feature unusable.
	 *
	 * Per-object invitations are the other way in; they are resolved by the
	 * grant layer and composed on top of this verdict.
	 *
	 * @param string|null $userId The caller, or null when anonymous.
	 * @param array $userGroups The caller's group IDs.
	 * @param string|null $objectOwner The object's owner UID.
	 * @param array|null $authorization The object's `_authorization` block, which may name an
	 *                                  owning group. Omit it and only the named owner admits,
	 *                                  which is what this method did before group ownership.
	 *
	 * @return bool True when the caller is an owner or an administrator.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/private-object-scope/spec.md
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function admitsUnconditionally(string|null $userId, array $userGroups, string|null $objectOwner, array|null $authorization = null): bool {
		return $this->isAdministrator(userId: $userId, userGroups: $userGroups) === true
			|| $this->admitsByGroup(userGroups: $userGroups, authorization: $authorization) === true
			|| $this->isNamedOwner(userId: $userId, objectOwner: $objectOwner) === true;
	}//end admitsUnconditionally()

	/**
	 * Whether the caller is an administrator.
	 *
	 * A named caller is asked of Nextcloud when the group manager is known, so an
	 * admin-group member outside `allowed_admin_ranges` is not one. Otherwise the
	 * group list decides, as it did before.
	 *
	 * @param string|null $userId     The caller, or null when anonymous.
	 * @param string[]    $userGroups The caller's groups.
	 *
	 * @return bool True when the caller is an administrator.
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is the kernel's one stateless helper for this question.
	 */
	private function isAdministrator(?string $userId, array $userGroups): bool {
		if ($this->groupManager !== null && $userId !== null) {
			return AdministratorCheck::isAdministrator(groupManager: $this->groupManager, user: $userId);
		}

		return in_array(needle: self::ADMIN_GROUP, haystack: $userGroups, strict: true);
	}//end isAdministrator()

	/**
	 * Whether a member of the object's owning group is calling.
	 *
	 * @param string[]                  $userGroups    The caller's groups.
	 * @param array<string, mixed>|null $authorization The object's authorization block.
	 *
	 * @return bool True when the owning group admits the caller.
	 */
	private function admitsByGroup(array $userGroups, ?array $authorization): bool {
		// The OWNING GROUP admits on the same terms as the named owner. Checked
		// before the uid comparison because a member of the owning group need
		// not be the named owner, which is the whole point of having one.
		$ownerGroup = $this->ownerGroup(authorization: $authorization);

		return $ownerGroup !== null && in_array(needle: $ownerGroup, haystack: $userGroups, strict: true) === true;
	}//end admitsByGroup()

	/**
	 * Whether the caller is the object's named owner.
	 *
	 * @param string|null $userId      The caller.
	 * @param string|null $objectOwner The object's owner.
	 *
	 * @return bool True when both are known and equal.
	 */
	private function isNamedOwner(?string $userId, ?string $objectOwner): bool {
		if ($userId === null || $objectOwner === null) {
			return false;
		}

		return $objectOwner === $userId;
	}//end isNamedOwner()

	/**
	 * The group that owns one object, or null when no group does.
	 *
	 * Only a non-empty string counts. Anything else — an array, a boolean, an
	 * empty string — is read as "no owning group", because an unreadable value
	 * must not admit anybody.
	 *
	 * @param array|null $authorization The object's `_authorization` block.
	 *
	 * @return string|null The owning group id, or null.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function ownerGroup(?array $authorization): ?string {
		$raw = self::blockValue(authorization: $authorization, key: self::OWNER_GROUP_KEY);
		if (is_string($raw) === false || $raw === '') {
			return null;
		}

		return $raw;
	}//end ownerGroup()

	/**
	 * One platform-appropriate predicate for "this row is NOT private".
	 *
	 * Emitted as a raw fragment so BOTH list emitters can use the same string —
	 * the QueryBuilder path wraps it in `createFunction()`. QueryBuilder cannot
	 * express JSON member extraction portably, so a second implementation there
	 * would be a second definition of the vocabulary, which is precisely what
	 * this class exists to prevent.
	 *
	 * The two shapes differ only in what an ABSENT object-level declaration
	 * means, and that is decided by the schema default the caller passes in:
	 *
	 *   schema default organisation → absent means organisation → NOT private
	 *   schema default private      → absent means private     → private
	 *
	 * COST. This predicate lands on list queries for schemas that have no
	 * authorization block at all, because an OBJECT may declare itself private
	 * on an otherwise open schema — skipping it there would be a silent leak on
	 * exactly the schemas nobody is watching. The `IS NULL` disjunct is first so
	 * the common row, whose `_authorization` was never written, is decided
	 * without touching the JSON at all.
	 *
	 * @param AuthorizationColumn $column         The `_authorization` column (qualified by the caller) and whether the
	 *                                            connected platform is PostgreSQL.
	 * @param bool                $defaultPrivate Whether the schema makes its objects private by default.
	 *
	 * @return string A SQL predicate that is true for rows that are not private.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/private-object-scope/spec.md
	 */
	#[\Override]
	public function notPrivateSql(AuthorizationColumn $column, bool $defaultPrivate): string {
		$columnName = $column->name;
		$scope      = $this->jsonKeySql(column: $column, key: self::SCOPE_KEY);

		$organisation = "'" . self::SCOPE_ORGANISATION . "'";

		if ($defaultPrivate === true) {
			// Under a private default an unwritten column means private, so the
			// `IS NULL` short-circuit is deliberately absent here: only an
			// explicit organisation declaration takes a row back out.
			// COALESCE keeps the fragment two-valued: without it a row whose
			// block carries no `scope` key yields NULL, which a WHERE clause
			// reads as false but a caller wrapping this in NOT would not.
			return "({$columnName} IS NOT NULL AND COALESCE(({$scope}) = {$organisation}, FALSE))";
		}

		// Absent (never written, or written without a scope) or explicitly
		// organisation. Every other value is private, including one this
		// version does not recognise.
		return "({$columnName} IS NULL OR ({$scope}) IS NULL OR ({$scope}) = '' OR ({$scope}) = {$organisation})";
	}//end notPrivateSql()

	/**
	 * One key of the JSON block, as a platform-appropriate expression.
	 *
	 * Extracted so the scope and the owning group are read the same way on both
	 * platforms. Two hand-written extractions of the same JSON object is how the
	 * predecessor change grew its divergences.
	 *
	 * @param AuthorizationColumn $column The `_authorization` column and its platform.
	 * @param string              $key    The block key to read.
	 *
	 * @return string An SQL expression yielding the key's value as text.
	 */
	private function jsonKeySql(AuthorizationColumn $column, string $key): string {
		if ($column->isPostgres === true) {
			return "({$column->name})::jsonb ->> '" . $key . "'";
		}

		// SQLite has no JSON_UNQUOTE; its JSON_EXTRACT already returns a string key as text.
		if ($column->isSqlite === true) {
			return "JSON_EXTRACT({$column->name}, '$." . $key . "')";
		}

		return "JSON_UNQUOTE(JSON_EXTRACT({$column->name}, '$." . $key . "'))";
	}//end jsonKeySql()

	/**
	 * The predicate for "this caller is in the group that owns this row".
	 *
	 * The list half of the owning group, and the reason it is here rather than in
	 * either emitter: the single-object verdict admits a member of the owning
	 * group unconditionally, so a list that filtered the row out would hide an
	 * object its reader may open and edit.
	 *
	 * IT BELONGS BESIDE THE OWNER ADMIT, NOT INSIDE "not private". That placement
	 * is what makes it mean the same thing on both sides: an owner admit is ORed
	 * over the whole query, while the not-private predicate is ANDed with the
	 * schema's rules. Putting the group in the second one would have admitted it
	 * subject to the rules in a list while {@see admitsUnconditionally()} admitted
	 * it regardless on a single read — a principal honoured differently per path,
	 * which is exactly what this class exists to prevent.
	 *
	 * @param AuthorizationColumn $column           The `_authorization` column (qualified by the caller) and whether
	 *                                              the connected platform is PostgreSQL.
	 * @param string[]            $quotedUserGroups The caller's group ids, ALREADY quoted as SQL literals.
	 *
	 * @return string|null The predicate, or null when the caller is in no group.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function ownedByMyGroupSql(AuthorizationColumn $column, array $quotedUserGroups): ?string {
		if ($quotedUserGroups === []) {
			return null;
		}

		$group = $this->jsonKeySql(column: $column, key: self::OWNER_GROUP_KEY);

		return '(' . $group . ' IN (' . implode(', ', $quotedUserGroups) . '))';
	}//end ownedByMyGroupSql()

	/**
	 * The predicate for "this row is reachable at all by this caller".
	 *
	 * A grant makes a private row behave, for this caller, exactly as an
	 * ordinary row — and the schema's rules then decide, as they already do
	 * (design D3b). So the whole grant feature is this one disjunct, and there
	 * is no second admit path in either emitter to keep in step with the first:
	 *
	 *     owner OR ((notPrivate OR grantedToMe) AND rules)
	 *
	 * The schema remains the CEILING. A grant re-opens a private row within what
	 * the rules would have allowed; it cannot admit somebody the schema refuses,
	 * which is what the spec means by "`private` cannot widen access".
	 *
	 * The not-private term comes from {@see notPrivateSql()}; this adds the
	 * granted disjunct beside it, and is the only place that does.
	 *
	 * @param string      $notPrivateSql The not-private term for the row, from notPrivateSql().
	 * @param GrantedRows $granted       The `_uuid` column and the granted uuids, quoted.
	 *
	 * @return string A SQL predicate true for rows this caller may reach.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function notPrivateOrGrantedSql(string $notPrivateSql, GrantedRows $granted): string {
		if (empty($granted->quotedUuids) === true) {
			return $notPrivateSql;
		}

		$inList = implode(', ', $granted->quotedUuids);

		return "({$notPrivateSql} OR {$granted->uuidColumn} IN ({$inList}))";
	}//end notPrivateOrGrantedSql()
}//end class
