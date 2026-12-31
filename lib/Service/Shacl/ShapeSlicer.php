<?php

/**
 * ShapeSlicer: the part of a shapes document that applies to one class.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use EasyRdf\Graph;
use EasyRdf\Parser\RdfPhp;
use EasyRdf\RdfNamespace;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;

/**
 * Cuts the slice a schema stores out of a whole shapes document: the shapes
 * that target the schema's class (by `sh:targetClass`, `sh:targetNode`, or an
 * implicit class target), and every shape reachable from them through
 * `sh:property`, `sh:node`, `sh:and`, `sh:or`, `sh:xone`, `sh:not` and
 * `sh:qualifiedValueShape`. A reached subject brings its blank-node structure
 * along (lists, `sh:in`, path expressions), so the slice parses on its own.
 *
 * A GGM shapes file is several MB; the slice of one class is tens of KB, and
 * only the slice is kept in the schema (design 3.2).
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShapeSlicer
{

	/**
	 * How many of the targets found are named in a `shapes_no_target` refusal.
	 */
	private const TARGETS_REPORTED = 20;

	/**
	 * The slice of the shapes graph for one class.
	 *
	 * @param Graph  $shapes   The whole shapes document.
	 * @param string $classIri The schema's class IRI.
	 *
	 * @return array{body: string, shapeCount: int, targetIris: list<string>} The slice as Turtle.
	 *
	 * @throws ShaclConfigurationException `shapes_no_target` when no shape targets the class.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function slice(Graph $shapes, string $classIri): array {
		$triples = new ShapeTriples(triples: $shapes->toRdfPhp());
		$roots   = $triples->rootsFor(classIri: $classIri);
		if ($roots === []) {
			throw new ShaclConfigurationException(
				errorCode: 'shapes_no_target',
				why: [
					'message' => 'No shape in the document targets '.$classIri.'.',
					'detail' => ['classIri' => $classIri, 'targetsFound' => $triples->targetsFound(limit: self::TARGETS_REPORTED)],
				]
			);
		}

		$reached = $triples->reachable(roots: $roots);

		return ['body' => self::turtle(triples: $triples->withStructure(subjects: $reached)), 'shapeCount' => count($reached), 'targetIris' => [$classIri]];
	}//end slice()

	/**
	 * RDF/PHP triples as Turtle, with the `sh:` prefix.
	 *
	 * @param array<string, array<string, list<array<string, string>>>> $triples The triples.
	 *
	 * @return string The Turtle.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EasyRdf keeps its prefixes in a static registry.
	 */
	private static function turtle(array $triples): string {
		// EasyRdf knows no `sh:` prefix; without it the Turtle reads `ns0:property`.
		if (RdfNamespace::get(prefix: 'sh') === null) {
			RdfNamespace::set(prefix: 'sh', long: ShapeTriples::SH);
		}

		$graph = new Graph();
		(new RdfPhp())->parse($graph, $triples, 'php', '');

		return $graph->serialise(format: 'turtle');
	}//end turtle()
}//end class
