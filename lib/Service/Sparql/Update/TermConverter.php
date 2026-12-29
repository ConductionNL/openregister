<?php

/**
 * OpenRegister TermConverter
 *
 * Turns an RDF object term into the JSON value of a property.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Update;

use OCA\OpenRegister\Service\Sparql\IriResolver;
use OCA\OpenRegister\Service\Sparql\PropertyShape;

/**
 * Turns an RDF object term into the JSON value of a property.
 *
 * The reverse of TermRenderer: `xsd:integer` to int, `xsd:decimal` to a
 * number, `xsd:boolean` to bool, a relation's thing IRI to the related uuid,
 * a `format: uri` IRI to its string and a language-tagged literal of a
 * translatable property to `{lang: text}`. A term that does not fit the
 * property is refused `datatype_mismatch`.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class TermConverter {

	private const DATE = '/^-?\d{4,}-\d{2}-\d{2}(Z|[+-]\d{2}:\d{2})?$/';

	private const DATE_TIME = '/^-?\d{4,}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})?$/';

	private const INTEGER = '/^[+-]?\d+$/';

	/**
	 * The conversion for a JSON Schema type.
	 */
	private const BY_TYPE = ['integer' => 'integer', 'number' => 'number', 'boolean' => 'boolean'];

	/**
	 * The conversion for a JSON Schema format.
	 */
	private const BY_FORMAT = ['date' => 'date', 'date-time' => 'dateTime'];

	/**
	 * Types that take no literal at all.
	 */
	private const STRUCTURED = ['object' => 'none', 'array' => 'none'];

	/**
	 * Build the converter.
	 *
	 * @param IriResolver $iris Turns a related thing IRI into its uuid.
	 */
	public function __construct(
		private readonly IriResolver $iris,
	) {
	}//end __construct()

	/**
	 * The JSON value of one term for a (non-list) property.
	 *
	 * @param PropertyShape $property The property, or a list's item shape.
	 * @param ObjectTerm    $term     The object term and its subject.
	 *
	 * @return mixed
	 *
	 * @throws UpdateRefusal datatype_mismatch when the term does not fit.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function convert(PropertyShape $property, ObjectTerm $term): mixed {
		if ($term->type === 'iri') {
			return $this->iriValue(property: $property, term: $term);
		}

		if ($term->type !== 'literal' || $property->isRelation() === true) {
			throw $term->mismatch();
		}

		$converted = self::literal(property: $property, term: $term);
		if ($converted === null) {
			throw $term->mismatch();
		}

		return $converted;
	}//end convert()

	/**
	 * The value of an IRI term: a relation's uuid, or a `format: uri` string.
	 *
	 * @param PropertyShape $property The property.
	 * @param ObjectTerm    $term     The IRI term.
	 *
	 * @return string
	 */
	private function iriValue(PropertyShape $property, ObjectTerm $term): string {
		if ($property->isRelation() === true) {
			$target = $this->iris->resolveObject(iri: $term->value);
			if ($target === null || $target->isSkolem() === true) {
				throw $term->mismatch();
			}

			return $target->object->uuid;
		}

		if (in_array($property->get(key: 'format'), ['uri', 'uri-reference'], true) === true) {
			return $term->value;
		}

		throw $term->mismatch();
	}//end iriValue()

	/**
	 * A literal's value: `{lang: text}` for a language-tagged literal of a
	 * translatable property, otherwise the lexical form as the property's type.
	 *
	 * @param PropertyShape $property The property.
	 * @param ObjectTerm    $term     The literal term.
	 *
	 * @return mixed Null when it does not convert.
	 */
	private static function literal(PropertyShape $property, ObjectTerm $term): mixed {
		if ($term->lang === null) {
			return self::literalValue(property: $property, lexical: $term->value);
		}

		if ($property->isTranslatable() === false) {
			return null;
		}

		return [$term->lang => $term->value];
	}//end literal()

	/**
	 * A literal's lexical form as the property's JSON type.
	 *
	 * The JSON type picks the conversion first (integer, number, boolean),
	 * then the format (date, date-time); object and array take no literal,
	 * and anything else keeps the lexical form.
	 *
	 * @param PropertyShape $property The property.
	 * @param string        $lexical  The lexical form.
	 *
	 * @return bool|int|float|string|null Null when it does not convert.
	 */
	private static function literalValue(PropertyShape $property, string $lexical): bool|int|float|string|null {
		$type   = self::word(value: $property->get(key: 'type'));
		$format = self::word(value: $property->get(key: 'format'));
		$method = self::BY_TYPE[$type] ?? self::BY_FORMAT[$format] ?? self::STRUCTURED[$type] ?? 'plain';

		return self::$method(lexical: $lexical);
	}//end literalValue()

	/**
	 * A schema keyword's value as a lookup key: the string, or '' for anything else.
	 *
	 * @param mixed $value The keyword's value.
	 *
	 * @return string
	 */
	private static function word(mixed $value): string {
		if (is_string($value) === true) {
			return $value;
		}

		return '';
	}//end word()

	/**
	 * An `xsd:integer` lexical form as int.
	 *
	 * @param string $lexical The lexical form.
	 *
	 * @return int|null
	 */
	private static function integer(string $lexical): ?int {
		if (preg_match(self::INTEGER, $lexical) !== 1) {
			return null;
		}

		return (int) $lexical;
	}//end integer()

	/**
	 * A numeric lexical form as int when it is whole, float otherwise.
	 *
	 * @param string $lexical The lexical form.
	 *
	 * @return int|float|null
	 */
	private static function number(string $lexical): int|float|null {
		if (is_numeric($lexical) === false) {
			return null;
		}

		return self::integer(lexical: $lexical) ?? (float) $lexical;
	}//end number()

	/**
	 * An `xsd:boolean` lexical form as bool.
	 *
	 * @param string $lexical The lexical form.
	 *
	 * @return bool|null
	 */
	private static function boolean(string $lexical): ?bool {
		return match ($lexical) {
			'true', '1' => true,
			'false', '0' => false,
			default => null,
		};
	}//end boolean()

	/**
	 * An `xsd:date` lexical form, unchanged when it is one.
	 *
	 * @param string $lexical The lexical form.
	 *
	 * @return string|null
	 */
	private static function date(string $lexical): ?string {
		return self::matching(lexical: $lexical, pattern: self::DATE);
	}//end date()

	/**
	 * An `xsd:dateTime` lexical form, unchanged when it is one.
	 *
	 * @param string $lexical The lexical form.
	 *
	 * @return string|null
	 */
	private static function dateTime(string $lexical): ?string {
		return self::matching(lexical: $lexical, pattern: self::DATE_TIME);
	}//end dateTime()

	/**
	 * The lexical form when it matches the pattern, null otherwise.
	 *
	 * @param string $lexical The lexical form.
	 * @param string $pattern The regular expression.
	 *
	 * @return string|null
	 */
	private static function matching(string $lexical, string $pattern): ?string {
		if (preg_match($pattern, $lexical) !== 1) {
			return null;
		}

		return $lexical;
	}//end matching()

	/**
	 * No literal fits an object or array property.
	 *
	 * @param string $lexical The lexical form.
	 *
	 * @return null
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Same signature as the other conversions.
	 */
	private static function none(string $lexical): null {
		return null;
	}//end none()

	/**
	 * Any other property keeps the lexical form.
	 *
	 * @param string $lexical The lexical form.
	 *
	 * @return string
	 */
	private static function plain(string $lexical): string {
		return $lexical;
	}//end plain()
}//end class
