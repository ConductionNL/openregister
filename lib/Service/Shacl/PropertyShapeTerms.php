<?php

/**
 * OpenRegister PropertyShapeTerms
 *
 * The SHACL constraints one JSON Schema property maps to, per the generation
 * table of the shacl-validation design (section 10).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use OCA\OpenRegister\Service\JsonLd\JsonLdRelationProperties;

/**
 * Maps one JSON Schema property to the constraints of its SHACL property shape.
 *
 * The result is plain data, keyed by the full SHACL predicate IRI, so the
 * shape generator writes it into a graph and the union with attached slices
 * can compare it per path and predicate. What has no SHACL form (a `format`
 * without an XSD datatype, a pattern whose PCRE syntax has no XPath meaning)
 * is not guessed: it is listed under `notExpressed` with the reason.
 *
 * A relation is an IRI node, of the target schema's class when the caller
 * knows it. A translatable property holds one `rdf:langString` per language.
 * Nested objects and declared messages are not mapped here.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
final class PropertyShapeTerms {
	/**
	 * The SHACL namespace.
	 *
	 * @var string
	 */
	public const SH = 'http://www.w3.org/ns/shacl#';

	/**
	 * The XML Schema datatypes namespace.
	 *
	 * @var string
	 */
	public const XSD = 'http://www.w3.org/2001/XMLSchema#';

	/**
	 * The RDF namespace.
	 *
	 * @var string
	 */
	public const RDF = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';

	/**
	 * The XSD datatype of a JSON Schema `format`, for string properties.
	 *
	 * @var array<string, string>
	 */
	private const FORMAT_DATATYPES = [
		'date'      => 'date',
		'date-time' => 'dateTime',
		'time'      => 'time',
		'duration'  => 'duration',
	];

	/**
	 * The XSD datatype of a JSON Schema `type`.
	 *
	 * @var array<string, string>
	 */
	private const TYPE_DATATYPES = [
		'string'  => 'string',
		'integer' => 'integer',
		'number'  => 'decimal',
		'boolean' => 'boolean',
	];

	/**
	 * The SHACL predicate of each numeric bound.
	 *
	 * @var array<string, string>
	 */
	private const BOUNDS = [
		'minimum'          => 'minInclusive',
		'maximum'          => 'maxInclusive',
		'exclusiveMinimum' => 'minExclusive',
		'exclusiveMaximum' => 'maxExclusive',
	];

	/**
	 * PCRE constructs that XPath regular expressions do not have, or read differently.
	 *
	 * @var array<int, string>
	 */
	private const PCRE_ONLY = [
		'/\(\?[=!<:PiImsxU]/',
		'/\\\\[1-9AZzGbBQEKhHvVRX]/',
		'/[*+?}][+]/',
	];

	/**
	 * The constraints of one property.
	 *
	 * @param PropertyShapeInput $input The property, whether it is required, and a relation's class.
	 *
	 * @return array{constraints: array<string, list<mixed>>, notExpressed: list<string>}
	 *         The constraints by full predicate IRI (an `sh:in` value is one list), and the
	 *         keywords that have no SHACL form, each with its reason.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) JsonLdRelationProperties is a stateless reader of property definitions.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function of(PropertyShapeInput $input): array {
		$terms = new ShapeTermSet();
		self::cardinality(input: $input, terms: $terms);
		if (JsonLdRelationProperties::isRelation(definition: $input->property) === true) {
			self::relation(relationClass: $input->relationClass, terms: $terms);
			return $terms->toArray();
		}

		self::typeTerms(input: $input, terms: $terms);
		self::valueRange(value: $input->value(), terms: $terms);

		return $terms->toArray();
	}//end of()

	/**
	 * The value's type: `rdf:langString` for a translatable value, else from `type` and `format`.
	 *
	 * @param PropertyShapeInput $input The property.
	 * @param ShapeTermSet       $terms The terms, extended.
	 *
	 * @return void
	 */
	private static function typeTerms(PropertyShapeInput $input, ShapeTermSet $terms): void {
		if ($input->isTranslatable() === true) {
			self::translatable(terms: $terms);
			return;
		}

		self::valueType(value: $input->value(), terms: $terms);
	}//end typeTerms()

	/**
	 * `sh:minCount` and `sh:maxCount`: required and scalar, or the array's item bounds.
	 *
	 * @param PropertyShapeInput $input The property.
	 * @param ShapeTermSet       $terms The terms, extended.
	 *
	 * @return void
	 */
	private static function cardinality(PropertyShapeInput $input, ShapeTermSet $terms): void {
		$minCount = self::minCount(input: $input);
		if ($minCount > 0) {
			$terms->set(predicate: self::SH.'minCount', values: [$minCount]);
		}

		$maxCount = self::maxCount(input: $input);
		if ($maxCount !== null) {
			$terms->set(predicate: self::SH.'maxCount', values: [$maxCount]);
		}
	}//end cardinality()

	/**
	 * The fewest values: one when required, an array's `minItems` when that is more.
	 *
	 * @param PropertyShapeInput $input The property.
	 *
	 * @return int The minimum, 0 for none.
	 */
	private static function minCount(PropertyShapeInput $input): int {
		$minCount = (int) $input->required;
		if ($input->isArray() === true && is_int($input->property['minItems'] ?? null) === true) {
			$minCount = max($minCount, $input->property['minItems']);
		}

		return $minCount;
	}//end minCount()

	/**
	 * The most values: one for a scalar, an array's `maxItems`.
	 *
	 * @param PropertyShapeInput $input The property.
	 *
	 * @return int|null The maximum, null for none.
	 */
	private static function maxCount(PropertyShapeInput $input): ?int {
		if ($input->isArray() === false) {
			return 1;
		}

		if (is_int($input->property['maxItems'] ?? null) === true) {
			return $input->property['maxItems'];
		}

		return null;
	}//end maxCount()

	/**
	 * A relation: an IRI node, of the target schema's class when known.
	 *
	 * @param string|null  $relationClass The target schema's class IRI.
	 * @param ShapeTermSet $terms         The terms, extended.
	 *
	 * @return void
	 */
	private static function relation(?string $relationClass, ShapeTermSet $terms): void {
		$terms->set(predicate: self::SH.'nodeKind', values: [self::SH.'IRI']);
		if ($relationClass !== null && $relationClass !== '') {
			$terms->set(predicate: self::SH.'class', values: [$relationClass]);
		}
	}//end relation()

	/**
	 * A translatable property: one `rdf:langString` per language, so no single-value cap.
	 *
	 * @param ShapeTermSet $terms The terms, with the cardinality so far.
	 *
	 * @return void
	 */
	private static function translatable(ShapeTermSet $terms): void {
		$terms->remove(predicate: self::SH.'maxCount');
		$terms->set(predicate: self::SH.'datatype', values: [self::RDF.'langString']);
		$terms->set(predicate: self::SH.'uniqueLang', values: [true]);
	}//end translatable()

	/**
	 * `sh:datatype` or `sh:nodeKind` from the value's `type` and `format`.
	 *
	 * @param array<string, mixed> $value The property, or an array's items.
	 * @param ShapeTermSet         $terms The terms, extended.
	 *
	 * @return void
	 */
	private static function valueType(array $value, ShapeTermSet $terms): void {
		$type   = ($value['type'] ?? null);
		$format = ($value['format'] ?? null);
		if ($type === 'string' && self::formatTerm(format: $format, terms: $terms) === true) {
			return;
		}

		self::typeDatatype(type: $type, terms: $terms);
		if (is_string($format) === true && $format !== '') {
			$terms->note(reason: 'format: '.$format.' (no SHACL datatype)');
		}
	}//end valueType()

	/**
	 * `sh:datatype` from a JSON Schema `type` that has an XML Schema datatype.
	 *
	 * @param mixed        $type  The type.
	 * @param ShapeTermSet $terms The terms, extended.
	 *
	 * @return void
	 */
	private static function typeDatatype(mixed $type, ShapeTermSet $terms): void {
		if (is_string($type) === true && isset(self::TYPE_DATATYPES[$type]) === true) {
			$terms->set(predicate: self::SH.'datatype', values: [self::XSD.self::TYPE_DATATYPES[$type]]);
		}
	}//end typeDatatype()

	/**
	 * The term a string's `format` maps to, when it has one.
	 *
	 * @param mixed        $format The format.
	 * @param ShapeTermSet $terms  The terms, extended.
	 *
	 * @return bool True when the format was written.
	 */
	private static function formatTerm(mixed $format, ShapeTermSet $terms): bool {
		if ($format === 'uri' || $format === 'iri') {
			$terms->set(predicate: self::SH.'nodeKind', values: [self::SH.'IRI']);
			return true;
		}

		if (is_string($format) === true && isset(self::FORMAT_DATATYPES[$format]) === true) {
			$terms->set(predicate: self::SH.'datatype', values: [self::XSD.self::FORMAT_DATATYPES[$format]]);
			return true;
		}

		return false;
	}//end formatTerm()

	/**
	 * `sh:in`, the length bounds, the numeric bounds and `sh:pattern`.
	 *
	 * @param array<string, mixed> $value The property, or an array's items.
	 * @param ShapeTermSet         $terms The terms, extended.
	 *
	 * @return void
	 */
	private static function valueRange(array $value, ShapeTermSet $terms): void {
		self::enum(enum: ($value['enum'] ?? null), terms: $terms);
		$bounds = (['minLength' => 'minLength', 'maxLength' => 'maxLength'] + self::BOUNDS);
		foreach ($bounds as $keyword => $predicate) {
			if (is_int($value[$keyword] ?? null) === true || is_float($value[$keyword] ?? null) === true) {
				$terms->set(predicate: self::SH.$predicate, values: [$value[$keyword]]);
			}
		}

		self::pattern(pattern: ($value['pattern'] ?? null), terms: $terms);
	}//end valueRange()

	/**
	 * `sh:in` when every member is a literal, otherwise the enum under `notExpressed`.
	 *
	 * @param mixed        $enum  The JSON Schema enum.
	 * @param ShapeTermSet $terms The terms, extended.
	 *
	 * @return void
	 */
	private static function enum(mixed $enum, ShapeTermSet $terms): void {
		if (is_array($enum) === false || $enum === []) {
			return;
		}

		// An RDF list holds literals; a partial sh:in would refuse the values it leaves out.
		if (count(array_filter($enum, 'is_scalar')) === count($enum)) {
			$terms->set(predicate: self::SH.'in', values: [array_values($enum)]);
			return;
		}

		$terms->note(reason: 'enum: a member that is not a string, number or boolean');
	}//end enum()

	/**
	 * `sh:pattern`, or the pattern under `notExpressed` when XPath reads it differently.
	 *
	 * @param mixed        $pattern The JSON Schema pattern.
	 * @param ShapeTermSet $terms   The terms, extended.
	 *
	 * @return void
	 */
	private static function pattern(mixed $pattern, ShapeTermSet $terms): void {
		if (is_string($pattern) === false || $pattern === '') {
			return;
		}

		if (self::isXPathSafe(pattern: $pattern) === false) {
			$terms->note(reason: 'pattern: '.$pattern.' (PCRE syntax without an XPath form)');
			return;
		}

		$terms->set(predicate: self::SH.'pattern', values: [$pattern]);
	}//end pattern()

	/**
	 * Whether a PCRE pattern means the same as an XPath regular expression.
	 *
	 * Conservative: lookarounds, inline flags, non-capturing and named groups,
	 * back-references, anchors such as `\A` and `\z`, and possessive quantifiers
	 * are refused. `\d`, `\w` and `\s` are kept: XPath reads them more widely
	 * (Unicode), which accepts every value PCRE accepted.
	 *
	 * @param string $pattern The PCRE pattern of the JSON Schema.
	 *
	 * @return bool True when it can be written as `sh:pattern` unchanged.
	 */
	private static function isXPathSafe(string $pattern): bool {
		foreach (self::PCRE_ONLY as $construct) {
			if (preg_match($construct, $pattern) === 1) {
				return false;
			}
		}

		return true;
	}//end isXPathSafe()
}//end class
