<?php

/**
 * OpenRegister Schema Import — picks titles and descriptions of RDF resources by predicate and language.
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

use EasyRdf\Literal;
use EasyRdf\Resource;

/**
 * Title and description of a class or property, in the provider's language order.
 *
 * Predicates are tried in the order of design.md 6b; within one predicate the languages
 * are tried in order, then a literal in any language.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfLabels {

	/**
	 * The title predicates, in order (full IRIs: EasyRdf knows no sh: prefix).
	 *
	 * @var array<int, string>
	 */
	private const TITLE = [
		'rdfs:label',
		'<http://www.w3.org/ns/shacl#name>',
		'<http://www.w3.org/2004/02/skos/core#prefLabel>',
		'<http://purl.org/dc/terms/title>',
	];

	/**
	 * The description predicates, in order.
	 *
	 * @var array<int, string>
	 */
	private const DESCRIPTION = [
		'rdfs:comment',
		'<http://www.w3.org/ns/shacl#description>',
		'<http://www.w3.org/2004/02/skos/core#definition>',
		'<http://purl.org/dc/terms/description>',
	];

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $languages The language order (the provider's labelLanguages).
	 */
	public function __construct(
		private readonly array $languages=['nl', 'en'],
	) {
	}//end __construct()

	/**
	 * The title of a resource, or null.
	 *
	 * @param Resource $resource The class or property.
	 *
	 * @return string|null The title.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function title(Resource $resource): ?string {
		return $this->pick(resource: $resource, predicates: self::TITLE);
	}//end title()

	/**
	 * The description of a resource, or null.
	 *
	 * @param Resource $resource The class or property.
	 *
	 * @return string|null The description.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function description(Resource $resource): ?string {
		return $this->pick(resource: $resource, predicates: self::DESCRIPTION);
	}//end description()

	/**
	 * The first literal found over the predicates and the language order.
	 *
	 * @param Resource           $resource   The resource.
	 * @param array<int, string> $predicates The predicates, in order.
	 *
	 * @return string|null The value.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function pick(Resource $resource, array $predicates): ?string {
		foreach ($predicates as $predicate) {
			$value = $this->inLanguageOrder(literals: $resource->allLiterals($predicate));
			if ($value !== null) {
				return $value;
			}
		}

		return null;
	}//end pick()

	/**
	 * The literal in the first language of the order that has one, else the first literal.
	 *
	 * @param array<int, Literal> $literals The literals of one predicate.
	 *
	 * @return string|null The value.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function inLanguageOrder(array $literals): ?string {
		foreach ($this->languages as $language) {
			$match = $this->inLanguage(literals: $literals, language: $language);
			if ($match !== null) {
				return $match;
			}
		}

		if ($literals === []) {
			return null;
		}

		return (string) $literals[0]->getValue();
	}//end inLanguageOrder()

	/**
	 * The first literal in one language, or null.
	 *
	 * @param array<int, Literal> $literals The literals of one predicate.
	 * @param string              $language The language tag.
	 *
	 * @return string|null The value.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function inLanguage(array $literals, string $language): ?string {
		foreach ($literals as $literal) {
			if ($literal->getLang() === $language) {
				return (string) $literal->getValue();
			}
		}

		return null;
	}//end inLanguage()

}//end class
