<?php

/**
 * OpenRegister RdfTerm
 *
 * One RDF term: an IRI, or a literal with its datatype or language.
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
 * One RDF term, as the SPARQL adapter binds it to a variable.
 *
 * An IRI term carries only its value. A literal carries its lexical form and
 * either a datatype IRI or a language tag (then the datatype is rdf:langString).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
 */
final class RdfTerm {

	public const XSD = 'http://www.w3.org/2001/XMLSchema#';

	public const RDF_LANG_STRING = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#langString';

	/**
	 * Build a term. An IRI term carries only its value; a literal carries a
	 * datatype IRI, or a language tag with datatype rdf:langString.
	 *
	 * @param bool        $isIri    Whether the term is an IRI.
	 * @param string      $value    The IRI, or the literal's lexical form.
	 * @param string|null $datatype The literal's datatype IRI.
	 * @param string|null $lang     The literal's language tag, lower case.
	 */
	public function __construct(
		public readonly bool $isIri,
		public readonly string $value,
		public readonly ?string $datatype=null,
		public readonly ?string $lang=null,
	) {
	}//end __construct()

	/**
	 * The term in Turtle notation, with XML Schema datatypes as `xsd:` names: `"1950"^^xsd:integer`, `"huis"@nl`, `<iri>`.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
	 */
	public function toTurtle(): string {
		if ($this->isIri === true) {
			return '<' . $this->value . '>';
		}

		$quoted = '"' . addcslashes($this->value, "\\\"\n\r\t") . '"';
		if ($this->lang !== null) {
			return $quoted . '@' . $this->lang;
		}

		$datatype = (string)$this->datatype;
		if (str_starts_with($datatype, self::XSD) === true) {
			return $quoted . '^^xsd:' . substr($datatype, strlen(self::XSD));
		}

		return $quoted . '^^<' . $datatype . '>';
	}//end toTurtle()
}//end class
