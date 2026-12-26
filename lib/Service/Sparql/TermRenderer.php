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
 * The datatype follows the property's JSON Schema type and format: `integer`
 * is xsd:integer, `number` xsd:decimal, `boolean` xsd:boolean, `format: date`
 * xsd:date, `format: date-time` xsd:dateTime, `format: uri` an IRI, a relation
 * the related object's thing IRI, a translatable property one rdf:langString
 * per language, and anything else xsd:string. An array gives one term per
 * element. A nested object gives no term here: the scan reaches it through its
 * skolem IRI (IriResolver).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
 */
final class TermRenderer {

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
	 * @param array<string, mixed>                       $definition     The property's JSON Schema definition.
	 * @param mixed                                      $value          The stored value.
	 * @param array{register: string, schema: string}|null $relationTarget Register and schema of a relation's objects, when known.
	 *
	 * @return list<RdfTerm> No term for null, an empty value or a nested object.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
	 */
	public function render(array $definition, mixed $value, ?array $relationTarget=null): array {
		if ($value === null || $value === '' || $value === []) {
			return [];
		}

		if (is_array($value) === true) {
			return $this->renderArray(definition: $definition, value: $value, relationTarget: $relationTarget);
		}

		if (is_object($value) === true) {
			return [];
		}

		return [$this->scalar(definition: $definition, value: $value, relationTarget: $relationTarget)];
	}//end render()

	/**
	 * The terms for an array value: one langString per language of a translatable
	 * property, one term per element of a list, and none for a nested object.
	 *
	 * @param array<string, mixed>                         $definition     The property's JSON Schema definition.
	 * @param array<array-key, mixed>                      $value          The stored value.
	 * @param array{register: string, schema: string}|null $relationTarget Register and schema of a relation's objects, when known.
	 *
	 * @return list<RdfTerm>
	 */
	private function renderArray(array $definition, array $value, ?array $relationTarget): array {
		if (array_is_list($value) === false) {
			if (($definition['translatable'] ?? false) === true) {
				return $this->langStrings(value: $value);
			}

			return [];
		}

		$items = ($definition['items'] ?? []);
		if (is_array($items) === false) {
			$items = [];
		}

		$terms = [];
		foreach ($value as $element) {
			array_push($terms, ...$this->render(definition: $items, value: $element, relationTarget: $relationTarget));
		}

		return $terms;
	}//end renderArray()

	/**
	 * One rdf:langString per language of a translatable value (`{"nl": "...", "en": "..."}`).
	 *
	 * @param array<array-key, mixed> $value The value keyed by language.
	 *
	 * @return list<RdfTerm>
	 */
	private function langStrings(array $value): array {
		$terms = [];
		foreach ($value as $lang => $text) {
			if (is_string($lang) === false || $lang === '' || is_scalar($text) === false || (string)$text === '') {
				continue;
			}

			$terms[] = new RdfTerm(isIri: false, value: (string)$text, datatype: RdfTerm::RDF_LANG_STRING, lang: strtolower($lang));
		}

		return $terms;
	}//end langStrings()

	/**
	 * The term for one scalar value.
	 *
	 * @param array<string, mixed>                       $definition     The property's JSON Schema definition.
	 * @param bool|int|float|string                      $value          The scalar value.
	 * @param array{register: string, schema: string}|null $relationTarget Register and schema of a relation's objects, when known.
	 *
	 * @return RdfTerm
	 */
	private function scalar(array $definition, bool|int|float|string $value, ?array $relationTarget): RdfTerm {
		$format = ($definition['format'] ?? null);
		if (self::isRelation(definition: $definition) === true) {
			return $this->relation(value: (string)$value, relationTarget: $relationTarget);
		}

		if (($format === 'uri' || $format === 'uri-reference') && self::isAbsoluteIri(value: (string)$value) === true) {
			return new RdfTerm(isIri: true, value: (string)$value);
		}

		if ($format === 'date') {
			return self::typed(lexical: (string)$value, xsdType: 'date');
		}

		if ($format === 'date-time') {
			return self::typed(lexical: (string)$value, xsdType: 'dateTime');
		}

		return match ($definition['type'] ?? null) {
			'integer' => self::typed(lexical: (string)(int)$value, xsdType: 'integer'),
			'number' => self::typed(lexical: self::decimal(value: $value), xsdType: 'decimal'),
			'boolean' => self::typed(lexical: self::boolean(value: $value), xsdType: 'boolean'),
			default => self::typed(lexical: self::lexical(value: $value), xsdType: 'string'),
		};
	}//end scalar()

	/**
	 * A relation value as the related thing: an absolute IRI stays itself, a uuid becomes the thing IRI of its object.
	 *
	 * A uuid whose register and schema are unknown stays a plain string, so no IRI is guessed.
	 *
	 * @param string                                       $value          The stored relation value.
	 * @param array{register: string, schema: string}|null $relationTarget Register and schema of the related objects.
	 *
	 * @return RdfTerm
	 */
	private function relation(string $value, ?array $relationTarget): RdfTerm {
		if (self::isAbsoluteIri(value: $value) === true) {
			return new RdfTerm(isIri: true, value: $value);
		}

		if ($relationTarget !== null) {
			$iri = $this->iris->thingIri(register: $relationTarget['register'], schema: $relationTarget['schema'], uuid: $value);
			return new RdfTerm(isIri: true, value: $iri);
		}

		return self::typed(lexical: $value, xsdType: 'string');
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
		return new RdfTerm(isIri: false, value: $lexical, datatype: RdfTerm::XSD . $xsdType);
	}//end typed()

	/**
	 * Whether a definition is a relation to another object (`$ref` or `objectConfiguration`; an array reaches its items through render()).
	 *
	 * @param array<string, mixed> $definition The property's JSON Schema definition.
	 *
	 * @return bool
	 */
	private static function isRelation(array $definition): bool {
		return isset($definition['$ref']) === true || isset($definition['objectConfiguration']) === true;
	}//end isRelation()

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
		if (is_int($value) === true) {
			return (string)$value;
		}

		if (is_string($value) === true && preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $value) === 1) {
			return $value;
		}

		$fixed = rtrim(rtrim(sprintf('%.15F', (float)$value), '0'), '.');
		if ($fixed === '' || $fixed === '-0') {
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
		$truth = filter_var($value, FILTER_VALIDATE_BOOLEAN);
		if ($truth === true) {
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
