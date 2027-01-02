<?php

/**
 * OpenRegister Schema Import — reads the range of an RDF property as a datatype or a class.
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
use EasyRdf\Resource;

/**
 * The range of a property (rdfs:range and schema:rangeIncludes) as a JSON Schema fragment
 * or a class IRI. Several datatypes that disagree, or datatypes mixed with classes, become
 * text with a warning (no type unions, REQ-SIE-004); several classes take the first.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfRangeType {

	/**
	 * Namespaces (and rdfs:Literal) whose terms are datatypes even when the document does not type them.
	 *
	 * @var array<int, string>
	 */
	private const DATATYPE_NAMESPACES = [
		XsdDatatypeMap::XSD,
		'http://www.w3.org/1999/02/22-rdf-syntax-ns#',
		'http://www.opengis.net/ont/geosparql#',
		'http://www.w3.org/2000/01/rdf-schema#Literal',
	];

	/**
	 * Constructor.
	 *
	 * @param XsdDatatypeMap $datatypes The XSD table.
	 */
	public function __construct(
		private readonly XsdDatatypeMap $datatypes=new XsdDatatypeMap(),
	) {
	}//end __construct()

	/**
	 * The type of a property.
	 *
	 * @param Resource $property The property.
	 *
	 * @return array{class: string|null, schema: array<string, string>, warnings: array<int, string>} The class IRI or the schema fragment.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function of(Resource $property): array {
		if ($this->hasBlankRange(property: $property) === true) {
			return $this->text(warning: 'The range is a blank node (for example an owl:unionOf); imported as text.');
		}

		[$classes, $datatypes] = $this->ranges(property: $property);
		if ($classes !== [] && $datatypes !== []) {
			return $this->text(warning: 'The range mixes datatypes and classes; imported as text.');
		}

		if ($classes !== []) {
			return $this->classRange(property: $property, classes: $classes);
		}

		return $this->datatype(datatypes: $datatypes);
	}//end of()

	/**
	 * A class range: a string with enum for a schema.org enumeration, else the first class.
	 *
	 * @param Resource           $property The property.
	 * @param array<int, string> $classes  The class IRIs, sorted.
	 *
	 * @return array{class: string|null, schema: array<string, mixed>, warnings: array<int, string>} The type.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
	 */
	private function classRange(Resource $property, array $classes): array {
		$members = (new RdfEnumeration())->members(class: $property->getGraph()->resource($classes[0]));
		if ($members === []) {
			return $this->text(warning: 'The range is an enumeration but its members were not found; imported as text.');
		}

		if (count($classes) === 1 && $members !== null) {
			return ['class' => null, 'schema' => ['type' => 'string', 'enum' => $members], 'warnings' => []];
		}

		return ['class' => $classes[0], 'schema' => [], 'warnings' => $this->firstClassWarning(classes: $classes)];
	}//end classRange()

	/**
	 * Whether any range of the property is a blank node.
	 *
	 * @param Resource $property The property.
	 *
	 * @return bool True when a range is a blank node.
	 */
	private function hasBlankRange(Resource $property): bool {
		foreach (['rdfs:range', '<http://schema.org/rangeIncludes>', '<https://schema.org/rangeIncludes>'] as $predicate) {
			foreach ($property->allResources($predicate) as $range) {
				if ($range->isBNode() === true) {
					return true;
				}
			}
		}

		return false;
	}//end hasBlankRange()

	/**
	 * The range IRIs, split into classes and datatypes, each sorted.
	 *
	 * @param Resource $property The property.
	 *
	 * @return array{0: array<int, string>, 1: array<int, string>} Classes, datatypes.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function ranges(Resource $property): array {
		$split = [[], []];
		foreach (['rdfs:range', '<http://schema.org/rangeIncludes>', '<https://schema.org/rangeIncludes>'] as $predicate) {
			foreach ($property->allResources($predicate) as $range) {
				$split[(int) $this->isDatatype(range: $range)][] = (string) $range->getUri();
			}
		}

		return [$this->unique(iris: $split[0]), $this->unique(iris: $split[1])];
	}//end ranges()

	/**
	 * Whether a range is a datatype rather than a class: a datatype namespace, a row of the table,
	 * or a subject typed rdfs:Datatype or schema:DataType.
	 *
	 * @param Resource $range The range.
	 *
	 * @return bool True for a datatype.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function isDatatype(Resource $range): bool {
		$iri = (string) $range->getUri();
		foreach (self::DATATYPE_NAMESPACES as $namespace) {
			if (str_starts_with($iri, $namespace) === true) {
				return true;
			}
		}

		return $this->datatypes->knows(datatype: $iri) === true || $this->isTypedDatatype(range: $range) === true;
	}//end isDatatype()

	/**
	 * Whether the document types a range as rdfs:Datatype or schema:DataType.
	 *
	 * @param Resource $range The range.
	 *
	 * @return bool True for a datatype.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function isTypedDatatype(Resource $range): bool {
		foreach (['rdfs:Datatype', 'http://schema.org/DataType', 'https://schema.org/DataType'] as $type) {
			if ($range->isA($type) === true) {
				return true;
			}
		}

		return false;
	}//end isTypedDatatype()

	/**
	 * The schema of the datatype ranges: text without a range, text with a warning when they disagree.
	 *
	 * @param array<int, string> $datatypes The datatype IRIs.
	 *
	 * @return array{class: null, schema: array<string, string>, warnings: array<int, string>} The type.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function datatype(array $datatypes): array {
		$schemas = array_values(array_unique(array_map(fn (string $iri): string => serialize($this->datatypes->map(datatype: $iri)), $datatypes)));
		if ($schemas === []) {
			return ['class' => null, 'schema' => ['type' => 'string'], 'warnings' => []];
		}

		if (count($schemas) > 1) {
			return $this->text(warning: 'The range names several datatypes; imported as text.');
		}

		return ['class' => null, 'schema' => $this->datatypes->map(datatype: $datatypes[0]), 'warnings' => []];
	}//end datatype()

	/**
	 * A text property with one warning.
	 *
	 * @param string $warning The warning.
	 *
	 * @return array{class: null, schema: array<string, string>, warnings: array<int, string>} The type.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function text(string $warning): array {
		return ['class' => null, 'schema' => ['type' => 'string'], 'warnings' => [$warning]];
	}//end text()

	/**
	 * The warning when several classes are in range, else none.
	 *
	 * @param array<int, string> $classes The class IRIs, sorted.
	 *
	 * @return array<int, string> The warnings.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function firstClassWarning(array $classes): array {
		if (count($classes) < 2) {
			return [];
		}

		return ['The range names several classes; the first, '.$classes[0].', is used.'];
	}//end firstClassWarning()

	/**
	 * Distinct IRIs, sorted.
	 *
	 * @param array<int, string> $iris The IRIs.
	 *
	 * @return array<int, string> The distinct IRIs.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function unique(array $iris): array {
		$iris = array_values(array_unique($iris));
		sort($iris);
		return $iris;
	}//end unique()

}//end class
