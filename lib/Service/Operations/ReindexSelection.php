<?php

/**
 * ReindexSelection: the one selection an administrator asks to reindex.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Operations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Operations;

/**
 * A register and schema, a register and schema with object list filters, or
 * a list of object ids: exactly one of the three.
 *
 * Two selections in one request are refused rather than combined, because
 * whether the ids narrow the schema or add to it is a guess either way, and a
 * reindex of the wrong set is only noticed when a search keeps missing.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
 */
final readonly class ReindexSelection {

	/**
	 * Query keys that would page the selection or turn its entities into
	 * rendered projections; a selection has no use for either.
	 *
	 * @var array<int, string>
	 */
	private const STRIPPED_QUERY_KEYS = ['_extend', '_fields', '_filter', '_unset', '_limit', '_offset', '_count', '_page'];

	/**
	 * Every object of one register and schema.
	 *
	 * @var string
	 */
	public const KIND_SCHEMA = 'schema';

	/**
	 * The objects of one register and schema that match object list filters.
	 *
	 * @var string
	 */
	public const KIND_FILTER = 'filter';

	/**
	 * The objects a list of ids names.
	 *
	 * @var string
	 */
	public const KIND_IDS = 'ids';

	/**
	 * The register, for a schema or filter selection.
	 *
	 * @var integer|null
	 */
	public ?int $registerId;

	/**
	 * The schema, for a schema or filter selection.
	 *
	 * @var integer|null
	 */
	public ?int $schemaId;

	/**
	 * Describe the selection.
	 *
	 * @param string               $kind    One of the KIND_ constants.
	 * @param ReindexScope|null    $scope   The register and schema, for a schema or filter selection.
	 * @param array<string, mixed> $filters The object list filters, for a filter selection.
	 * @param array<int, string>   $ids     The object ids, for an id selection.
	 */
	public function __construct(
		public string $kind,
		?ReindexScope $scope = null,
		public array $filters = [],
		public array $ids = [],
	) {
		$this->registerId = $scope?->registerId;
		$this->schemaId   = $scope?->schemaId;
	}//end __construct()

	/**
	 * Read the selection from request parameters, refusing anything but exactly one.
	 *
	 * @param array<string, mixed> $params The request parameters: `register`, `schema`, `filters`, `ids`.
	 *
	 * @return self The selection.
	 *
	 * @throws ReindexRefusedException When the parameters hold no selection or more than one.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	public static function fromRequest(array $params): self {
		$hasFilters = (($params['filters'] ?? null) !== null && $params['filters'] !== []);
		if (($params['ids'] ?? null) !== null) {
			return self::idSelectionFrom(params: $params, hasFilters: $hasFilters);
		}

		if (self::carriesScope(params: $params) === false) {
			throw new ReindexRefusedException(
				message: 'Send exactly one selection: a register and schema (with or without filters), or a list of object ids.'
			);
		}

		return self::scopeFrom(params: $params, hasFilters: $hasFilters);
	}//end fromRequest()

	/**
	 * The id selection, refused when the parameters also carry a register, a schema or filters.
	 *
	 * @param array<string, mixed> $params     The request parameters, with `ids`.
	 * @param bool                 $hasFilters Whether the parameters carry filters.
	 *
	 * @return self The selection.
	 *
	 * @throws ReindexRefusedException When the selection is mixed or the ids are not a list of ids.
	 */
	private static function idSelectionFrom(array $params, bool $hasFilters): self {
		if (self::carriesScope(params: $params) === true || $hasFilters === true) {
			throw new ReindexRefusedException(
				message: 'Send exactly one selection: a register and schema (with or without filters), or a list of object ids, not both.'
			);
		}

		return new self(kind: self::KIND_IDS, ids: self::idsFrom(value: $params['ids']));
	}//end idSelectionFrom()

	/**
	 * Whether the parameters name a register or a schema.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return bool True when either is given.
	 */
	private static function carriesScope(array $params): bool {
		return ($params['register'] ?? null) !== null || ($params['schema'] ?? null) !== null;
	}//end carriesScope()

	/**
	 * The register selection, with or without filters.
	 *
	 * @param array<string, mixed> $params     The request parameters.
	 * @param bool                 $hasFilters Whether the parameters carry filters.
	 *
	 * @return self The selection.
	 *
	 * @throws ReindexRefusedException When the register or schema is not a numeric id, or the filters are not an object.
	 */
	private static function scopeFrom(array $params, bool $hasFilters): self {
		$registerId = self::positiveIntFrom(value: ($params['register'] ?? null));
		$schemaId = self::positiveIntFrom(value: ($params['schema'] ?? null));
		if ($registerId === null || $schemaId === null) {
			throw new ReindexRefusedException(message: 'A register selection names both the register and the schema by their numeric id.');
		}

		if ($hasFilters === false) {
			return new self(kind: self::KIND_SCHEMA, scope: new ReindexScope(registerId: $registerId, schemaId: $schemaId));
		}

		if (is_array($params['filters']) === false) {
			throw new ReindexRefusedException(message: 'The filters are an object of object list filters.');
		}

		return new self(kind: self::KIND_FILTER, scope: new ReindexScope(registerId: $registerId, schemaId: $schemaId), filters: $params['filters']);
	}//end scopeFrom()

	/**
	 * The selection as it is stored for the run.
	 *
	 * @return array{kind: string, register: int|null, schema: int|null, filters: array<string, mixed>, ids: array<int, string>} The stored form.
	 */
	public function toArray(): array {
		return [
			'kind' => $this->kind,
			'register' => $this->registerId,
			'schema' => $this->schemaId,
			'filters' => $this->filters,
			'ids' => $this->ids,
		];

	}//end toArray()

	/**
	 * The selection read back from its stored form.
	 *
	 * @param array<string, mixed> $stored The stored form, as toArray() wrote it.
	 *
	 * @return self The selection.
	 *
	 * @throws ReindexRefusedException When the stored form is not a selection.
	 */
	public static function fromArray(array $stored): self {
		$kind = ($stored['kind'] ?? null);
		if (in_array($kind, [self::KIND_SCHEMA, self::KIND_FILTER, self::KIND_IDS], true) === false) {
			throw new ReindexRefusedException(message: 'The stored reindex selection names no known kind.');
		}

		return new self(
			kind: $kind,
			scope: new ReindexScope(
				registerId: self::positiveIntFrom(value: ($stored['register'] ?? null)),
				schemaId: self::positiveIntFrom(value: ($stored['schema'] ?? null))
			),
			filters: self::listFrom(value: ($stored['filters'] ?? [])),
			ids: array_values(array_map(static fn ($id): string => (string)$id, self::listFrom(value: ($stored['ids'] ?? []))))
		);

	}//end fromArray()

	/**
	 * A stored list, or an empty one when the stored value is not a list.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return array The list.
	 */
	private static function listFrom(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end listFrom()

	/**
	 * The object list query of a schema or filter selection: the filters,
	 * stripped of paging and rendering keys, scoped to the register and schema.
	 *
	 * An id selection carries no scope, so its query is empty.
	 *
	 * @return array<string, mixed> The query.
	 */
	public function query(): array {
		if ($this->kind === self::KIND_IDS) {
			return [];
		}

		$query = $this->filters;
		foreach (self::STRIPPED_QUERY_KEYS as $key) {
			unset($query[$key]);
		}

		$query['@self'] = $this->scopedSelf(selfFilters: ($query['@self'] ?? []));

		return $query;

	}//end query()

	/**
	 * The `@self` part of a query, scoped to the selection's register and schema.
	 *
	 * @param mixed $selfFilters The `@self` part of the filters; anything but an array counts as empty.
	 *
	 * @return array<string, mixed> The `@self` part with the register and schema set.
	 */
	private function scopedSelf(mixed $selfFilters): array {
		if (is_array($selfFilters) === false) {
			$selfFilters = [];
		}

		$selfFilters['register'] = $this->registerId;
		$selfFilters['schema']   = $this->schemaId;

		return $selfFilters;

	}//end scopedSelf()

	/**
	 * The query that scopes a read of named objects to the selection's register and schema.
	 *
	 * @return array<string, mixed> The scope, empty for an id selection.
	 */
	public function scope(): array {
		if ($this->kind === self::KIND_IDS) {
			return [];
		}

		return ['@self' => ['register' => $this->registerId, 'schema' => $this->schemaId]];

	}//end scope()

	/**
	 * The ids of an id selection: a non-empty list of non-empty ids, deduplicated.
	 *
	 * @param mixed $value The `ids` parameter.
	 *
	 * @return array<int, string> The ids.
	 *
	 * @throws ReindexRefusedException When the value is not such a list.
	 */
	private static function idsFrom(mixed $value): array {
		if (is_array($value) === false || $value === []) {
			throw new ReindexRefusedException(message: 'The ids are a non-empty list of object ids.');
		}

		$ids = [];
		foreach ($value as $id) {
			$ids[] = self::idFrom(value: $id);
		}

		return array_values(array_unique($ids));

	}//end idsFrom()

	/**
	 * A positive integer id, or null when the value is none.
	 *
	 * @param mixed $value The parameter.
	 *
	 * @return integer|null The id.
	 */
	private static function positiveIntFrom(mixed $value): ?int {
		$id = self::intFrom(value: $value);
		if ($id !== null && $id > 0) {
			return $id;
		}

		return null;

	}//end positiveIntFrom()

	/**
	 * One id of an id selection, trimmed.
	 *
	 * @param mixed $value One entry of the `ids` parameter.
	 *
	 * @return string The id.
	 *
	 * @throws ReindexRefusedException When the entry is not a non-empty string or integer.
	 */
	private static function idFrom(mixed $value): string {
		if ((is_string($value) === false && is_int($value) === false) || trim((string)$value) === '') {
			throw new ReindexRefusedException(message: 'Every id in the list is a non-empty object id.');
		}

		return trim((string)$value);

	}//end idFrom()

	/**
	 * An integer, or a string of digits read as one; null for anything else.
	 *
	 * @param mixed $value The parameter.
	 *
	 * @return integer|null The integer.
	 */
	private static function intFrom(mixed $value): ?int {
		if (is_int($value) === true) {
			return $value;
		}

		if (is_string($value) === true && ctype_digit($value) === true) {
			return (int)$value;
		}

		return null;

	}//end intFrom()
}//end class
