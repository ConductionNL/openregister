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

use RuntimeException;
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
	 * @param PropertyShape       $property The property, or a list's item shape.
	 * @param array<string,mixed> $term     The parser's term (`type`, `value`, `lang`, `datatype`).
	 * @param string              $subject  The subject IRI, for the refusal detail.
	 *
	 * @return mixed
	 *
	 * @throws UpdateRefusal datatype_mismatch when the term does not fit.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function convert(PropertyShape $property, array $term, string $subject): mixed {
		$value = (string)($term['value'] ?? '');
		if (($term['type'] ?? '') === 'iri') {
			return $this->iriValue(property: $property, iri: $value, subject: $subject);
		}

		if (($term['type'] ?? '') !== 'literal' || $property->isRelation() === true) {
			throw self::mismatch(subject: $subject, value: $value);
		}

		if (isset($term['lang']) === true) {
			if ($property->isTranslatable() === false) {
				throw self::mismatch(subject: $subject, value: $value);
			}

			return [(string)$term['lang'] => $value];
		}

		$converted = self::literalValue(type: $property->get(key: 'type'), format: $property->get(key: 'format'), lexical: $value);
		if ($converted === null) {
			throw self::mismatch(subject: $subject, value: $value);
		}

		return $converted;
	}//end convert()

	/**
	 * The value of an IRI term: a relation's uuid, or a `format: uri` string.
	 *
	 * @param PropertyShape $property The property.
	 * @param string        $iri      The IRI.
	 * @param string        $subject  The subject IRI.
	 *
	 * @return string
	 */
	private function iriValue(PropertyShape $property, string $iri, string $subject): string {
		if ($property->isRelation() === true) {
			$target = $this->iris->resolveObject(iri: $iri);
			if ($target === null || $target->isSkolem() === true) {
				throw self::mismatch(subject: $subject, value: $iri);
			}

			return $target->object->uuid;
		}

		if (in_array($property->get(key: 'format'), ['uri', 'uri-reference'], true) === true) {
			return $iri;
		}

		throw self::mismatch(subject: $subject, value: $iri);
	}//end iriValue()

	/**
	 * A literal's lexical form as the property's JSON type.
	 *
	 * @param mixed  $type    The JSON Schema type.
	 * @param mixed  $format  The JSON Schema format.
	 * @param string $lexical The lexical form.
	 *
	 * @return bool|int|float|string|null Null when it does not convert.
	 */
	private static function literalValue(mixed $type, mixed $format, string $lexical): bool|int|float|string|null {
		if ($type === 'integer') {
			return self::matchedOrNull(pattern: '/^[+-]?\d+$/', lexical: $lexical, value: (int) $lexical);
		}

		if ($type === 'number') {
			if (is_numeric($lexical) === false) {
				return null;
			}

			if (preg_match('/^[+-]?\d+$/', $lexical) === 1) {
				return (int) $lexical;
			}

			return (float) $lexical;
		}

		if ($type === 'boolean') {
			return match ($lexical) {
				'true', '1' => true,
				'false', '0' => false,
				default => null,
			};
		}

		if ($format === 'date') {
			return self::matchedOrNull(pattern: self::DATE, lexical: $lexical, value: $lexical);
		}

		if ($format === 'date-time') {
			return self::matchedOrNull(pattern: self::DATE_TIME, lexical: $lexical, value: $lexical);
		}

		if (in_array($type, ['object', 'array'], true) === true) {
			return null;
		}

		return $lexical;
	}//end literalValue()

	/**
	 * The value when the lexical form matches the pattern, null otherwise.
	 *
	 * @param string          $pattern The regular expression.
	 * @param string          $lexical The lexical form.
	 * @param int|string      $value   The converted value.
	 *
	 * @return int|string|null
	 */
	private static function matchedOrNull(string $pattern, string $lexical, int|string $value): int|string|null {
		if (preg_match($pattern, $lexical) !== 1) {
			return null;
		}

		return $value;
	}//end matchedOrNull()

	/**
	 * The refusal for a term that does not fit.
	 *
	 * @param string $subject The subject IRI.
	 * @param string $value   The term's value.
	 *
	 * @return UpdateRefusal
	 */
	private static function mismatch(string $subject, string $value): UpdateRefusal {
		return new UpdateRefusal(refusal: 'datatype_mismatch', iri: $subject, detail: 'the value "' . $value . '" does not fit the property');
	}//end mismatch()
}//end class
