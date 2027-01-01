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
	 * @param array<string, mixed> $property      The JSON Schema property.
	 * @param bool                 $required      Whether the schema lists it in `required`.
	 * @param string|null          $relationClass For a relation, the target schema's class IRI when known.
	 *
	 * @return array{constraints: array<string, list<mixed>>, notExpressed: list<string>}
	 *         The constraints by full predicate IRI (an `sh:in` value is one list), and the
	 *         keywords that have no SHACL form, each with its reason.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) JsonLdRelationProperties is a stateless reader of property definitions.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function of(array $property, bool $required, ?string $relationClass=null): array {
		$constraints  = [];
		$notExpressed = [];
		$isArray      = (($property['type'] ?? null) === 'array');
		$value        = $property;
		if ($isArray === true) {
			$value = [];
		}

		if ($isArray === true && is_array($property['items'] ?? null) === true) {
			$value = $property['items'];
		}

		self::cardinality(property: $property, required: $required, isArray: $isArray, constraints: $constraints);
		if (JsonLdRelationProperties::isRelation(definition: $property) === true) {
			$constraints[self::SH.'nodeKind'] = [self::SH.'IRI'];
			if ($relationClass !== null && $relationClass !== '') {
				$constraints[self::SH.'class'] = [$relationClass];
			}

			return ['constraints' => $constraints, 'notExpressed' => $notExpressed];
		}

		if (($value['translatable'] ?? $property['translatable'] ?? false) === true) {
			$constraints = self::translatable(constraints: $constraints);
			self::valueRange(value: $value, constraints: $constraints, notExpressed: $notExpressed);
			return ['constraints' => $constraints, 'notExpressed' => $notExpressed];
		}

		self::valueType(value: $value, constraints: $constraints, notExpressed: $notExpressed);
		self::valueRange(value: $value, constraints: $constraints, notExpressed: $notExpressed);

		return ['constraints' => $constraints, 'notExpressed' => $notExpressed];
	}//end of()

	/**
	 * `sh:minCount` and `sh:maxCount`: required and scalar, or the array's item bounds.
	 *
	 * @param array<string, mixed>       $property    The property.
	 * @param bool                       $required    Whether it is required.
	 * @param bool                       $isArray     Whether it is an array.
	 * @param array<string, list<mixed>> $constraints The constraints, extended.
	 *
	 * @return void
	 */
	private static function cardinality(array $property, bool $required, bool $isArray, array &$constraints): void {
		$minCount = self::minCount(property: $property, required: $required, isArray: $isArray);
		if ($minCount > 0) {
			$constraints[self::SH.'minCount'] = [$minCount];
		}

		$maxCount = self::maxCount(property: $property, isArray: $isArray);
		if ($maxCount !== null) {
			$constraints[self::SH.'maxCount'] = [$maxCount];
		}
	}//end cardinality()

	/**
	 * The fewest values: one when required, an array's `minItems` when that is more.
	 *
	 * @param array<string, mixed> $property The property.
	 * @param bool                 $required Whether it is required.
	 * @param bool                 $isArray  Whether it is an array.
	 *
	 * @return int The minimum, 0 for none.
	 */
	private static function minCount(array $property, bool $required, bool $isArray): int {
		$minCount = (int) $required;
		if ($isArray === true && is_int($property['minItems'] ?? null) === true) {
			$minCount = max($minCount, $property['minItems']);
		}

		return $minCount;
	}//end minCount()

	/**
	 * The most values: one for a scalar, an array's `maxItems`.
	 *
	 * @param array<string, mixed> $property The property.
	 * @param bool                 $isArray  Whether it is an array.
	 *
	 * @return int|null The maximum, null for none.
	 */
	private static function maxCount(array $property, bool $isArray): ?int {
		if ($isArray === false) {
			return 1;
		}

		if (is_int($property['maxItems'] ?? null) === true) {
			return $property['maxItems'];
		}

		return null;
	}//end maxCount()

	/**
	 * A translatable property: one `rdf:langString` per language, so no single-value cap.
	 *
	 * @param array<string, list<mixed>> $constraints The cardinality so far.
	 *
	 * @return array<string, list<mixed>> The constraints.
	 */
	private static function translatable(array $constraints): array {
		unset($constraints[self::SH.'maxCount']);
		$constraints[self::SH.'datatype']   = [self::RDF.'langString'];
		$constraints[self::SH.'uniqueLang'] = [true];

		return $constraints;
	}//end translatable()

	/**
	 * `sh:datatype` or `sh:nodeKind` from the value's `type` and `format`.
	 *
	 * @param array<string, mixed>       $value        The property, or an array's items.
	 * @param array<string, list<mixed>> $constraints  The constraints, extended.
	 * @param list<string>               $notExpressed The keywords without a SHACL form, extended.
	 *
	 * @return void
	 */
	private static function valueType(array $value, array &$constraints, array &$notExpressed): void {
		$type   = ($value['type'] ?? null);
		$format = ($value['format'] ?? null);
		if ($type === 'string' && self::formatTerm(format: $format, constraints: $constraints) === true) {
			return;
		}

		if (is_string($type) === true && isset(self::TYPE_DATATYPES[$type]) === true) {
			$constraints[self::SH.'datatype'] = [self::XSD.self::TYPE_DATATYPES[$type]];
		}

		if (is_string($format) === true && $format !== '') {
			$notExpressed[] = 'format: '.$format.' (no SHACL datatype)';
		}
	}//end valueType()

	/**
	 * The term a string's `format` maps to, when it has one.
	 *
	 * @param mixed                      $format      The format.
	 * @param array<string, list<mixed>> $constraints The constraints, extended.
	 *
	 * @return bool True when the format was written.
	 */
	private static function formatTerm(mixed $format, array &$constraints): bool {
		if ($format === 'uri' || $format === 'iri') {
			$constraints[self::SH.'nodeKind'] = [self::SH.'IRI'];
			return true;
		}

		if (is_string($format) === true && isset(self::FORMAT_DATATYPES[$format]) === true) {
			$constraints[self::SH.'datatype'] = [self::XSD.self::FORMAT_DATATYPES[$format]];
			return true;
		}

		return false;
	}//end formatTerm()

	/**
	 * `sh:in`, the length bounds, the numeric bounds and `sh:pattern`.
	 *
	 * @param array<string, mixed>       $value        The property, or an array's items.
	 * @param array<string, list<mixed>> $constraints  The constraints, extended.
	 * @param list<string>               $notExpressed The keywords without a SHACL form, extended.
	 *
	 * @return void
	 */
	private static function valueRange(array $value, array &$constraints, array &$notExpressed): void {
		$enum = ($value['enum'] ?? null);
		if (is_array($enum) === true && $enum !== []) {
			// An RDF list holds literals; a partial sh:in would refuse the values it leaves out.
			$allScalar = (count(array_filter($enum, 'is_scalar')) === count($enum));
			if ($allScalar === true) {
				$constraints[self::SH.'in'] = [array_values($enum)];
			}

			if ($allScalar === false) {
				$notExpressed[] = 'enum: a member that is not a string, number or boolean';
			}
		}

		$bounds = (['minLength' => 'minLength', 'maxLength' => 'maxLength'] + self::BOUNDS);
		foreach ($bounds as $keyword => $predicate) {
			if (is_int($value[$keyword] ?? null) === true || is_float($value[$keyword] ?? null) === true) {
				$constraints[self::SH.$predicate] = [$value[$keyword]];
			}
		}

		self::pattern(pattern: ($value['pattern'] ?? null), constraints: $constraints, notExpressed: $notExpressed);
	}//end valueRange()

	/**
	 * `sh:pattern`, or the pattern under `notExpressed` when XPath reads it differently.
	 *
	 * @param mixed                      $pattern      The JSON Schema pattern.
	 * @param array<string, list<mixed>> $constraints  The constraints, extended.
	 * @param list<string>               $notExpressed The keywords without a SHACL form, extended.
	 *
	 * @return void
	 */
	private static function pattern(mixed $pattern, array &$constraints, array &$notExpressed): void {
		if (is_string($pattern) === false || $pattern === '') {
			return;
		}

		if (self::isXPathSafe(pattern: $pattern) === false) {
			$notExpressed[] = 'pattern: '.$pattern.' (PCRE syntax without an XPath form)';
			return;
		}

		$constraints[self::SH.'pattern'] = [$pattern];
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
