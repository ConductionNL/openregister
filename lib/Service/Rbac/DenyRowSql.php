<?php

/**
 * Deny row SQL — the predicate that keeps a denied row out of a list query.
 *
 * The object-level half of a deny has to be IN the query: a denial written on
 * one object cannot be resolved before the rows are known. Building that
 * predicate (the cheap key probe, one containment term per principal and
 * candidate shape, the platform-specific JSON operators and the literal
 * escaping) is a job of its own, split out of {@see DenyResolver} so the
 * resolver stays the definition of the deny CASCADE and this class stays the
 * definition of its SQL. Every list emitter still reaches it through
 * {@see DenyResolver::notDeniedRowSql()}.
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
 * Emits the SQL predicate for "this row is not denied to this caller".
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-rule-may-deny-a-verb-and-a-deny-is-not-overridden-req-ppd-002
 */
class DenyRowSql {

	/**
	 * How a raw SQL string literal escapes its body, keyed by whether the platform is PostgreSQL.
	 *
	 * @var array<int, array<string, string>>
	 */
	private const LITERAL_ESCAPES = [
		1 => ["'" => "''"],
		0 => ['\\' => '\\\\', "'" => "''"],
	];

	/**
	 * The characters an action verb may use before it reaches a JSON path.
	 *
	 * @var string
	 */
	private const SAFE_ACTION_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

	/**
	 * A SQL predicate that is never true.
	 *
	 * @var string
	 */
	private const IMPOSSIBLE_SQL_CONDITION = '1 = 0';

	/**
	 * One platform-appropriate predicate for "this row is NOT denied to this caller".
	 *
	 * This is the object-level half of the deny, and it is the half that has to
	 * be IN the query. A denial that names one object cannot be resolved before
	 * the rows are known, so evaluating it on a fetched page would give a
	 * correct page of wrong data: the total counts rows the caller may not read,
	 * the facet counts are computed over them, and page three is missing what
	 * page two should have shown.
	 *
	 * Emitted as a raw fragment so BOTH list emitters use the same string, for
	 * the reasons {@see ObjectScopeResolver::notPrivateSql()} sets out.
	 *
	 * The entry grammar it can read in SQL is the plain one — a group name, a
	 * `user:<uid>` string, or an object naming `group` or `user`. A `match`
	 * clause inside an OBJECT-level denial is not compiled: containment cannot
	 * express it, and the object naming the row is already the narrowest scope
	 * there is. Such an entry denies the row outright here, which is the
	 * fail-closed direction and matches the PHP verdict for every row its
	 * condition would have selected.
	 *
	 * @param DenyRowTest $test       The `_authorization` column (qualified by the caller), the verb and the platform.
	 * @param string[]    $principals The caller's principal names.
	 *
	 * @return string A SQL predicate true for rows this caller is not denied.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function notDeniedRowSql(DenyRowTest $test, array $principals): string {
		if ($principals === []) {
			return '1 = 1';
		}

		// An action name reaches a JSON path, so it is checked rather than
		// trusted. A verb that cannot be expressed as a path is refused
		// outright: denying every row is recoverable and visible, emitting a
		// path built from an unchecked string is neither.
		if (preg_match(self::SAFE_ACTION_PATTERN, $test->action) !== 1) {
			return self::IMPOSSIBLE_SQL_CONDITION;
		}

		$denied = $this->deniedCandidateTerms(test: $test, principals: $principals);
		if ($denied === []) {
			return '1 = 1';
		}

		// The cheap disjunct comes FIRST, and it is what keeps this predicate
		// affordable on the schemas that declare no denial at all. A deny may be
		// written on an OBJECT, so the term cannot be skipped for a schema whose
		// own block is silent — that is the same silent-leak reasoning that puts
		// the private-scope predicate on every list query. What it CAN do is
		// decide the overwhelmingly common row, whose `_authorization` was never
		// written or never mentions a denial, with a string test instead of a
		// JSON parse.
		//
		// COALESCE is not decoration: `NULL NOT LIKE ...` is NULL, a WHERE
		// clause reads that as false, and the row would be filtered out. A
		// three-valued predicate here would hide every object whose block is
		// unwritten, which is most of them.
		$guard = $this->denyKeyProbeSql(columnName: $test->columnName, isPostgres: $test->isPostgres);

		return "({$guard} OR NOT (" . implode(' OR ', $denied) . '))';
	}//end notDeniedRowSql()

	/**
	 * One containment test per candidate of every principal.
	 *
	 * @param DenyRowTest $test       The column, the checked verb and the platform.
	 * @param string[]    $principals The caller's principal names.
	 *
	 * @return string[] SQL predicates, each true when the row denies that candidate.
	 */
	private function deniedCandidateTerms(DenyRowTest $test, array $principals): array {
		$denied = [];
		foreach ($principals as $principal) {
			foreach ($this->candidatesFor(principal: $principal) as $candidate) {
				$denied[] = $this->containsDenyCandidateSql(test: $test, candidateJson: $candidate);
			}
		}

		return $denied;
	}//end deniedCandidateTerms()

	/**
	 * The cheap test for "this row's block cannot carry a denial".
	 *
	 * @param string $columnName The `_authorization` column, qualified by the caller.
	 * @param bool   $isPostgres Whether the connected platform is PostgreSQL.
	 *
	 * @return string A SQL predicate true when the row mentions no deny key at all.
	 */
	private function denyKeyProbeSql(string $columnName, bool $isPostgres): string {
		$asText = "COALESCE({$columnName}, '')";
		if ($isPostgres === true) {
			$asText = "COALESCE({$columnName}::text, '')";
		}

		$needle = $this->quoteLiteral(value: '%"' . DenyResolverInterface::DENY_KEY . '"%', isPostgres: $isPostgres);

		return "({$asText} NOT LIKE {$needle})";
	}//end denyKeyProbeSql()

	/**
	 * The JSON candidates that mean "this list denies this principal".
	 *
	 * Each candidate is a one-element ARRAY. Containment of a bare object inside
	 * an array is asymmetric between the two platforms — PostgreSQL's `@>` takes
	 * the array form and not the bare one — so both shapes are wrapped and the
	 * two emitters cannot drift on it.
	 *
	 * @param string $principal One principal name.
	 *
	 * @return string[] JSON documents, already encoded.
	 */
	private function candidatesFor(string $principal): array {
		$candidates = [];

		$asString = json_encode([$principal]);
		if ($asString !== false) {
			$candidates[] = $asString;
		}

		$asObject = json_encode([self::entryObjectFor(principal: $principal)]);
		if ($asObject !== false) {
			$candidates[] = $asObject;
		}

		return $candidates;
	}//end candidatesFor()

	/**
	 * The object form of a deny entry naming one principal: `{"user": ...}` or `{"group": ...}`.
	 *
	 * @param string $principal One principal name; a user carries the user prefix.
	 *
	 * @return array<string, string> The one-key entry object.
	 */
	private static function entryObjectFor(string $principal): array {
		if (str_starts_with($principal, DenyResolverInterface::USER_PREFIX) === true) {
			return ['user' => substr($principal, strlen(DenyResolverInterface::USER_PREFIX))];
		}

		return ['group' => $principal];
	}//end entryObjectFor()

	/**
	 * One containment test against `$.deny.<action>` of a row's block.
	 *
	 * @param DenyRowTest $test          The `_authorization` column, the verb (already checked against the safe pattern) and the platform.
	 * @param string      $candidateJson A one-element JSON array to look for.
	 *
	 * @return string A SQL predicate true when the row denies this candidate.
	 */
	private function containsDenyCandidateSql(DenyRowTest $test, string $candidateJson): string {
		$columnName = $test->columnName;
		$action     = $test->action;
		$isPostgres = $test->isPostgres;
		$quotedCandidate = $this->quoteLiteral(value: $candidateJson, isPostgres: $isPostgres);

		if ($isPostgres === true) {
			$subDocument = "COALESCE(COALESCE({$columnName}, '{}')::jsonb -> '" . DenyResolverInterface::DENY_KEY . "' -> '{$action}', '[]'::jsonb)";

			return "({$subDocument} @> {$quotedCandidate}::jsonb)";
		}

		$path = "'$." . DenyResolverInterface::DENY_KEY . ".{$action}'";
		$subDocument = "COALESCE(JSON_EXTRACT({$columnName}, {$path}), JSON_ARRAY())";

		return "(COALESCE(JSON_CONTAINS({$subDocument}, {$quotedCandidate}), 0) = 1)";
	}//end containsDenyCandidateSql()

	/**
	 * Quote a string for safe use in raw SQL.
	 *
	 * MySQL and MariaDB read a backslash as an escape inside a string literal,
	 * which would turn json_encode's `\u00e9`, `\/`, `\"` and `\\` into other
	 * text, so there the backslash is doubled first.
	 *
	 * @param string $value      The value to quote.
	 * @param bool   $isPostgres Whether the connected platform is PostgreSQL.
	 *
	 * @return string The quoted literal.
	 */
	private function quoteLiteral(string $value, bool $isPostgres): string {
		$escaped = strtr($value, self::LITERAL_ESCAPES[(int)$isPostgres]);

		return "'{$escaped}'";
	}//end quoteLiteral()
}//end class
