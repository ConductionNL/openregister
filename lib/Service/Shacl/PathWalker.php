<?php

/**
 * OpenRegister PathWalker
 *
 * Evaluates compiled SHACL property paths over one data graph.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use EasyRdf\Graph;
use EasyRdf\Literal;
use EasyRdf\Resource;
use InvalidArgumentException;

/**
 * Walks compiled paths (see PropertyPath) over a data graph, failing closed at
 * PropertyPath::VISIT_CAP expanded nodes or PropertyPath::VALUE_CAP value
 * nodes (REQ-SHV-015).
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.3
 */
final class PathWalker {

	/**
	 * Nodes expanded in the current evaluation.
	 *
	 * @var integer
	 */
	private int $visits = 0;

	/**
	 * Constructor.
	 *
	 * @param Graph $data The data graph.
	 */
	public function __construct(
		private readonly Graph $data,
	) {
	}//end __construct()

	/**
	 * The distinct value nodes a compiled path reaches from a focus node.
	 *
	 * @param Resource|Literal     $focus The focus node.
	 * @param array<string, mixed> $path  A compiled path.
	 *
	 * @return array<int, Resource|Literal>
	 *
	 * @throws PathLimitExceededException When a cap of REQ-SHV-015 is reached.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function values(Resource|Literal $focus, array $path): array {
		$this->visits = 0;

		return $this->capped(nodes: $this->from(nodes: [$focus], path: $path));
	}//end values()

	/**
	 * The nodes a path reaches from each of a set of nodes.
	 *
	 * @param array<int, Resource|Literal> $nodes The start nodes.
	 * @param array<string, mixed>         $path  A compiled path.
	 *
	 * @return array<int, Resource|Literal> Distinct.
	 *
	 * @throws PathLimitExceededException When a cap is reached.
	 */
	private function from(array $nodes, array $path): array {
		$kind  = (string)array_key_first($path);
		$inner = $path[$kind];

		return match ($kind) {
			'predicate'   => $this->step(nodes: $nodes, property: '<'.$inner.'>'),
			'inversePredicate' => $this->step(nodes: $nodes, property: '^<'.$inner.'>'),
			'inverse'     => $this->from(nodes: $nodes, path: $this->inverted(path: $inner)),
			'sequence'    => $this->sequence(nodes: $nodes, members: $inner),
			'alternative' => $this->alternative(nodes: $nodes, members: $inner),
			'zeroOrOne'   => $this->distinct(nodes: array_merge($nodes, $this->from(nodes: $nodes, path: $inner))),
			'zeroOrMore'  => $this->closure(start: $nodes, path: $inner),
			'oneOrMore'   => $this->closure(start: $this->from(nodes: $nodes, path: $inner), path: $inner),
			default       => throw new InvalidArgumentException(message: 'Unknown compiled path kind "'.$kind.'".'),
		};
	}//end from()

	/**
	 * One predicate step from each node; a literal has no outgoing triples.
	 *
	 * @param array<int, Resource|Literal> $nodes    The start nodes.
	 * @param string                       $property `<iri>`, or `^<iri>` for the inverse.
	 *
	 * @return array<int, Resource|Literal> Distinct.
	 *
	 * @throws PathLimitExceededException When a cap is reached.
	 */
	private function step(array $nodes, string $property): array {
		$reached = [];
		foreach ($nodes as $node) {
			$this->visit();
			if ($node instanceof Resource) {
				$reached = array_merge($reached, $this->data->all($node->getUri(), $property));
			}
		}

		return $this->capped(nodes: $this->distinct(nodes: $reached));
	}//end step()

	/**
	 * A sequence: each member from the nodes the previous one reached.
	 *
	 * @param array<int, Resource|Literal>     $nodes   The start nodes.
	 * @param array<int, array<string, mixed>> $members The member paths.
	 *
	 * @return array<int, Resource|Literal>
	 */
	private function sequence(array $nodes, array $members): array {
		foreach ($members as $member) {
			$nodes = $this->from(nodes: $nodes, path: $member);
		}

		return $nodes;
	}//end sequence()

	/**
	 * An alternative: the union of what each member reaches.
	 *
	 * @param array<int, Resource|Literal>     $nodes   The start nodes.
	 * @param array<int, array<string, mixed>> $members The member paths.
	 *
	 * @return array<int, Resource|Literal>
	 */
	private function alternative(array $nodes, array $members): array {
		$reached = [];
		foreach ($members as $member) {
			$reached = array_merge($reached, $this->from(nodes: $nodes, path: $member));
		}

		return $this->capped(nodes: $this->distinct(nodes: $reached));
	}//end alternative()

	/**
	 * The start nodes and everything a path reaches from them, repeated.
	 *
	 * @param array<int, Resource|Literal> $start The start nodes, included in the result.
	 * @param array<string, mixed>         $path  The repeated path.
	 *
	 * @return array<int, Resource|Literal>
	 *
	 * @throws PathLimitExceededException When a cap is reached.
	 */
	private function closure(array $start, array $path): array {
		$seen     = $this->distinct(nodes: $start);
		$frontier = $seen;
		while ($frontier !== []) {
			$known    = array_flip(array_map(fn ($node): string => $this->key(node: $node), $seen));
			$frontier = array_values(
				array_filter(
					$this->from(nodes: $frontier, path: $path),
					fn ($node): bool => isset($known[$this->key(node: $node)]) === false
				)
			);
			$seen     = $this->capped(nodes: array_merge($seen, $frontier));
		}

		return $seen;
	}//end closure()

	/**
	 * The inverse of a compiled path.
	 *
	 * @param array<string, mixed> $path A compiled path.
	 *
	 * @return array<string, mixed>
	 */
	private function inverted(array $path): array {
		$kind  = (string)array_key_first($path);
		$inner = $path[$kind];

		return match ($kind) {
			'predicate'   => ['inversePredicate' => $inner],
			'inversePredicate' => ['predicate' => $inner],
			'inverse'     => $inner,
			'sequence'    => ['sequence' => array_map(fn (array $member): array => $this->inverted(path: $member), array_reverse($inner))],
			'alternative' => ['alternative' => array_map(fn (array $member): array => $this->inverted(path: $member), $inner)],
			default       => [$kind => $this->inverted(path: $inner)],
		};
	}//end inverted()

	/**
	 * Count one expanded node, failing closed at the visit cap.
	 *
	 * @return void
	 *
	 * @throws PathLimitExceededException At the cap.
	 */
	private function visit(): void {
		$this->visits++;
		if ($this->visits > PropertyPath::VISIT_CAP) {
			throw new PathLimitExceededException(limit: 'path visits', cap: PropertyPath::VISIT_CAP);
		}
	}//end visit()

	/**
	 * The nodes, failing closed past the value-node cap.
	 *
	 * @param array<int, Resource|Literal> $nodes The nodes.
	 *
	 * @return array<int, Resource|Literal>
	 *
	 * @throws PathLimitExceededException Past the cap.
	 */
	private function capped(array $nodes): array {
		if (count($nodes) > PropertyPath::VALUE_CAP) {
			throw new PathLimitExceededException(limit: 'value nodes per path', cap: PropertyPath::VALUE_CAP);
		}

		return $nodes;
	}//end capped()

	/**
	 * The nodes without repeats, in first-seen order.
	 *
	 * @param array<int, Resource|Literal> $nodes The nodes.
	 *
	 * @return array<int, Resource|Literal>
	 */
	private function distinct(array $nodes): array {
		$kept = [];
		foreach ($nodes as $node) {
			$kept[$this->key(node: $node)] ??= $node;
		}

		return array_values($kept);
	}//end distinct()

	/**
	 * A key that tells RDF terms apart: IRI or blank node, or a literal's
	 * lexical form with its language and datatype.
	 *
	 * @param Resource|Literal $node The term.
	 *
	 * @return string
	 */
	private function key(Resource|Literal $node): string {
		if ($node instanceof Resource) {
			return 'r '.$node->getUri();
		}

		return 'l '.json_encode($node->toRdfPhp());
	}//end key()
}//end class
