<?php

/**
 * OpenRegister ShapeUnion
 *
 * The served shapes document of a schema: its generated shape unioned with
 * the slices attached to it.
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
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use EasyRdf\Graph;
use EasyRdf\Resource;
use OCA\OpenRegister\Db\Schema;
use Throwable;

/**
 * Both the generated property shapes and the attached ones are served. Where
 * an attached property shape already states a constraint for a path, the
 * generated property shape for that path leaves it out, so the document
 * never carries the same constraint twice for one path (for example two
 * `sh:maxCount` values that could contradict each other).
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class ShapeUnion {
	/**
	 * Predicates that describe a property shape rather than constrain it: never dropped.
	 *
	 * @var array<int, string>
	 */
	private const DESCRIPTIVE = ['path', 'name', 'description', 'order', 'group', 'message'];

	/**
	 * The served document: the generated shape plus every attached slice.
	 *
	 * @param Graph  $generated The schema's generated shape.
	 * @param Schema $schema    The schema whose `configuration.shacl.shapes` holds the slices.
	 *
	 * @return Graph The union.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function serve(Graph $generated, Schema $schema): Graph {
		$union  = new Graph(uri: $generated->getUri());
		$stated = [];
		foreach (self::slices(schema: $schema) as $slice) {
			$sliceGraph = self::parsed(slice: $slice);
			if ($sliceGraph === null) {
				continue;
			}

			$stated = array_merge_recursive($stated, self::statedPerPath(graph: $sliceGraph));
			$union->parse(data: $sliceGraph->serialise(format: 'ntriples'), format: 'ntriples');
		}

		self::dropStated(generated: $generated, stated: $stated);
		$union->parse(data: $generated->serialise(format: 'ntriples'), format: 'ntriples');

		return $union;
	}//end serve()

	/**
	 * A slice parsed on its own, or null when its body does not parse.
	 *
	 * A stored slice that does not parse is left out, so the generated shape
	 * and the other slices are still served instead of an error.
	 *
	 * @param array{body: string, format: string} $slice The slice.
	 *
	 * @return Graph|null
	 */
	private static function parsed(array $slice): ?Graph {
		try {
			return (new SliceGraph())->of(body: $slice['body'], format: $slice['format']);
		} catch (Throwable) {
			return null;
		}
	}//end parsed()

	/**
	 * The attached slices with a body.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return list<array{body: string, format: string}> The slices.
	 */
	private static function slices(Schema $schema): array {
		$shapes = ((($schema->getConfiguration() ?? [])['shacl'] ?? [])['shapes'] ?? []);
		if (is_array($shapes) === false) {
			return [];
		}

		return array_values(array_filter(array_map([self::class, 'slice'], $shapes)));
	}//end slices()

	/**
	 * One attached slice with a body, its format read as Turtle unless it is JSON-LD.
	 *
	 * @param mixed $slice The stored slice.
	 *
	 * @return array{body: string, format: string}|null The slice, or null when it has no body.
	 */
	private static function slice(mixed $slice): ?array {
		if (is_array($slice) === false || is_string($slice['body'] ?? null) === false || trim($slice['body']) === '') {
			return null;
		}

		$format = 'turtle';
		if (($slice['format'] ?? null) === 'jsonld') {
			$format = 'jsonld';
		}

		return ['body' => $slice['body'], 'format' => $format];
	}//end slice()

	/**
	 * The constraint predicates stated per `sh:path` in a graph.
	 *
	 * @param Graph $graph The graph.
	 *
	 * @return array<string, list<string>> Predicate IRIs per path IRI.
	 */
	private static function statedPerPath(Graph $graph): array {
		$stated = [];
		foreach ($graph->resourcesMatching(property: PropertyShapeTerms::SH.'path') as $node) {
			$path = $node->getResource(property: '<'.PropertyShapeTerms::SH.'path'.'>');
			if ($path === null || $path->isBNode() === true) {
				continue;
			}

			$stated[$path->getUri()] = array_values(array_unique(array_merge(($stated[$path->getUri()] ?? []), $node->propertyUris())));
		}

		return $stated;
	}//end statedPerPath()

	/**
	 * Remove from the generated property shapes every constraint a slice states for the same path.
	 *
	 * @param Graph                       $generated The generated shape, changed in place.
	 * @param array<string, list<string>> $stated    Predicate IRIs per path IRI.
	 *
	 * @return void
	 */
	private static function dropStated(Graph $generated, array $stated): void {
		$keep = array_map(static fn (string $local): string => PropertyShapeTerms::SH.$local, self::DESCRIPTIVE);
		foreach ($generated->resourcesMatching(property: PropertyShapeTerms::SH.'path') as $node) {
			$path = $node->getResource(property: '<'.PropertyShapeTerms::SH.'path'.'>');
			if ($path === null || isset($stated[$path->getUri()]) === false) {
				continue;
			}

			foreach (array_diff($stated[$path->getUri()], $keep) as $predicate) {
				self::deleteAll(node: $node, predicate: $predicate);
			}
		}
	}//end dropStated()

	/**
	 * Delete every value of one predicate on a node.
	 *
	 * @param Resource $node      The node.
	 * @param string   $predicate The predicate IRI.
	 *
	 * @return void
	 */
	private static function deleteAll(Resource $node, string $predicate): void {
		$node->delete(property: $predicate);
	}//end deleteAll()
}//end class
