<?php

/**
 * The caller's set for a `$memberOf` match: values held by their membership rows.
 *
 * `{"administrationId": {"$memberOf": {"schema": "administration-membership",
 * "property": "administrationId"}}}` admits an object whose `administrationId`
 * is one of the `administrationId` values on the caller's rows of the
 * membership schema. This class answers which values those are.
 *
 * 🔴 THE READ RUNS WITHOUT RBAC, ON PURPOSE, as DepartmentMatrixPersonValues'
 * does: it is called while a permission is being decided, and a read that asked
 * the permission handler again would re-enter that decision. Nothing read here
 * is returned to anyone but the rule engine.
 *
 * 🔴 EVERYTHING THAT GOES WRONG DENIES. A malformed operand is unresolvable
 * (null, which every interpreter treats as deny); a read that fails or finds
 * nothing is the empty set, which `$in` admits nothing for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use Closure;
use OCA\OpenRegister\Service\OperatorEvaluator;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves a `$memberOf` operand to the caller's set, once per request.
 */
class MemberOfResolver {

	/**
	 * The operator this class resolves.
	 *
	 * @var string
	 */
	public const OPERATOR = '$memberOf';

	/**
	 * The membership field matched against the user id when the operand names none.
	 *
	 * @var string
	 */
	public const DEFAULT_MATCH = 'userId';

	/**
	 * At most this many membership rows are read for one caller and operand.
	 * Past it the set is truncated, which can only hide rows.
	 *
	 * @var int
	 */
	public const ROW_LIMIT = 500;

	/**
	 * Sets per caller and operand, for the rest of the request.
	 *
	 * @var array<string, string[]>
	 */
	private array $cache = [];

	/**
	 * Reads the caller's membership rows.
	 *
	 * @var MemberOfRowReader
	 */
	private readonly MemberOfRowReader $rows;

	/**
	 * Keeps the rows that pass the operand's `where` and window.
	 *
	 * @var MemberOfRowFilter
	 */
	private readonly MemberOfRowFilter $filter;

	/**
	 * Constructor.
	 *
	 * 🔴 MagicMapper is NOT a constructor dependency. MagicMapper's constructor builds its RBAC
	 * handler, which resolves ConditionMatcher, which autowires this class; a MagicMapper
	 * parameter here closes that loop and `occ app:enable` dies in infinite recursion. It is
	 * fetched from the container on first read instead (the CacheHandler / issue #1564 pattern).
	 *
	 * @param SchemaRegisterLookup $lookup Loads the membership schema and finds the register that holds it.
	 * @param ContainerInterface $container Resolves MagicMapper on first read, not at construction.
	 * @param OperatorEvaluator $operators Evaluates the operand's `where` filters.
	 * @param LoggerInterface   $logger    Logs a set that could not be read.
	 */
	public function __construct(
		SchemaRegisterLookup $lookup,
		ContainerInterface $container,
		OperatorEvaluator $operators,
		private readonly LoggerInterface $logger,
	) {
		$this->rows   = new MemberOfRowReader(lookup: $lookup, container: $container);
		$this->filter = new MemberOfRowFilter(operators: $operators);
	}//end __construct()

	/**
	 * The values the caller's membership rows hold for the operand.
	 *
	 * @param mixed       $operand The `$memberOf` operand.
	 * @param string|null $userId  The current user, or null when nobody is signed in.
	 *
	 * @return string[]|null The set, or null when the operand is malformed.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function valuesFor(mixed $operand, ?string $userId): ?array {
		$spec = $this->normalise(operand: $operand);
		if ($spec === null) {
			$this->logger->warning(
				message: '[MemberOfResolver] A $memberOf operand is malformed; the rule admits nobody',
				context: ['operand' => $operand]
			);
			return null;
		}

		if ((string)$userId === '') {
			return [];
		}

		return $this->cachedRead(lookup: new MemberOfLookup(spec: $spec, userId: (string)$userId));
	}//end valuesFor()

	/**
	 * The set for a lookup, read once per user and operand in this request.
	 *
	 * @param MemberOfLookup $lookup The normalised operand and the current user.
	 *
	 * @return string[] The set.
	 */
	private function cachedRead(MemberOfLookup $lookup): array {
		$key = $lookup->userId . '|' . json_encode($lookup->spec);
		if (array_key_exists($key, $this->cache) === false) {
			$this->cache[$key] = $this->read(lookup: $lookup);
		}

		return $this->cache[$key];
	}//end cachedRead()

	/**
	 * Replace `$memberOf` in an operator object with `$in` over the caller's set.
	 *
	 * The SQL emitters and OperatorEvaluator already handle `$in`, including the
	 * empty list, so whoever resolves through this reads one set. A sibling `$in`
	 * is intersected with the set; other siblings are resolved by the caller's
	 * own resolver and still apply.
	 *
	 * @param array<string, mixed> $operators The operator object holding `$memberOf`.
	 * @param array{userId: string|null, resolveSibling: callable} $caller The current user (null when
	 *        nobody is signed in) and what resolves the dynamic tokens of a sibling operand.
	 *
	 * @return array<string, mixed>|null The operators with `$in`, or null (deny) when unresolvable.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function resolveOperators(array $operators, array $caller): ?array {
		['userId' => $userId, 'resolveSibling' => $resolveSibling] = $caller;
		$siblings = static fn (): array => array_map($resolveSibling, array_diff_key($operators, [self::OPERATOR => true]));
		return $this->narrowed(set: $this->valuesFor(operand: ($operators[self::OPERATOR] ?? null), userId: $userId), siblings: $siblings);
	}//end resolveOperators()

	/**
	 * The resolved sibling operators with `$in` narrowed to the membership set.
	 *
	 * The siblings are resolved only once the set is known, so an unresolvable
	 * operand denies without resolving anything else.
	 *
	 * @param string[]|null $set      The caller's membership set, or null when the operand is unresolvable.
	 * @param Closure       $siblings Resolves the sibling operators.
	 *
	 * @return array<string, mixed>|null The operators with `$in`, or null (deny) when unresolvable.
	 */
	private function narrowed(?array $set, Closure $siblings): ?array {
		if ($set === null) {
			return null;
		}

		$resolved = $siblings();
		$sibling = ($resolved['$in'] ?? $set);
		if (self::isList(value: $sibling) === false) {
			return null;
		}

		$resolved['$in'] = array_values(array_intersect($set, $sibling));

		return $resolved;
	}//end narrowed()

	/**
	 * Check the operand and fill in its defaults.
	 *
	 * @param mixed $operand The `$memberOf` operand.
	 *
	 * @return array<string, mixed>|null The operand, or null when it is malformed.
	 */
	private function normalise(mixed $operand): ?array {
		if (self::isMap(value: $operand) === false) {
			return null;
		}

		$spec = $this->specOf(operand: $operand);
		if (self::isComplete(spec: $spec) === false) {
			return null;
		}

		return $spec;
	}//end normalise()

	/**
	 * The operand's fields, trimmed and defaulted; `where` null and `current` false when malformed.
	 *
	 * @param array<string, mixed> $operand The `$memberOf` operand, a map.
	 *
	 * @return array<string, mixed> The fields in the order the cache key is built from.
	 */
	private function specOf(array $operand): array {
		return [
			'schema'   => trim((string)($operand['schema'] ?? '')),
			'register' => trim((string)($operand['register'] ?? '')),
			'property' => trim((string)($operand['property'] ?? '')),
			'match'    => trim((string)($operand['match'] ?? self::DEFAULT_MATCH)),
			'where'    => $this->normaliseWhere(where: ($operand['where'] ?? [])),
			'current'  => $this->normaliseWindow(current: ($operand['current'] ?? null)),
		];
	}//end specOf()

	/**
	 * Whether an operand names a schema, property and match field and has a well-formed `where` and window.
	 *
	 * @param array<string, mixed> $spec The fields from specOf().
	 *
	 * @return bool True when the operand is usable.
	 */
	private static function isComplete(array $spec): bool {
		return $spec['schema'] !== '' && $spec['property'] !== '' && $spec['match'] !== ''
			&& $spec['where'] !== null && $spec['current'] !== false;
	}//end isComplete()

	/**
	 * Check the `where` filters: a map of field to literal or operator object, without `$memberOf`.
	 *
	 * @param mixed $where The operand's `where`.
	 *
	 * @return array<string, mixed>|null The filters sorted by field, or null when they are malformed.
	 */
	private function normaliseWhere(mixed $where): ?array {
		if ($where !== [] && self::isMap(value: $where) === false) {
			return null;
		}

		if (self::nestsMemberOf(where: $where) === true) {
			return null;
		}

		ksort($where);

		return $where;
	}//end normaliseWhere()

	/**
	 * Whether a `where` filter uses `$memberOf` itself, which is not allowed.
	 *
	 * @param array<string, mixed> $where The filters.
	 *
	 * @return bool True when any filter is an operator object holding `$memberOf`.
	 */
	private static function nestsMemberOf(array $where): bool {
		foreach ($where as $condition) {
			if (is_array($condition) === true && array_key_exists(self::OPERATOR, $condition) === true) {
				return true;
			}
		}

		return false;
	}//end nestsMemberOf()

	/**
	 * Whether a value is a non-empty array with keys that are not a plain list.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a map.
	 */
	private static function isMap(mixed $value): bool {
		return is_array($value) === true && array_is_list($value) === false;
	}//end isMap()

	/**
	 * Whether a value is an array that is a plain list (an empty array included).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a list.
	 */
	private static function isList(mixed $value): bool {
		return is_array($value) === true && array_is_list($value) === true;
	}//end isList()

	/**
	 * Check the validity window: absent, or at least one of `from` and `until` names a field.
	 *
	 * @param mixed $current The operand's `current`.
	 *
	 * @return array{from: string, until: string}|false|null The window, null when there is none, false when it is malformed.
	 */
	private function normaliseWindow(mixed $current): array|false|null {
		if ($current === null) {
			return null;
		}

		// A scalar casts to a list without `from` or `until`, so it is malformed too.
		$current = (array)$current;
		$from    = trim((string)($current['from'] ?? ''));
		$until   = trim((string)($current['until'] ?? ''));
		if ($from . $until === '') {
			return false;
		}

		return ['from' => $from, 'until' => $until];
	}//end normaliseWindow()

	/**
	 * Read the caller's membership rows and collect the set.
	 *
	 * @param MemberOfLookup $lookup The normalised operand and the current user.
	 *
	 * @return string[] The set.
	 */
	private function read(MemberOfLookup $lookup): array {
		try {
			$rows = $this->rows->searchRows(lookup: $lookup);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[MemberOfResolver] Could not read the membership rows; the caller is a member of nothing',
				context: ['schema' => $lookup->spec['schema'], 'error' => $e->getMessage()]
			);
			return [];
		}

		if (is_array($rows) === false) {
			return [];
		}

		return $this->setFrom(rows: $rows, lookup: $lookup);
	}//end read()

	/**
	 * The set over the rows that belong to the caller and pass the filters and window.
	 *
	 * @param array<int, mixed> $rows   The rows the search returned.
	 * @param MemberOfLookup    $lookup The normalised operand and the current user.
	 *
	 * @return string[] The set.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DepartmentMatrixPersonValues::collect() is the one pure reader of a
	 *      user's values off rows that re-checks the user match; calling it keeps the two readers identical.
	 */
	private function setFrom(array $rows, MemberOfLookup $lookup): array {
		$spec = $lookup->spec;
		if (count($rows) >= self::ROW_LIMIT) {
			$this->logger->warning(
				message: '[MemberOfResolver] The caller has more membership rows than are read; the set is truncated',
				context: ['schema' => $spec['schema'], 'limit' => self::ROW_LIMIT]
			);
		}

		return DepartmentMatrixPersonValues::collect(
			persons: $this->filter->countedRows(rows: $rows, spec: $spec),
			property: $spec['property'],
			match: $spec['match'],
			userId: $lookup->userId
		);
	}//end setFrom()
}//end class
