<?php

/**
 * OpenRegister ConditionMatcherInterface
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The condition matching that RBAC, read rules and confidentiality callers
 * type against, so they do not depend on ConditionMatcher itself.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface ConditionMatcherInterface {
	/**
	 * Match tokens that resolve to the caller's active organisation.
	 *
	 * @var string[]
	 */
	public const ORGANISATION_TOKENS = [
		'$organisation',
		'$activeOrganisation',
		'$organisation.uuid',
		'$activeOrganisation.uuid',
	];

	/**
	 * Check if object data matches all conditions
	 *
	 * @param array $object Object data to check
	 * @param array $match Match conditions
	 *
	 * @return bool True if object matches all conditions
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-conditional-scopes-with-dynamic-variables
	 */
	public function objectMatchesConditions(array $object, array $match): bool;

	/**
	 * Whether a match clause names record metadata that no record carries, or a
	 * property the record's schema does not declare
	 *
	 * Such a condition can never match a record, so every caller fails closed
	 * on it: {@see objectMatchesConditions()} answers false, so an allow grants
	 * nothing, and a deny caller treats it as selecting the row. Each schema and
	 * key is logged once per matcher.
	 *
	 * @param array $match  Match conditions
	 * @param array $object The object being evaluated, for the schema its `@self` names
	 *
	 * @return bool True when at least one condition names unknown metadata
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function namesUnknownMetadata(array $match, array $object = []): bool;

	/**
	 * Filter out organisation matching for create operations
	 *
	 * On create, there's no existing object to match organisation against,
	 * so we skip organisation-based conditions.
	 *
	 * @param array $match Match conditions
	 *
	 * @return array Filtered match conditions
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function filterOrganisationMatchForCreate(array $match): array;

	/**
	 * Resolve dynamic variable values
	 *
	 * Supports special variables:
	 * - $organisation / $activeOrganisation: Current user's active organisation UUID
	 * - $userId / $user: Current user's ID
	 * - $now: Current datetime as 'Y-m-d H:i:s' (SQL-native format)
	 * - {"$memberOf": {...}}: `$in` over the caller's membership set, see {@see MemberOfResolver::resolveOperators()}
	 *
	 * For operator arrays (e.g. {"$lte": "$now"}), resolves dynamic values
	 * inside operator operands recursively.
	 *
	 * The `$now` format MUST stay aligned with
	 * {@see \OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::resolveDynamicValue()}
	 * — both paths evaluate the same authorization JSON, and for text/JSON-stored
	 * date columns the comparison is a raw lexicographic string compare. A format
	 * mismatch causes list (SQL) and find (PHP) endpoints to disagree on objects
	 * whose stored dates use a different separator (e.g. ISO 8601 "T" vs space).
	 * See `rbac-scopes/spec.md` scenario "Dynamic `$now` variable resolves to a
	 * canonical SQL-native format".
	 *
	 * @param mixed $value The value to resolve
	 *
	 * @return mixed The resolved value, or null if variable cannot be resolved
	 *
	 * PUBLIC because it is the ONE token resolver for the whole RBAC stack.
	 * `MagicRbacHandler`'s SQL emitters kept their own copy that recognised only
	 * the BARE tokens and passed every dotted form through as a literal string —
	 * so a rule using `$user.groups` resolved to the user's groups on the
	 * single-object path and compared against the literal `'$user.groups'` on the
	 * list path, granting on one and denying on the other. That is the same
	 * list-vs-find divergence class that already forced the `$now` format
	 * alignment and `NestedMatchPath::unwrapRelation()`, and what ADR-011 exists to
	 * prevent. Callers MUST treat a null result as deny; the SQL emitter emits an
	 * impossible predicate rather than dropping the condition.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md#requirement-the-single-object-and-list-access-decisions-agree
	 */
	public function resolveDynamicValue(mixed $value): mixed;
}//end interface
