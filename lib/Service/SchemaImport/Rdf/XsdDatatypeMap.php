<?php

/**
 * OpenRegister Schema Import — the XSD to JSON Schema datatype table of the RDF path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Rdf;

/**
 * Maps an RDF datatype IRI (sh:datatype, rdfs:range) to a JSON Schema type and format:
 * the XSD table of design.md 6b and schema.org's own datatypes.
 *
 * Anything not in the table, such as xsd:gYear or geo:wktLiteral, becomes a string that
 * keeps its datatype under x-source-datatype: a type is never invented, because an unknown
 * type or format refuses the whole schema (REQ-SIE-004).
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class XsdDatatypeMap {

	/**
	 * The XML Schema namespace.
	 *
	 * @var string
	 */
	public const XSD = 'http://www.w3.org/2001/XMLSchema#';

	/**
	 * The table, by XSD local name (rdf:langString by its full IRI).
	 *
	 * @var array<string, array<string, string>>
	 */
	private const TABLE = [
		'string' => ['type' => 'string'],
		'http://www.w3.org/1999/02/22-rdf-syntax-ns#langString' => ['type' => 'string'],
		'boolean' => ['type' => 'boolean'],
		'integer' => ['type' => 'integer'],
		'int' => ['type' => 'integer'],
		'long' => ['type' => 'integer'],
		'nonNegativeInteger' => ['type' => 'integer'],
		'positiveInteger' => ['type' => 'integer'],
		'decimal' => ['type' => 'number'],
		'float' => ['type' => 'number'],
		'double' => ['type' => 'number'],
		'date' => ['type' => 'string', 'format' => 'date'],
		'dateTime' => ['type' => 'string', 'format' => 'date-time'],
		'time' => ['type' => 'string', 'format' => 'time'],
		'duration' => ['type' => 'string', 'format' => 'duration'],
		'anyURI' => ['type' => 'string', 'format' => 'uri'],
	];

	/**
	 * schema.org's own datatypes (typed schema:DataType in the vocabulary), by local name: the
	 * table SchemaOrgImporter applies, so a schema.org import over the RDF path maps the same.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const SCHEMA_ORG = [
		'Text' => ['type' => 'string'],
		'PronounceableText' => ['type' => 'string'],
		'CssSelectorType' => ['type' => 'string'],
		'XPathType' => ['type' => 'string'],
		'Number' => ['type' => 'number'],
		'Float' => ['type' => 'number'],
		'Integer' => ['type' => 'integer'],
		'Boolean' => ['type' => 'boolean'],
		'Date' => ['type' => 'string', 'format' => 'date'],
		'DateTime' => ['type' => 'string', 'format' => 'date-time'],
		'Time' => ['type' => 'string', 'format' => 'time'],
		'URL' => ['type' => 'string', 'format' => 'uri'],
	];

	/**
	 * The schema.org namespace, in both schemes.
	 *
	 * @var string
	 */
	private const SCHEMA_ORG_PATTERN = '~^https?://schema\.org/([A-Za-z]+)$~';

	/**
	 * The JSON Schema fragment for a datatype.
	 *
	 * @param string $datatype The datatype IRI.
	 *
	 * @return array<string, string> type, and format or x-source-datatype when there is one.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function map(string $datatype): array {
		if (preg_match(self::SCHEMA_ORG_PATTERN, $datatype, $match) === 1 && isset(self::SCHEMA_ORG[$match[1]]) === true) {
			return self::SCHEMA_ORG[$match[1]];
		}

		$key = $datatype;
		if (str_starts_with($datatype, self::XSD) === true) {
			$key = substr($datatype, strlen(self::XSD));
		}

		return self::TABLE[$key] ?? ['type' => 'string', 'x-source-datatype' => $datatype];
	}//end map()

	/**
	 * Whether the table knows a datatype (an unknown one maps to a string with x-source-datatype).
	 *
	 * @param string $datatype The datatype IRI.
	 *
	 * @return bool True when the table has a row for it.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function knows(string $datatype): bool {
		return isset($this->map(datatype: $datatype)['x-source-datatype']) === false;
	}//end knows()

}//end class
