<?php

/**
 * OpenRegister TermRenderer
 *
 * Renders an object's property value as typed RDF terms.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql;

/**
 * Turns a property value into the RDF terms a SPARQL pattern binds.
 *
 * The datatype follows the JSON Schema type and format of the property:
 * `integer` is xsd:integer, `number` xsd:decimal, `boolean` xsd:boolean,
 * `format: date` xsd:date, `format: date-time` xsd:dateTime, `format: uri`
 * an IRI, a relation the related object's thing IRI, a translatable property
 * one rdf:langString per language, and anything else xsd:string. An array
 * gives one term per element. A nested object gives no term here: the scan
 * reaches it through its skolem IRI (IriResolver).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
 */
final class TermRenderer {

	private const DATATYPE_BY_FORMAT = ['date' => 'date', 'date-time' => 'dateTime'];

	/**
	 * Build the renderer.
	 *
	 * @param IriResolver $iris Makes the thing IRI of a related object.
	 */
	public function __construct(
		private readonly IriResolver $iris,
	) {
	}//end __construct()

	/**
	 * The terms for one property value.
	 *
	 * @param PropertyShape $property The property.
	 * @param mixed         $value    The stored value.
	 *
	 * @return list<RdfTerm> No term for null, an empty value or a nested object.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
	 */
	public function render(PropertyShape $property, mixed $value): array {
		if (in_array($value, [null, '', []], true) === true) {
			return [];
		}

		if (is_array($value) === true) {
			return $this->renderArray(property: $property, value: $value);
		}

		if (is_scalar($value) === false) {
			return [];
		}

		return [$this->scalar(property: $property, value: $value)];
	}//end render()

	/**
	 * One term per element of a list, one langString per language of a translatable property, none for a nested object.
	 *
	 * @param PropertyShape           $property The property.
	 * @param array<array-key, mixed> $value    The stored value.
	 *
	 * @return list<RdfTerm>
	 */
	private function renderArray(PropertyShape $property, array $value): array {
		if (array_is_list($value) === false) {
			return $this->langStrings(property: $property, value: $value);
		}

		$terms = [];
		foreach ($value as $element) {
			array_push($terms, ...$this->render(property: $property->items(), value: $element));
		}

		return $terms;
	}//end renderArray()

	/**
	 * One rdf:langString per language of a translatable value (`{"nl": "...", "en": "..."}`); none for any other object.
	 *
	 * @param PropertyShape           $property The property.
	 * @param array<array-key, mixed> $value    The value keyed by language.
	 *
	 * @return list<RdfTerm>
	 */
	private function langStrings(PropertyShape $property, array $value): array {
		if ($property->isTranslatable() === false) {
			return [];
		}

		$terms = [];
		foreach ($value as $lang => $text) {
			if (self::isLangText(lang: $lang, text: $text) === true) {
				$terms[] = new RdfTerm(value: (string)$text, type: '@' . strtolower((string)$lang));
			}
		}

		return $terms;
	}//end langStrings()

	/**
	 * Whether a language key and its text make a language string.
	 *
	 * @param mixed $lang The key.
	 * @param mixed $text The text.
	 *
	 * @return bool
	 */
	private static function isLangText(mixed $lang, mixed $text): bool {
		return is_string($lang) === true && $lang !== '' && is_scalar($text) === true && (string)$text !== '';
	}//end isLangText()

	/**
	 * The term for one scalar value: a relation, an IRI, a date, or a literal of the property's type.
	 *
	 * @param PropertyShape         $property The property.
	 * @param bool|int|float|string $value    The scalar value.
	 *
	 * @return RdfTerm
	 */
	private function scalar(PropertyShape $property, bool|int|float|string $value): RdfTerm {
		if ($property->isRelation() === true) {
			return $this->relation(property: $property, value: (string)$value);
		}

		$term = self::formatTerm(format: $property->get(key: 'format'), value: (string)$value);

		return ($term ?? self::literal(type: $property->get(key: 'type'), value: $value));
	}//end scalar()

	/**
	 * The term a property's `format` decides: an IRI, or a typed literal; null when the format decides nothing.
	 *
	 * @param mixed  $format The property's `format`.
	 * @param string $value  The scalar value.
	 *
	 * @return RdfTerm|null
	 */
	private static function formatTerm(mixed $format, string $value): ?RdfTerm {
		if (self::isIriValue(format: $format, value: $value) === true) {
			return new RdfTerm(value: $value, type: RdfTerm::IRI);
		}

		if (is_string($format) === true && isset(self::DATATYPE_BY_FORMAT[$format]) === true) {
			return self::typed(lexical: $value, xsdType: self::DATATYPE_BY_FORMAT[$format]);
		}

		return null;
	}//end formatTerm()

	/**
	 * Whether a value of a `format: uri` property is an absolute IRI, so it renders as an IRI term.
	 *
	 * @param mixed  $format The JSON Schema format.
	 * @param string $value  The value.
	 *
	 * @return bool
	 */
	private static function isIriValue(mixed $format, string $value): bool {
		return in_array($format, ['uri', 'uri-reference'], true) === true && self::isAbsoluteIri(value: $value) === true;
	}//end isIriValue()

	/**
	 * A literal typed from the JSON Schema `type`.
	 *
	 * @param mixed                 $type  The JSON Schema type.
	 * @param bool|int|float|string $value The value.
	 *
	 * @return RdfTerm
	 */
	private static function literal(mixed $type, bool|int|float|string $value): RdfTerm {
		return match ($type) {
			'integer' => self::typed(lexical: (string)(int)$value, xsdType: 'integer'),
			'number' => self::typed(lexical: self::decimal(value: $value), xsdType: 'decimal'),
			'boolean' => self::typed(lexical: self::boolean(value: $value), xsdType: 'boolean'),
			default => self::typed(lexical: self::lexical(value: $value), xsdType: 'string'),
		};
	}//end literal()

	/**
	 * A relation value as the related thing: an absolute IRI stays itself, a uuid becomes the thing IRI of its object.
	 *
	 * A uuid whose register and schema are unknown stays a plain string, so no IRI is guessed.
	 *
	 * @param PropertyShape $property The relation property.
	 * @param string        $value    The stored relation value.
	 *
	 * @return RdfTerm
	 */
	private function relation(PropertyShape $property, string $value): RdfTerm {
		if (self::isAbsoluteIri(value: $value) === true) {
			return new RdfTerm(value: $value, type: RdfTerm::IRI);
		}

		if ($property->relationTarget === null) {
			return self::typed(lexical: $value, xsdType: 'string');
		}

		$iri = $this->iris->thingIri(object: new ObjectRef(table: $property->relationTarget, uuid: $value));
		return new RdfTerm(value: $iri, type: RdfTerm::IRI);
	}//end relation()

	/**
	 * A literal typed with an XML Schema datatype, named by its local name (`integer`, `date`, ...).
	 *
	 * @param string $lexical The lexical form.
	 * @param string $xsdType The XML Schema local name.
	 *
	 * @return RdfTerm
	 */
	private static function typed(string $lexical, string $xsdType): RdfTerm {
		return new RdfTerm(value: $lexical, type: RdfTerm::XSD . $xsdType);
	}//end typed()

	/**
	 * Whether a value is an absolute IRI with a scheme (`https:`, `urn:` ...).
	 *
	 * @param string $value The value.
	 *
	 * @return bool
	 */
	private static function isAbsoluteIri(string $value): bool {
		return preg_match('/^[a-z][a-z0-9+.\-]*:\S+$/i', $value) === 1;
	}//end isAbsoluteIri()

	/**
	 * The xsd:decimal lexical form of a number: no exponent, no trailing zeros.
	 *
	 * @param bool|int|float|string $value The value.
	 *
	 * @return string
	 */
	private static function decimal(bool|int|float|string $value): string {
		if (is_int($value) === true || (is_string($value) === true && preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $value) === 1)) {
			return (string)$value;
		}

		$fixed = rtrim(rtrim(sprintf('%.15F', (float)$value), '0'), '.');
		if (in_array($fixed, ['', '-0'], true) === true) {
			return '0';
		}

		return $fixed;
	}//end decimal()

	/**
	 * The xsd:boolean lexical form.
	 *
	 * @param bool|int|float|string $value The value.
	 *
	 * @return string
	 */
	private static function boolean(bool|int|float|string $value): string {
		if (filter_var($value, FILTER_VALIDATE_BOOLEAN) === true) {
			return 'true';
		}

		return 'false';
	}//end boolean()

	/**
	 * A scalar as text; a boolean as `true` or `false`.
	 *
	 * @param bool|int|float|string $value The value.
	 *
	 * @return string
	 */
	private static function lexical(bool|int|float|string $value): string {
		if (is_bool($value) === true) {
			return self::boolean(value: $value);
		}

		return (string)$value;
	}//end lexical()
}//end class
