<?php

/**
 * OpenRegister ReferenceFilterParser
 *
 * Parses `_ref[<property>][<field>]` out of a query: a filter on a field of the object a reference
 * property points to (query-filter-through-a-reference D-1, D-2, D-4).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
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

namespace OCA\OpenRegister\Service\Query;

use Closure;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Schemas\ReferenceFilterDeclaration;

/**
 * Reads `_ref` blocks against the queried schema and refuses what it cannot honour.
 *
 *     _ref[aanvrager][woonplaats]=Zuiddrecht
 *     _ref[cursus][startdatum][gte]=2026-09-01
 *     _ref[aanvrager:2][woonplaats]=Oosterhout      (a second, independent referenced object)
 *
 * `_ref` names one of the queried schema's own reference properties; the
 * referenced schema is the one that property declares, so the caller never
 * names it. Each block becomes a forward {@see RelatedRowFilter} on that schema
 * joined on that property, the shape `_referenced` already produces, so the
 * applier, its access predicate and its refusals are shared rather than
 * written twice. The operators and the `eq` / `in` shorthands are
 * {@see RelatedRowFilterParser}'s, spelled the same way.
 *
 * 🔴 IT REFUSES RATHER THAN DROPS (D-2): an unknown property, a property that
 * is not a reference, a field the referenced schema lacks, an unknown operator
 * and a chain each throw, naming the part. A dropped filter answers the
 * unfiltered set to a narrow question.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class ReferenceFilterParser {

	/**
	 * The query key the blocks live under.
	 */
	public const KEY = '_ref';

	/**
	 * Separates a property from the suffix that asks for another referenced object.
	 */
	private const SUFFIX_SEPARATOR = ':';

	/**
	 * The refusal for a reference whose schema cannot be found: path, target, property.
	 */
	private const UNRESOLVED_REFERENCE = '%s: the schema \'%s\' that property \'%s\' references cannot be found.';

	/**
	 * Constructor.
	 *
	 * @param Closure(string): ?Schema $resolveSchema Resolves a property's `$ref` (id, uuid, slug or path)
	 *                                                to a schema, or null.
	 */
	public function __construct(
		private readonly Closure $resolveSchema,
	) {
	}//end __construct()

	/**
	 * Every `_ref` block in a query, as forward related-row filters.
	 *
	 * @param array<string, mixed> $query  The query parameters.
	 * @param Schema               $schema The schema being queried.
	 *
	 * @return array<int, RelatedRowFilter> The filters, in the order written.
	 *
	 * @throws InvalidArgumentException When a block is unusable.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function parse(array $query, Schema $schema): array {
		$raw = ($query[self::KEY] ?? null);
		if ($raw === null) {
			return [];
		}

		if (is_array($raw) === false || $raw === []) {
			throw new InvalidArgumentException(self::KEY . ' must be an object of reference-property blocks, and it is not.');
		}

		$filters = [];
		foreach ($raw as $key => $block) {
			$filters = array_merge($filters, $this->filtersForBlock(entry: ['key' => (string)$key, 'block' => $block], schema: $schema));
		}

		return $filters;
	}//end parse()

	/**
	 * The referenced schema of a facet over `_ref[<property>][<field>]`, refusing what the filter refuses.
	 *
	 * A facet over a referenced field takes the same names as the filter, so it
	 * refuses the same things the same way: an unknown property, a property
	 * that is not a reference, a field the referenced schema lacks and a chain
	 * each throw, naming the part (D-2).
	 *
	 * @param string $property The reference property of the queried schema.
	 * @param string $field    The field of the referenced schema.
	 * @param Schema $schema   The schema being queried.
	 *
	 * @return Schema The referenced schema.
	 *
	 * @throws InvalidArgumentException When the property or field is unusable.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function facetTarget(string $property, string $field, Schema $schema): Schema {
		$path = sprintf('_facets[%s][%s]', self::KEY, $property);
		$name = self::propertyName(key: $property);
		if (str_contains($property, self::SUFFIX_SEPARATOR) === true) {
			throw new InvalidArgumentException(sprintf('%s: a facet names the property without a suffix.', $path));
		}

		$referenced = $this->referencedSchema(schema: $schema, named: ['property' => $name, 'path' => $path]);
		$this->assertFields(block: [$field => null], target: ['schema' => $referenced, 'path' => $path]);

		return $referenced;
	}//end facetTarget()

	/**
	 * The register a reference property reads its referenced schema in, when it names one.
	 *
	 * The same key the save path reads to check a reference (`register` on the
	 * property, or on its `items` for a list of references). Null means the
	 * queried register (D-4).
	 *
	 * @param array<string, mixed> $config The reference property's declaration.
	 *
	 * @return string|null The register id or slug, or null when the property names none.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function registerOf(array $config): ?string {
		return ReferenceRegister::of(config: $config);
	}//end registerOf()

	/**
	 * The filter one `_ref[<property>]` block asks for.
	 *
	 * @param array{key: string, block: mixed} $entry  The block key (the property, optionally with a `:n` suffix) and the block's conditions.
	 * @param Schema                          $schema The schema being queried.
	 *
	 * @return array<int, RelatedRowFilter> The filter.
	 *
	 * @throws InvalidArgumentException When the block is unusable.
	 */
	private function filtersForBlock(array $entry, Schema $schema): array {
		$key      = $entry['key'];
		$block    = $entry['block'];
		$property = self::propertyName(key: $key);
		$path     = sprintf('%s[%s]', self::KEY, $key);

		$referenced = $this->referencedSchema(schema: $schema, named: ['property' => $property, 'path' => $path]);

		if (is_array($block) === false || $block === []) {
			throw self::refused(format: '%s must carry at least one condition.', args: [$path]);
		}

		$this->assertFields(block: $block, target: ['schema' => $referenced, 'path' => $path]);

		$named = ['schemaKey' => (string)$referenced->getId(), 'property' => $property, 'path' => $path];

		return self::translatedFilters(named: $named, block: $block);
	}//end filtersForBlock()

	/**
	 * The filters of one `_ref` block, read through the forward block it is equivalent to.
	 * The operator grammar is RelatedRowFilterParser's; reusing it on the equivalent
	 * forward block keeps `_ref` and `_referenced` from drifting apart.
	 *
	 * @param array{schemaKey: string, property: string, path: string} $named The referenced schema's id, the property
	 *                                                                        the block filters on, and the block's
	 *                                                                        path as the caller wrote it.
	 * @param array                                                    $block The block's conditions.
	 *
	 * @return array<int, RelatedRowFilter> The filters.
	 *
	 * @throws InvalidArgumentException When the block is unusable, naming it as written.
	 */
	private static function translatedFilters(array $named, array $block): array {
		['schemaKey' => $schemaKey, 'property' => $property, 'path' => $path] = $named;
		try {
			return self::forwardFilters(forwardBlock: [$schemaKey => [$property => $block]]);
		} catch (InvalidArgumentException $e) {
			// Name the block as the caller wrote it, not as it was translated.
			throw self::asWritten(error: $e, names: [sprintf('%s[%s][%s]', RelatedRowFilterParser::FORWARD_KEY, $schemaKey, $property), $path]);
		}
	}//end translatedFilters()

	/**
	 * The filters RelatedRowFilterParser reads from one forward block.
	 *
	 * @param array<int|string, array<string, mixed>> $forwardBlock The conditions, keyed by schema id, then property.
	 *
	 * @return array<int, RelatedRowFilter> The filters.
	 *
	 * @throws InvalidArgumentException When the forward parser refuses the block.
	 */
	private static function forwardFilters(array $forwardBlock): array {
		return (new RelatedRowFilterParser(key: RelatedRowFilterParser::FORWARD_KEY))->parse(
			[RelatedRowFilterParser::FORWARD_KEY => $forwardBlock]
		);
	}//end forwardFilters()

	/**
	 * The forward parser's refusal, naming the block as the caller wrote it.
	 *
	 * @param InvalidArgumentException $error The forward parser's refusal.
	 * @param array{0: string, 1: string} $names The translated block path, then the path as written.
	 *
	 * @return InvalidArgumentException The same refusal under the written path, chained to the original.
	 */
	private static function asWritten(InvalidArgumentException $error, array $names): InvalidArgumentException {
		return new InvalidArgumentException(str_replace($names[0], $names[1], $error->getMessage()), 0, $error);
	}//end asWritten()

	/**
	 * A refusal with its message filled in.
	 *
	 * @param string            $format The message, as for sprintf.
	 * @param array<int, mixed> $args   The values for its placeholders.
	 *
	 * @return InvalidArgumentException The refusal.
	 */
	private static function refused(string $format, array $args): InvalidArgumentException {
		return new InvalidArgumentException(vsprintf($format, $args));
	}//end refused()

	/**
	 * The property a block key names, without its suffix, refusing a blank name or a chain.
	 *
	 * @param string $key The block key.
	 *
	 * @return string The property.
	 *
	 * @throws InvalidArgumentException When it is blank or a chain.
	 */
	private static function propertyName(string $key): string {
		$property = self::withoutSuffix(key: $key);
		if ($property === '') {
			throw new InvalidArgumentException(sprintf('%s[%s] names no property.', self::KEY, $key));
		}

		self::assertNotAChain(name: $property, path: sprintf('%s[%s]', self::KEY, $key));

		return $property;
	}//end propertyName()

	/**
	 * A block key without its `:n` suffix, trimmed, refusing a suffix that is not a number.
	 *
	 * @param string $key The block key.
	 *
	 * @return string The key without its suffix; may be blank.
	 *
	 * @throws InvalidArgumentException When the suffix is blank or not a number.
	 */
	private static function withoutSuffix(string $key): string {
		$property = trim($key);
		$cut      = strpos($property, self::SUFFIX_SEPARATOR);
		if ($cut === false) {
			return $property;
		}

		$suffix = substr($property, ($cut + 1));
		if ($suffix === '' || ctype_digit($suffix) === false) {
			throw self::refused(format: '%s[%s]: the suffix after \':\' must be a number.', args: [self::KEY, $key]);
		}

		return trim(substr($property, 0, $cut));
	}//end withoutSuffix()

	/**
	 * The schema a reference property of the queried schema points to.
	 *
	 * @param Schema                                $schema The schema being queried.
	 * @param array{property: string, path: string} $named  The property, and the block path for the message.
	 *
	 * @return Schema The referenced schema.
	 *
	 * @throws InvalidArgumentException When the property is unknown, not a reference, or its schema cannot be found.
	 */
	private function referencedSchema(Schema $schema, array $named): Schema {
		['property' => $property, 'path' => $path] = $named;
		$target = self::targetOf(schema: $schema, named: $named);

		$referenced = ($this->resolveSchema)(self::schemaReference(target: $target));
		if ($referenced instanceof Schema === false) {
			throw self::refused(format: self::UNRESOLVED_REFERENCE, args: [$path, $target, $property]);
		}

		return $referenced;
	}//end referencedSchema()

	/**
	 * The schema reference a property points at.
	 *
	 * @param Schema                                $schema The schema holding the property.
	 * @param array{property: string, path: string} $named  The property and the filter path naming it.
	 *
	 * @return string The reference the property declares.
	 *
	 * @throws InvalidArgumentException When the property is unknown or not a reference.
	 */
	private static function targetOf(Schema $schema, array $named): string {
		['property' => $property, 'path' => $path] = $named;

		$config = ($schema->getProperties()[$property] ?? null);
		if (is_array($config) === false) {
			throw self::refused(format: '%s: the schema has no property \'%s\'.', args: [$path, $property]);
		}

		$target = ReferenceFilterDeclaration::targetSchemaOf(config: $config);
		if ($target === null) {
			throw self::refused(format: '%s: the property \'%s\' is not a reference to another schema.', args: [$path, $property]);
		}

		return $target;
	}//end targetOf()

	/**
	 * The identifier a `$ref` names: the last path segment, without a query string.
	 *
	 * @param string $target The `$ref` or `schema` value, e.g. `#/components/schemas/person`.
	 *
	 * @return string The identifier, e.g. `person`.
	 */
	private static function schemaReference(string $target): string {
		$clean = explode('?', $target, 2)[0];
		$slash = strrpos($clean, '/');
		if ($slash === false) {
			return $clean;
		}

		return substr($clean, ($slash + 1));
	}//end schemaReference()

	/**
	 * Refuse a field the referenced schema lacks, or one that reaches through a second reference.
	 *
	 * @param array<string|int, mixed>              $block  The block's conditions, keyed by field.
	 * @param array{schema: Schema, path: string} $target The referenced schema, and the block path for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a field is unknown or a chain.
	 */
	private function assertFields(array $block, array $target): void {
		$path       = $target['path'];
		$properties = $target['schema']->getProperties();
		foreach ($block as $field => $value) {
			$name = trim((string)$field);
			self::assertNotAChain(name: $name, path: $path);

			if (array_key_exists($name, $properties) === false) {
				throw new InvalidArgumentException(
					sprintf('%s: the referenced schema has no field \'%s\'.', $path, $name)
				);
			}

			$this->assertNotNested(config: $properties[$name], condition: ['value' => $value, 'path' => sprintf('%s[%s]', $path, $name)]);
		}
	}//end assertFields()

	/**
	 * Refuse `_ref[a][b][c]` where `b` is itself a reference and `c` is not an operator: a second hop.
	 *
	 * @param mixed                             $config    The field's declaration on the referenced schema.
	 * @param array{value: mixed, path: string} $condition The condition as written, and its path for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is a chain.
	 */
	private function assertNotNested(mixed $config, array $condition): void {
		$value = $condition['value'];
		if (is_array($config) === false || self::isOperatorMap(value: $value) === false) {
			return;
		}

		if (ReferenceFilterDeclaration::targetSchemaOf(config: $config) === null) {
			return;
		}

		$operators = array_map(static fn (string|int $key): string => trim((string)$key), array_keys($value));
		if (array_diff($operators, RelatedRowFilterParser::OPERATORS) !== []) {
			throw self::chain(path: $condition['path']);
		}
	}//end assertNotNested()

	/**
	 * Whether a filter value is a map of operators: an array that is not a list.
	 *
	 * @param mixed $value The filter value.
	 *
	 * @return bool
	 */
	private static function isOperatorMap(mixed $value): bool {
		return is_array($value) === true && array_is_list($value) === false;
	}//end isOperatorMap()

	/**
	 * Refuse a dotted name: `applicant.address.city` is a chain, and one level is supported.
	 *
	 * @param string $name The property or field.
	 * @param string $path The path, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is a chain.
	 */
	private static function assertNotAChain(string $name, string $path): void {
		if (str_contains($name, '.') === true) {
			throw self::chain(path: $path . ' (' . $name . ')');
		}
	}//end assertNotAChain()

	/**
	 * The refusal of a filter through more than one reference.
	 *
	 * @param string $path What was written.
	 *
	 * @return InvalidArgumentException The refusal.
	 */
	private static function chain(string $path): InvalidArgumentException {
		return new InvalidArgumentException(
			sprintf('%s reaches through more than one reference; %s filters one level deep.', $path, self::KEY)
		);
	}//end chain()
}//end class
