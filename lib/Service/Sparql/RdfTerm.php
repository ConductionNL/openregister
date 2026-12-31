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
 * `type` says what the term is: IRI for an IRI, `@` and a language tag for
 * an rdf:langString, and otherwise the datatype IRI of a literal.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
 */
final class RdfTerm {

	public const IRI = '@id';

	public const XSD = 'http://www.w3.org/2001/XMLSchema#';

	public const RDF_LANG_STRING = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#langString';

	/**
	 * Build a term.
	 *
	 * @param string $value The IRI, or the literal's lexical form.
	 * @param string $type  IRI, `@` and a language tag, or a datatype IRI.
	 */
	public function __construct(
		public readonly string $value,
		public readonly string $type,
	) {
	}//end __construct()

	/**
	 * Whether the term is an IRI.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
	 */
	public function isIri(): bool {
		return $this->type === self::IRI;
	}//end isIri()

	/**
	 * The language tag of an rdf:langString, else null.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
	 */
	public function lang(): ?string {
		if ($this->isIri() === true || str_starts_with($this->type, '@') === false) {
			return null;
		}

		return substr($this->type, 1);
	}//end lang()

	/**
	 * The datatype IRI of a literal (rdf:langString for a language string), else null.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
	 */
	public function datatype(): ?string {
		if ($this->isIri() === true) {
			return null;
		}

		if ($this->lang() !== null) {
			return self::RDF_LANG_STRING;
		}

		return $this->type;
	}//end datatype()

	/**
	 * The term in Turtle notation, with XML Schema datatypes as `xsd:` names: `"1950"^^xsd:integer`, `"huis"@nl`, `<iri>`.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.2
	 */
	public function toTurtle(): string {
		if ($this->isIri() === true) {
			return '<' . $this->value . '>';
		}

		return '"' . addcslashes($this->value, "\\\"\n\r\t") . '"' . $this->literalSuffix();
	}//end toTurtle()

	/**
	 * What follows the quoted value of a literal: its language tag, or its datatype.
	 *
	 * @return string
	 */
	private function literalSuffix(): string {
		if ($this->lang() !== null) {
			return $this->type;
		}

		if (str_starts_with($this->type, self::XSD) === true) {
			return '^^xsd:' . substr($this->type, strlen(self::XSD));
		}

		return '^^<' . $this->type . '>';
	}//end literalSuffix()
}//end class
