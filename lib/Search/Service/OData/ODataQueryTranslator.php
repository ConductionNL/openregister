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
	 * The token patterns by type, tried in order where no punctuation or quote starts a token.
	 *
	 * @var array<string, string>
	 */
	private const TOKEN_PATTERNS = [
		'space' => '/\G\s+/',
		'date' => '/\G\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:\d{2})?)?/',
		'number' => '/\G-?\d+(?:\.\d+)?/',
		'name' => '/\G[A-Za-z_][A-Za-z0-9_]*/',
	];

	/**
	 * The tokens of the filter being parsed.
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $tokens = [];

	/**
	 * The position of the next token.
	 *
	 * @var int
	 */
	private int $pos = 0;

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
		foreach ($this->comparisons(filter: $filter) as $comparison) {
			$params = $this->addComparison(params: $params, comparison: $comparison);
		}

		return $params;
	}//end filter()

	/**
	 * The comparisons a non-empty filter joins, refusing anything left after them.
	 *
	 * @param string $filter The filter.
	 *
	 * @return list<array{0: string, 1: string, 2: string|int|float|bool}>
	 *
	 * @throws InvalidArgumentException When the filter is malformed or uses what is not supported.
	 */
	private function comparisons(string $filter): array {
		$this->tokens = self::tokenize(filter: $filter);
		$this->pos = 0;
		$comparisons = $this->conjunction();
		if ($this->pos < count($this->tokens)) {
			throw new InvalidArgumentException('$filter: unexpected "'.$this->tokens[$this->pos][1].'"');
		}

		return $comparisons;
	}//end comparisons()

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
	public function select(string $select): array|null {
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
	 * Comparisons joined by `and`.
	 *
	 * @return list<array{0: string, 1: string, 2: string|int|float|bool}>
	 */
	private function conjunction(): array {
		$comparisons = $this->operand();
		while ($this->peekWord(word: 'and') === true) {
			$this->pos++;
			$comparisons = array_merge($comparisons, $this->operand());
		}

		if ($this->peekWord(word: 'or') === true) {
			throw new InvalidArgumentException('$filter: "or" is not supported; send one request per alternative');
		}

		return $comparisons;
	}//end conjunction()

	/**
	 * A bracketed conjunction or one comparison.
	 *
	 * @return list<array{0: string, 1: string, 2: string|int|float|bool}>
	 */
	private function operand(): array {
		$token = $this->next(expected: 'a comparison');
		if ($token[0] === '(') {
			return $this->bracketed();
		}

		return [$this->comparison(token: $token)];
	}//end operand()

	/**
	 * The conjunction inside an opened bracket, through its closing bracket.
	 *
	 * @return list<array{0: string, 1: string, 2: string|int|float|bool}>
	 */
	private function bracketed(): array {
		$inner = $this->conjunction();
		if ($this->next(expected: '")"')[0] !== ')') {
			throw new InvalidArgumentException('$filter: missing ")"');
		}

		return $inner;
	}//end bracketed()

	/**
	 * One comparison, starting at the property name already read.
	 *
	 * @param array{0: string, 1: string} $token The token read.
	 *
	 * @return array{0: string, 1: string, 2: string|int|float|bool}
	 */
	private function comparison(array $token): array {
		if ($token[0] !== 'name') {
			throw new InvalidArgumentException('$filter: expected a property name, got "'.$token[1].'"');
		}

		$name = $token[1];
		if (in_array(strtolower($name), ['not', 'or', 'and'], true) === true) {
			throw new InvalidArgumentException('$filter: "'.strtolower($name).'" is not supported here');
		}

		return [$name, $this->operatorAfter(name: $name), $this->literal()];
	}//end comparison()

	/**
	 * The comparison operator after a property name.
	 *
	 * @param string $name The property name, for the message.
	 *
	 * @return string The operator, lower case.
	 */
	private function operatorAfter(string $name): string {
		if (($this->tokens[$this->pos][0] ?? '') === '(') {
			throw new InvalidArgumentException('$filter: the function '.$name.'() is not supported');
		}

		$operator = strtolower($this->next(expected: 'an operator')[1]);
		if (array_key_exists($operator, self::OPERATORS) === false) {
			throw new InvalidArgumentException('$filter: "'.$operator.'" is not one of '.implode(', ', array_keys(self::OPERATORS)));
		}

		return $operator;
	}//end operatorAfter()

	/**
	 * The value of a comparison.
	 *
	 * @return string|int|float|bool
	 */
	private function literal(): string|int|float|bool {
		[$type, $text] = $this->next(expected: 'a value');
		if ($type === 'string' || $type === 'date') {
			return $text;
		}

		if ($type === 'number') {
			return self::number(text: $text);
		}

		return self::word(type: $type, text: $text);
	}//end literal()

	/**
	 * A number token's value: an int when whole, else a float.
	 *
	 * @param string $text The number.
	 *
	 * @return int|float
	 */
	private static function number(string $text): int|float {
		if (preg_match('/^-?\d+$/', $text) === 1) {
			return (int)$text;
		}

		return (float)$text;
	}//end number()

	/**
	 * A value given as a bare word: `true` or `false`, anything else refused.
	 *
	 * @param string $type The token type.
	 * @param string $text The token text.
	 *
	 * @return bool
	 *
	 * @throws InvalidArgumentException For null, and for any other word or token.
	 */
	private static function word(string $type, string $text): bool {
		$word = strtolower($text);
		if ($type === 'name' && in_array($word, ['true', 'false'], true) === true) {
			return $word === 'true';
		}

		if ($type === 'name' && $word === 'null') {
			throw new InvalidArgumentException('$filter: comparing with null is not supported');
		}

		throw new InvalidArgumentException('$filter: "'.$text.'" is not a value; quote a text value as \'...\'');
	}//end word()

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
	 * The next token, refusing the end of the filter.
	 *
	 * @param string $expected What was expected, for the message.
	 *
	 * @return array{0: string, 1: string}
	 */
	private function next(string $expected): array {
		$token = ($this->tokens[$this->pos] ?? null);
		if ($token === null) {
			throw new InvalidArgumentException('$filter: ended where '.$expected.' was expected');
		}

		$this->pos++;

		return $token;
	}//end next()

	/**
	 * Whether the next token is this word.
	 *
	 * @param string $word The word, lower case.
	 *
	 * @return bool
	 */
	private function peekWord(string $word): bool {
		$token = ($this->tokens[$this->pos] ?? null);

		return $token !== null && $token[0] === 'name' && strtolower($token[1]) === $word;
	}//end peekWord()

	/**
	 * Split a filter into tokens.
	 *
	 * @param string $filter The filter.
	 *
	 * @return list<array{0: string, 1: string}> Each a type (`name`, `string`, `number`, `date`, `(`, `)` or `,`) and its text.
	 *
	 * @throws InvalidArgumentException On a character no token starts with, or an unclosed string.
	 */
	private static function tokenize(string $filter): array {
		$tokens = [];
		$pos = 0;
		$length = strlen($filter);
		while ($pos < $length) {
			[$token, $pos] = self::tokenAt(filter: $filter, pos: $pos);
			if ($token[0] !== 'space') {
				$tokens[] = $token;
			}
		}

		return $tokens;
	}//end tokenize()

	/**
	 * The token at a position, and the position after it.
	 *
	 * @param string $filter The filter.
	 * @param int    $pos    The position.
	 *
	 * @return array{0: array{0: string, 1: string}, 1: int} The token (type and text) and the next position.
	 *
	 * @throws InvalidArgumentException On a character no token starts with, or an unclosed string.
	 */
	private static function tokenAt(string $filter, int $pos): array {
		$char = $filter[$pos];
		if (in_array($char, ['(', ')', ','], true) === true) {
			return [[$char, $char], ($pos + 1)];
		}

		if ($char === "'") {
			[$text, $next] = self::quoted(filter: $filter, start: $pos);
			return [['string', $text], $next];
		}

		$token = self::patternToken(filter: $filter, pos: $pos);
		if ($token === null) {
			throw new InvalidArgumentException('$filter: unexpected "'.$char.'"');
		}

		return [$token, ($pos + strlen($token[1]))];
	}//end tokenAt()

	/**
	 * The first token pattern's token at a position, as its type and text, or null when none matches.
	 *
	 * @param string $filter The filter.
	 * @param int    $pos    The position.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private static function patternToken(string $filter, int $pos): ?array {
		foreach (self::TOKEN_PATTERNS as $type => $pattern) {
			if (preg_match($pattern, $filter, $match, 0, $pos) === 1) {
				return [$type, $match[0]];
			}
		}

		return null;
	}//end patternToken()

	/**
	 * A quoted string, `''` standing for one quote.
	 *
	 * @param string $filter The filter.
	 * @param int    $start  The position of the opening quote.
	 *
	 * @return array{0: string, 1: int} The text and the position after the closing quote.
	 */
	private static function quoted(string $filter, int $start): array {
		$text = '';
		$pos = ($start + 1);
		while (($quote = strpos($filter, "'", $pos)) !== false) {
			$text .= substr($filter, $pos, ($quote - $pos));
			if (($filter[($quote + 1)] ?? '') !== "'") {
				return [$text, ($quote + 1)];
			}

			// Two quotes in a row are one literal quote.
			$text .= "'";
			$pos = ($quote + 2);
		}

		throw new InvalidArgumentException('$filter: a quoted value is not closed');
	}//end quoted()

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
