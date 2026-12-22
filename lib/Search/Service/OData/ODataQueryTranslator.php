<?php

/**
 * ODataQueryTranslator — OData v4 system query options to an OpenRegister search.
 *
 * Reads `$filter`, `$select`, `$orderby`, `$top`, `$skip` and `$count` and
 * answers the request parameters `ObjectService::buildSearchQuery()` takes,
 * plus the page window and the selected columns. `$filter` takes the
 * comparisons `eq ne gt ge lt le` joined by `and`, with brackets; a value is a
 * quoted string (`'it''s'`), a number, `true`, `false` or a date or date-time.
 * `or`, `not`, functions and `null` are refused by name rather than read as
 * something else, so a BI tool never gets a page that silently ignored part of
 * its filter.
 *
 * The metadata names `id`, `created`, `updated`, `owner` and `organisation`
 * address the object's `@self` columns, unless the schema declares a property
 * of that name, which then wins.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\OData
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\OData;

use InvalidArgumentException;

/**
 * Translates OData query options into OpenRegister search parameters.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */
final class ODataQueryTranslator {
	/**
	 * The page size without `$top`.
	 */
	public const DEFAULT_PAGE_SIZE = 100;

	/**
	 * The largest page one request answers; a larger `$top` is served in pages.
	 */
	public const MAX_PAGE_SIZE = 1000;

	/**
	 * The OData metadata names and the `@self` column each addresses.
	 *
	 * @var array<string, string>
	 */
	public const METADATA = [
		'id' => 'uuid',
		'created' => 'created',
		'updated' => 'updated',
		'owner' => 'owner',
		'organisation' => 'organisation',
	];

	/**
	 * OData comparison operators and the OpenRegister operator each becomes; `eq` is a plain value.
	 *
	 * @var array<string, string|null>
	 */
	private const OPERATORS = [
		'eq' => null,
		'ne' => 'ne',
		'gt' => 'gt',
		'ge' => 'gte',
		'lt' => 'lt',
		'le' => 'lte',
	];

	/**
	 * Constructor.
	 *
	 * @param list<string> $properties The schema's property names.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function __construct(private readonly array $properties) {
	}//end __construct()

	/**
	 * Translate the request's OData options.
	 *
	 * @param array<string, mixed> $params The request parameters, `$filter` and friends by their OData names.
	 *
	 * @return array{params: array<string, mixed>, top: int|null, skip: int, limit: int, select: list<string>|null, count: bool}
	 *         `params` for `buildSearchQuery()`; `top` as asked (null without `$top`); `limit` the page served.
	 *
	 * @throws InvalidArgumentException When an option is malformed or not supported; the message names it.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function translate(array $params): array {
		[$top, $skip, $limit] = self::paging(params: $params);
		$search = $this->searchParams(params: $params, page: ['_limit' => $limit, '_offset' => $skip]);

		return [
			'params' => $search,
			'top' => $top,
			'skip' => $skip,
			'limit' => $limit,
			'select' => $this->select(select: trim((string)($params['$select'] ?? ''))),
			'count' => self::boolOption(params: $params, name: '$count'),
		];
	}//end translate()

	/**
	 * The paging a request asks for: `$top` as asked, `$skip`, and the page served.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array{0: int|null, 1: int, 2: int} The top (null without `$top`), the skip and the limit.
	 *
	 * @throws InvalidArgumentException When `$top` or `$skip` is not a non-negative whole number.
	 */
	private static function paging(array $params): array {
		$top = self::nonNegativeInt(params: $params, name: '$top');
		$skip = (self::nonNegativeInt(params: $params, name: '$skip') ?? 0);

		return [$top, $skip, min(($top ?? self::DEFAULT_PAGE_SIZE), self::MAX_PAGE_SIZE)];
	}//end paging()

	/**
	 * The search parameters of a request: its filter, the page, and its order.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param array<string, int>   $page   `_limit` and `_offset`, which win over a filter on a property of that name.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the filter or the order is malformed.
	 */
	private function searchParams(array $params, array $page): array {
		$search = array_merge($this->filter(filter: trim((string)($params['$filter'] ?? ''))), $page);
		$order = $this->orderBy(orderBy: trim((string)($params['$orderby'] ?? '')));
		if ($order !== []) {
			$search['_order'] = $order;
		}

		return $search;
	}//end searchParams()

	/**
	 * The search parameters a `$filter` stands for.
	 *
	 * @param string $filter The `$filter` value; empty for none.
	 *
	 * @return array<string, mixed> Property filters, and metadata ones under `@self`.
	 *
	 * @throws InvalidArgumentException When the filter is malformed or uses what is not supported.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function filter(string $filter): array {
		if ($filter === '') {
			return [];
		}

		$params = [];
		$parser = new ODataFilterParser(operators: array_keys(self::OPERATORS));
		foreach ($parser->comparisons(filter: $filter) as $comparison) {
			$params = $this->addComparison(params: $params, comparison: $comparison);
		}

		return $params;
	}//end filter()

	/**
	 * The `_order` map a `$orderby` stands for.
	 *
	 * @param string $orderBy The `$orderby` value; empty for none.
	 *
	 * @return array<string, string> Field (metadata as `@self.<column>`) => ASC or DESC.
	 *
	 * @throws InvalidArgumentException When an entry is not `<property> [asc|desc]`.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function orderBy(string $orderBy): array {
		$order = [];
		if ($orderBy === '') {
			return $order;
		}

		foreach (explode(',', $orderBy) as $entry) {
			[$name, $direction] = self::orderEntry(entry: $entry);
			$order[$this->sortField(property: $name)] = $direction;
		}

		return $order;
	}//end orderBy()

	/**
	 * One `$orderby` entry as its name and its direction.
	 *
	 * @param string $entry The entry, `<property> [asc|desc]`.
	 *
	 * @return array{0: string, 1: string} The name, and ASC or DESC.
	 *
	 * @throws InvalidArgumentException When the entry is not `<property> [asc|desc]`.
	 */
	private static function orderEntry(string $entry): array {
		$parts = preg_split('/\s+/', trim($entry));
		$name = ($parts[0] ?? '');
		$direction = strtolower(($parts[1] ?? 'asc'));
		if (count($parts) > 2 || in_array($direction, ['asc', 'desc'], true) === false || self::isName(name: $name) === false) {
			throw new InvalidArgumentException('$orderby: "'.trim($entry).'" is not "<property> asc|desc"');
		}

		return [$name, strtoupper($direction)];
	}//end orderEntry()

	/**
	 * The columns a `$select` names, or null for all.
	 *
	 * @param string $select The `$select` value; empty or `*` for all.
	 *
	 * @return list<string>|null The names, in the order given.
	 *
	 * @throws InvalidArgumentException When a name is not a plain property name.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function select(string $select): ?array {
		if ($select === '' || $select === '*') {
			return null;
		}

		$names = [];
		foreach (explode(',', $select) as $name) {
			$name = trim($name);
			if (self::isName(name: $name) === false) {
				throw new InvalidArgumentException('$select: "'.$name.'" is not a property name');
			}

			$names[] = $name;
		}

		return array_values(array_unique($names));
	}//end select()

	/**
	 * Whether a name addresses a metadata column rather than a property.
	 *
	 * @param string $name The OData name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function isMetadata(string $name): bool {
		return array_key_exists($name, self::METADATA) === true && in_array($name, $this->properties, true) === false;
	}//end isMetadata()

	/**
	 * Whether `$select` may name this: a property of the entity set or a metadata column.
	 *
	 * @param string $name The OData name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function isSelectable(string $name): bool {
		return in_array($name, $this->properties, true) === true || $this->isMetadata(name: $name) === true;
	}//end isSelectable()

	/**
	 * Add one comparison to the search parameters; a metadata name lands under `@self`.
	 *
	 * @param array<string, mixed>                                  $params     The parameters so far.
	 * @param array{0: string, 1: string, 2: string|int|float|bool} $comparison The OData name, operator and value.
	 *
	 * @return array<string, mixed>
	 */
	private function addComparison(array $params, array $comparison): array {
		$property = $comparison[0];
		if ($this->isMetadata(name: $property) === false) {
			return self::withComparison(target: $params, comparison: [...$comparison, $property]);
		}

		$metadata = [...$comparison, self::METADATA[$property]];
		$params['@self'] = self::withComparison(target: ($params['@self'] ?? []), comparison: $metadata);

		return $params;
	}//end addComparison()

	/**
	 * Add one comparison under its key: a plain value for `eq`, an operator map otherwise.
	 *
	 * @param array<string, mixed>                                             $target     The parameters to add to.
	 * @param array{0: string, 1: string, 2: string|int|float|bool, 3: string} $comparison The OData name, operator, value and key.
	 *
	 * @return array<string, mixed>
	 */
	private static function withComparison(array $target, array $comparison): array {
		if (is_bool($comparison[2]) === true) {
			$comparison[2] = var_export($comparison[2], true);
		}

		if (self::OPERATORS[$comparison[1]] === null) {
			return self::withEquality(target: $target, comparison: $comparison);
		}

		return self::withRange(target: $target, comparison: $comparison);
	}//end withComparison()

	/**
	 * Add an `eq` comparison, which cannot share its key with any other.
	 *
	 * @param array<string, mixed>                                        $target     The parameters to add to.
	 * @param array{0: string, 1: string, 2: string|int|float, 3: string} $comparison The OData name, operator, value and key.
	 *
	 * @return array<string, mixed>
	 */
	private static function withEquality(array $target, array $comparison): array {
		[$property, , $value, $key] = $comparison;
		if (($target[$key] ?? null) !== null) {
			throw new InvalidArgumentException('$filter: '.$property.' eq cannot be combined with another comparison on '.$property);
		}

		$target[$key] = $value;

		return $target;
	}//end withEquality()

	/**
	 * Add a range comparison to its key's operator map; each operator once, never beside an `eq`.
	 *
	 * @param array<string, mixed>                                        $target     The parameters to add to.
	 * @param array{0: string, 1: string, 2: string|int|float, 3: string} $comparison The OData name, operator, value and key.
	 *
	 * @return array<string, mixed>
	 */
	private static function withRange(array $target, array $comparison): array {
		[$property, $operator, $value, $key] = $comparison;
		$mapped = self::OPERATORS[$operator];
		$current = ($target[$key] ?? null);
		if ($current !== null && is_array($current) === false) {
			throw new InvalidArgumentException('$filter: '.$property.' eq cannot be combined with another comparison on '.$property);
		}

		if (isset($current[$mapped]) === true) {
			throw new InvalidArgumentException('$filter: '.$property.' '.$operator.' is given twice');
		}

		$current = ($current ?? []);
		$current[$mapped] = $value;
		$target[$key] = $current;

		return $target;
	}//end withRange()

	/**
	 * The `_order` field for an OData name.
	 *
	 * @param string $property The OData name.
	 *
	 * @return string
	 */
	private function sortField(string $property): string {
		if ($this->isMetadata(name: $property) === true) {
			return '@self.'.self::METADATA[$property];
		}

		return $property;
	}//end sortField()

	/**
	 * Whether a name is a plain property name.
	 *
	 * @param string $name The name.
	 *
	 * @return bool
	 */
	private static function isName(string $name): bool {
		return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1;
	}//end isName()

	/**
	 * A non-negative integer option, or null when absent.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param string               $name   The option.
	 *
	 * @return int|null
	 */
	private static function nonNegativeInt(array $params, string $name): ?int {
		$value = trim((string)($params[$name] ?? ''));
		if ($value === '') {
			return null;
		}

		if (preg_match('/^\d+$/', $value) !== 1) {
			throw new InvalidArgumentException($name.' must be a non-negative whole number');
		}

		return (int)$value;
	}//end nonNegativeInt()

	/**
	 * A `true`/`false` option.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param string               $name   The option.
	 *
	 * @return bool
	 */
	private static function boolOption(array $params, string $name): bool {
		$value = strtolower(trim((string)($params[$name] ?? 'false')));
		if (in_array($value, ['true', 'false', ''], true) === false) {
			throw new InvalidArgumentException($name.' must be true or false');
		}

		return $value === 'true';
	}//end boolOption()
}//end class
