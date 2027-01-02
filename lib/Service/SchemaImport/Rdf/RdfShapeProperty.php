<?php

/**
 * OpenRegister Schema Import — maps one SHACL property shape to a property or a reference.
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
 * One `sh:property` of a node shape, per design.md 6b: `sh:path` names it, `sh:datatype`
 * types it through the XSD table, `sh:class` or `sh:node` make it a reference,
 * `sh:minCount` >= 1 makes it required, `sh:maxCount` absent or above 1 makes it an array,
 * and `sh:in`, `sh:pattern`, `sh:maxLength`, `sh:minLength` become constraints.
 * `sh:or` takes its first member with a warning (no type unions).
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class RdfShapeProperty {

	/**
	 * The SHACL namespace.
	 *
	 * @var string
	 */
	public const SH = 'http://www.w3.org/ns/shacl#';

	/**
	 * Literal constraints and the JSON Schema keyword each becomes.
	 *
	 * @var array<string, string>
	 */
	private const CONSTRAINTS = ['pattern' => 'pattern', 'maxLength' => 'maxLength', 'minLength' => 'minLength'];

	/**
	 * How many nested sh:or first members are followed before the shape is typed as text.
	 * A fetched document can make an sh:or list point back at its own shape.
	 *
	 * @var integer
	 */
	private const MAX_OR_DEPTH = 10;

	/**
	 * Constructor.
	 *
	 * @param XsdDatatypeMap $datatypes The XSD table.
	 * @param RdfLabels      $labels    Titles and descriptions in the provider's language order.
	 * @param boolean        $arraysWhenUnbounded Whether a property without sh:maxCount is an array.
	 */
	public function __construct(
		private readonly XsdDatatypeMap $datatypes=new XsdDatatypeMap(),
		private readonly RdfLabels $labels=new RdfLabels(),
		private readonly bool $arraysWhenUnbounded=true,
	) {
	}//end __construct()

	/**
	 * The property, or null when the shape's path is not a plain IRI.
	 *
	 * @param Resource $shape The property shape.
	 *
	 * @return array<string, mixed>|null The mapped property: name, required, array, class (IRI or null), schema, warnings.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function of(Resource $shape): ?array {
		$path = $shape->getResource('<'.self::SH.'path>');
		if ($path === null || $path->isBNode() === true) {
			return null;
		}

		$typed  = $this->type(shape: $shape);
		$many   = $this->isMany(shape: $shape);
		$schema = $typed['schema'] + $this->constraints(shape: $shape) + $this->headings(shape: $shape, path: $path);
		$iri    = (string) $path->getUri();
		$fields = ['name' => (new RdfLocalName())->of(iri: $iri), 'iri' => $iri, 'array' => $many, 'schema' => $this->wrap(schema: $schema, many: $many)];
		return $fields + ['required' => $this->number(shape: $shape, term: 'minCount') >= 1] + $typed;
	}//end of()

	/**
	 * The class a shape points at, or its datatype's schema.
	 *
	 * @param Resource $shape The property shape.
	 * @param int      $depth How many sh:or first members were followed to reach this shape.
	 *
	 * @return array{class: string|null, schema: array<string, string>, warnings: array<int, string>} The type.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function type(Resource $shape, int $depth=0): array {
		$target = $shape->getResource('<'.self::SH.'class>') ?? $shape->getResource('<'.self::SH.'node>');
		if ($target !== null) {
			return ['class' => (string) $target->getUri(), 'schema' => [], 'warnings' => []];
		}

		$alternatives = $this->members(list: $shape->getResource('<'.self::SH.'or>'));
		if ($alternatives !== [] && $alternatives[0] instanceof Resource) {
			if ($depth >= self::MAX_OR_DEPTH) {
				return ['class' => null, 'schema' => ['type' => 'string'], 'warnings' => ['sh:or nests too deep or loops; the property is typed as text.']];
			}

			$first = $this->type(shape: $alternatives[0], depth: $depth + 1);
			return ['warnings' => array_values(array_unique(array_merge(['sh:or offers alternatives; the first is used.'], $first['warnings'])))] + $first;
		}

		return ['class' => null, 'schema' => $this->datatype(shape: $shape), 'warnings' => []];
	}//end type()

	/**
	 * The schema of a shape's sh:datatype (text without one).
	 *
	 * @param Resource $shape The property shape.
	 *
	 * @return array<string, string> The schema fragment.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function datatype(Resource $shape): array {
		$datatype = $shape->getResource('<'.self::SH.'datatype>');
		if ($datatype === null) {
			return ['type' => 'string'];
		}

		return $this->datatypes->map(datatype: (string) $datatype->getUri());
	}//end datatype()

	/**
	 * sh:in, sh:pattern, sh:maxLength and sh:minLength as JSON Schema keywords.
	 *
	 * @param Resource $shape The property shape.
	 *
	 * @return array<string, mixed> The constraints present.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function constraints(Resource $shape): array {
		$found = [];
		foreach (self::CONSTRAINTS as $term => $keyword) {
			$literal = $shape->getLiteral('<'.self::SH.$term.'>');
			if ($literal !== null) {
				$found[$keyword] = $literal->getValue();
			}
		}

		$members = $this->members(list: $shape->getResource('<'.self::SH.'in>'));
		if ($members !== []) {
			$found['enum'] = array_map(fn ($member): string => $this->value(node: $member), $members);
		}

		return $found;
	}//end constraints()

	/**
	 * Title (sh:name, else the path's label) and description of a property shape.
	 *
	 * @param Resource $shape The property shape.
	 * @param Resource $path  The path property.
	 *
	 * @return array<string, string> title and description, each only when present.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function headings(Resource $shape, Resource $path): array {
		return array_filter(
			[
				'title' => $this->labels->title($shape) ?? $this->labels->title($path),
				'description' => $this->labels->description($shape) ?? $this->labels->description($path),
			],
			static fn (?string $value): bool => $value !== null && $value !== ''
		);
	}//end headings()

	/**
	 * Whether the property holds several values: sh:maxCount above 1, or no sh:maxCount while arraysWhenUnbounded is on.
	 *
	 * @param Resource $shape The property shape.
	 *
	 * @return bool True when the property is an array.
	 */
	private function isMany(Resource $shape): bool {
		$max = $this->number(shape: $shape, term: 'maxCount');
		if ($max === null) {
			return $this->arraysWhenUnbounded;
		}

		return $max !== 1;
	}//end isMany()

	/**
	 * An integer constraint (sh:minCount, sh:maxCount), or null when absent.
	 *
	 * @param Resource $shape The property shape.
	 * @param string   $term  The SHACL term.
	 *
	 * @return int|null The value.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function number(Resource $shape, string $term): ?int {
		$literal = $shape->getLiteral('<'.self::SH.$term.'>');
		if ($literal === null) {
			return null;
		}

		return (int) $literal->getValue();
	}//end number()

	/**
	 * The schema as array items when the property is many-valued and not a reference.
	 *
	 * @param array<string, mixed> $schema The single-value schema.
	 * @param bool                 $many   Whether it is many-valued.
	 *
	 * @return array<string, mixed> The schema.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function wrap(array $schema, bool $many): array {
		if ($many === false || isset($schema['type']) === false) {
			return $schema;
		}

		$headings = array_intersect_key($schema, ['title' => true, 'description' => true]);
		return ['type' => 'array', 'items' => array_diff_key($schema, $headings)] + $headings;
	}//end wrap()

	/**
	 * The string value of an sh:in member: a literal's value or a resource's IRI.
	 *
	 * @param mixed $node The member.
	 *
	 * @return string The value.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function value(mixed $node): string {
		if ($node instanceof Literal) {
			return (string) $node->getValue();
		}

		if ($node instanceof Resource) {
			return (string) $node->getUri();
		}

		return (string) $node;
	}//end value()

	/**
	 * The members of an RDF list (rdf:first / rdf:rest), at most 1,000, or none.
	 *
	 * @param Resource|null $list The list head.
	 *
	 * @return array<int, mixed> The members.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function members(?Resource $list): array {
		$members = [];
		for ($left = 1000; $left > 0 && $list !== null && $list->hasProperty('rdf:first') === true; $left--) {
			$members[] = $list->get('rdf:first');
			$list      = $list->getResource('rdf:rest');
		}

		return $members;
	}//end members()

}//end class
