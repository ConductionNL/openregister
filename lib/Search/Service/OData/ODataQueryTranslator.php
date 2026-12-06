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
		$top = self::nonNegativeInt(params: $params, name: '$top');
		$skip = (self::nonNegativeInt(params: $params, name: '$skip') ?? 0);
		$limit = min(($top ?? self::DEFAULT_PAGE_SIZE), self::MAX_PAGE_SIZE);

		$search = $this->filter(filter: trim((string)($params['$filter'] ?? '')));
		$search['_limit'] = $limit;
		$search['_offset'] = $skip;

		$order = $this->orderBy(orderBy: trim((string)($params['$orderby'] ?? '')));
		if ($order !== []) {
			$search['_order'] = $order;
		}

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

		$this->tokens = self::tokenize(filter: $filter);
		$this->pos = 0;
		$comparisons = $this->conjunction();
		if ($this->pos < count($this->tokens)) {
			throw new InvalidArgumentException('$filter: unexpected "'.$this->tokens[$this->pos][1].'"');
		}

		$params = [];
		foreach ($comparisons as [$property, $operator, $value]) {
			$params = $this->addComparison(params: $params, property: $property, operator: $operator, value: $value);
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
			$parts = preg_split('/\s+/', trim($entry));
			$name = ($parts[0] ?? '');
			$direction = strtolower(($parts[1] ?? 'asc'));
			if (count($parts) > 2 || in_array($direction, ['asc', 'desc'], true) === false || self::isName(name: $name) === false) {
				throw new InvalidArgumentException('$orderby: "'.trim($entry).'" is not "<property> asc|desc"');
			}

			$order[$this->sortField(property: $name)] = strtoupper($direction);
		}

		return $order;
	}//end orderBy()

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
			$inner = $this->conjunction();
			if ($this->next(expected: '")"')[0] !== ')') {
				throw new InvalidArgumentException('$filter: missing ")"');
			}

			return $inner;
		}

		if ($token[0] !== 'name') {
			throw new InvalidArgumentException('$filter: expected a property name, got "'.$token[1].'"');
		}

		$name = $token[1];
		if (in_array(strtolower($name), ['not', 'or', 'and'], true) === true) {
			throw new InvalidArgumentException('$filter: "'.strtolower($name).'" is not supported here');
		}

		if (($this->tokens[$this->pos][0] ?? '') === '(') {
			throw new InvalidArgumentException('$filter: the function '.$name.'() is not supported');
		}

		$operator = strtolower($this->next(expected: 'an operator')[1]);
		if (array_key_exists($operator, self::OPERATORS) === false) {
			throw new InvalidArgumentException('$filter: "'.$operator.'" is not one of '.implode(', ', array_keys(self::OPERATORS)));
		}

		return [[$name, $operator, $this->literal()]];
	}//end operand()

	/**
	 * The value of a comparison.
	 *
	 * @return string|int|float|bool
	 */
	private function literal(): string|int|float|bool {
		[$type, $text] = $this->next(expected: 'a value');
		if ($type === 'string') {
			return $text;
		}

		if ($type === 'number') {
			if (preg_match('/^-?\d+$/', $text) === 1) {
				return (int)$text;
			}

			return (float)$text;
		}

		if ($type === 'date') {
			return $text;
		}

		$word = strtolower($text);
		if ($type === 'name' && in_array($word, ['true', 'false'], true) === true) {
			return $word === 'true';
		}

		if ($type === 'name' && $word === 'null') {
			throw new InvalidArgumentException('$filter: comparing with null is not supported');
		}

		throw new InvalidArgumentException('$filter: "'.$text.'" is not a value; quote a text value as \'...\'');
	}//end literal()

	/**
	 * Add one comparison to the search parameters.
	 *
	 * @param array<string, mixed>       $params   The parameters so far.
	 * @param string                     $property The OData name.
	 * @param string                     $operator The OData operator.
	 * @param string|int|float|bool      $value    The value.
	 *
	 * @return array<string, mixed>
	 */
	private function addComparison(array $params, string $property, string $operator, string|int|float|bool $value): array {
		if (is_bool($value) === true) {
			$value = var_export($value, true);
		}

		$target = &$params;
		$key = $property;
		if ($this->isMetadata(name: $property) === true) {
			$params['@self'] ??= [];
			$target = &$params['@self'];
			$key = self::METADATA[$property];
		}

		$mapped = self::OPERATORS[$operator];
		$current = ($target[$key] ?? null);
		if ($mapped === null) {
			if ($current !== null) {
				throw new InvalidArgumentException('$filter: '.$property.' eq cannot be combined with another comparison on '.$property);
			}

			$target[$key] = $value;
			return $params;
		}

		if ($current !== null && is_array($current) === false) {
			throw new InvalidArgumentException('$filter: '.$property.' eq cannot be combined with another comparison on '.$property);
		}

		if (isset($current[$mapped]) === true) {
			throw new InvalidArgumentException('$filter: '.$property.' '.$operator.' is given twice');
		}

		$current = ($current ?? []);
		$current[$mapped] = $value;
		$target[$key] = $current;

		return $params;
	}//end addComparison()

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
		$patterns = [
			'space' => '/\G\s+/',
			'date' => '/\G\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:\d{2})?)?/',
			'number' => '/\G-?\d+(?:\.\d+)?/',
			'name' => '/\G[A-Za-z_][A-Za-z0-9_]*/',
		];
		while ($pos < $length) {
			$char = $filter[$pos];
			if ($char === '(' || $char === ')' || $char === ',') {
				$tokens[] = [$char, $char];
				$pos++;
				continue;
			}

			if ($char === "'") {
				[$text, $pos] = self::quoted(filter: $filter, start: $pos);
				$tokens[] = ['string', $text];
				continue;
			}

			$token = self::patternToken(filter: $filter, pos: $pos, patterns: $patterns);
			if ($token === null) {
				throw new InvalidArgumentException('$filter: unexpected "'.$char.'"');
			}

			if ($token[0] !== 'space') {
				$tokens[] = $token;
			}

			$pos += strlen($token[1]);
		}//end while

		return $tokens;
	}//end tokenize()

	/**
	 * The first pattern's token at a position, as its type and text, or null when none matches.
	 *
	 * @param string                $filter   The filter.
	 * @param int                   $pos      The position.
	 * @param array<string, string> $patterns The token patterns by type, tried in order.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private static function patternToken(string $filter, int $pos, array $patterns): ?array {
		foreach ($patterns as $type => $pattern) {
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
		$length = strlen($filter);
		while ($pos < $length) {
			if ($filter[$pos] === "'") {
				if (($filter[($pos + 1)] ?? '') === "'") {
					$text .= "'";
					$pos += 2;
					continue;
				}

				return [$text, ($pos + 1)];
			}

			$text .= $filter[$pos];
			$pos++;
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
