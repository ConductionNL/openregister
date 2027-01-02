<?php

/**
 * OpenRegister PropertyPath
 *
 * Compiles a SHACL property path from the shapes graph and evaluates it over
 * a data graph.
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
 * SHACL property paths (section 2.3.1 of the recommendation).
 *
 * A compiled path is a plain array, so it can sit in CompiledShapes and the
 * distributed cache: `['predicate' => iri]`, `['inverse' => path]`,
 * `['sequence' => [path, ...]]`, `['alternative' => [path, ...]]`,
 * `['zeroOrMore' => path]`, `['oneOrMore' => path]`, `['zeroOrOne' => path]`.
 *
 * Evaluation returns the distinct value nodes in the order they are first
 * reached. It keeps a visited set for the repeating paths and counts every
 * node it expands; past 10,000 visits or 2,000 value nodes it throws
 * PathLimitExceededException (REQ-SHV-015), so a cyclic graph cannot keep it
 * busy.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.3
 */
final class PropertyPath {

	/**
	 * Value nodes one path may reach (REQ-SHV-015).
	 */
	public const VALUE_CAP = 2000;

	/**
	 * Nodes one evaluation may expand (REQ-SHV-015).
	 */
	public const VISIT_CAP = 10000;

	/**
	 * How deep a path may nest in the shapes graph.
	 */
	private const NESTING_CAP = 32;

	private const SH = 'http://www.w3.org/ns/shacl#';

	private const RDF = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';

	/**
	 * The repeating path kinds and the SHACL predicate of each.
	 */
	private const UNARY = [
		'inverse'    => 'inversePath',
		'zeroOrMore' => 'zeroOrMorePath',
		'oneOrMore'  => 'oneOrMorePath',
		'zeroOrOne'  => 'zeroOrOnePath',
	];

	/**
	 * Nodes expanded in the current evaluation.
	 *
	 * @var integer
	 */
	private int $visits = 0;

	/**
	 * Compile the path that a shapes graph declares at a node.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $node   The object of `sh:path`.
	 * @param int      $depth  The nesting so far.
	 *
	 * @return array<string, mixed> The compiled path.
	 *
	 * @throws InvalidArgumentException When the node is not a well-formed path.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function compile(Graph $shapes, Resource $node, int $depth=0): array {
		$this->guardDepth(depth: $depth);

		if ($node->isBNode() === false) {
			return ['predicate' => $node->getUri()];
		}

		return $this->compileBlank(shapes: $shapes, node: $node, depth: $depth);
	}//end compile()

	/**
	 * Compile a blank node: a sequence list, a unary path, or an alternative path.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $node   The blank node.
	 * @param int      $depth  The nesting so far.
	 *
	 * @return array<string, mixed> The compiled path.
	 *
	 * @throws InvalidArgumentException When the node is not a well-formed path.
	 */
	private function compileBlank(Graph $shapes, Resource $node, int $depth): array {
		// A node that is a list is a sequence, even when it also carries a
		// path predicate, as the W3C suite's path-strange tests expect.
		if ($shapes->get($node->getUri(), '<'.self::RDF.'first>') !== null) {
			return ['sequence' => $this->compileList(shapes: $shapes, head: $node, depth: $depth + 1)];
		}

		$unary = $this->compileUnary(shapes: $shapes, node: $node, depth: $depth);
		if ($unary !== null) {
			return $unary;
		}

		$alternatives = $shapes->get($node->getUri(), '<'.self::SH.'alternativePath>');
		if ($alternatives instanceof Resource) {
			return ['alternative' => $this->compileList(shapes: $shapes, head: $alternatives, depth: $depth + 1)];
		}

		return ['sequence' => $this->compileList(shapes: $shapes, head: $node, depth: $depth + 1)];
	}//end compileBlank()

	/**
	 * Refuse a path nested deeper than the cap.
	 *
	 * @param int $depth The nesting so far.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the path nests too deep.
	 */
	private function guardDepth(int $depth): void {
		if ($depth > self::NESTING_CAP) {
			throw new InvalidArgumentException(message: 'A property path nests deeper than '.self::NESTING_CAP.' levels.');
		}
	}//end guardDepth()

	/**
	 * Compile a blank node that names a unary path (inverse, zero or more, one or more, zero or one), or null when it names none.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $node   The blank node.
	 * @param int      $depth  The nesting so far.
	 *
	 * @return array<string, mixed>|null The compiled path.
	 *
	 * @throws InvalidArgumentException When the inner node is not a well-formed path.
	 */
	private function compileUnary(Graph $shapes, Resource $node, int $depth): ?array {
		foreach (self::UNARY as $kind => $predicate) {
			$inner = $shapes->get($node->getUri(), '<'.self::SH.$predicate.'>');
			if ($inner instanceof Resource) {
				return [$kind => $this->compile(shapes: $shapes, node: $inner, depth: $depth + 1)];
			}
		}

		return null;
	}//end compileUnary()

	/**
	 * Compile the members of an RDF list of paths; a path list has two or more.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $head   The list's first cell.
	 * @param int      $depth  The nesting so far.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When the node is not a list of two to NESTING_CAP paths ending in
	 *                                  rdf:nil, or the list is cyclic: never a path cut short.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-evaluation-limits-fail-closed-req-shv-015
	 */
	private function compileList(Graph $shapes, Resource $head, int $depth): array {
		$members = [];
		foreach ($this->listMembers(shapes: $shapes, head: $head) as $first) {
			if ($first instanceof Resource === false) {
				throw new InvalidArgumentException(message: 'A property path is neither an IRI, a known path node nor a list of paths.');
			}

			$members[] = $this->compile(shapes: $shapes, node: $first, depth: $depth);
		}

		if (count($members) < 2) {
			throw new InvalidArgumentException(message: 'A sequence or alternative path needs at least two members.');
		}

		return $members;
	}//end compileList()

	/**
	 * The `rdf:first` of every cell of an RDF list, read to its `rdf:nil`.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $head   The list's first cell.
	 *
	 * @return array<int, mixed>
	 *
	 * @throws InvalidArgumentException When the list is cyclic, longer than NESTING_CAP or does not end in rdf:nil.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-evaluation-limits-fail-closed-req-shv-015
	 */
	private function listMembers(Graph $shapes, Resource $head): array {
		$firsts = [];
		$seen   = [];
		$cell   = $head;
		while ($cell instanceof Resource && $cell->getUri() !== self::RDF.'nil') {
			$this->guardCell(seen: $seen, uri: $cell->getUri());
			$seen[$cell->getUri()] = true;
			$firsts[] = $shapes->get($cell->getUri(), '<'.self::RDF.'first>');
			$cell      = $shapes->get($cell->getUri(), '<'.self::RDF.'rest>');
		}

		if ($cell instanceof Resource === false) {
			throw new InvalidArgumentException(message: 'A property path list does not end in rdf:nil.');
		}

		return $firsts;
	}//end listMembers()

	/**
	 * Refuse a list cell that was seen before or lies past the cap.
	 *
	 * @param array<string, true> $seen The cells read so far.
	 * @param string              $uri  The next cell.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the list is cyclic or longer than NESTING_CAP.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-evaluation-limits-fail-closed-req-shv-015
	 */
	private function guardCell(array $seen, string $uri): void {
		if (isset($seen[$uri]) === true) {
			throw new InvalidArgumentException(message: 'A property path list is cyclic.');
		}

		if (count($seen) >= self::NESTING_CAP) {
			throw new InvalidArgumentException(message: 'A property path list has more than '.self::NESTING_CAP.' members.');
		}
	}//end guardCell()

	/**
	 * The distinct value nodes a compiled path reaches from a focus node.
	 *
	 * @param Graph                $data  The data graph.
	 * @param Resource|Literal     $focus The focus node.
	 * @param array<string, mixed> $path  A compiled path.
	 *
	 * @return array<int, Resource|Literal>
	 *
	 * @throws PathLimitExceededException When a cap of REQ-SHV-015 is reached.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function values(Graph $data, Resource|Literal $focus, array $path): array {
		$this->visits = 0;

		return $this->capped(nodes: $this->from(data: $data, nodes: [$focus], path: $path));
	}//end values()

	/**
	 * The nodes a path reaches from each of a set of nodes.
	 *
	 * @param Graph                        $data  The data graph.
	 * @param array<int, Resource|Literal> $nodes The start nodes.
	 * @param array<string, mixed>         $path  A compiled path.
	 *
	 * @return array<int, Resource|Literal> Distinct.
	 *
	 * @throws PathLimitExceededException When a cap is reached.
	 */
	private function from(Graph $data, array $nodes, array $path): array {
		$kind  = (string)array_key_first($path);
		$inner = $path[$kind];

		return match ($kind) {
			'predicate'   => $this->step(data: $data, nodes: $nodes, property: '<'.$inner.'>'),
			'inversePredicate' => $this->step(data: $data, nodes: $nodes, property: '^<'.$inner.'>'),
			'inverse'     => $this->from(data: $data, nodes: $nodes, path: $this->inverted(path: $inner)),
			'sequence'    => $this->sequence(data: $data, nodes: $nodes, members: $inner),
			'alternative' => $this->alternative(data: $data, nodes: $nodes, members: $inner),
			'zeroOrOne'   => $this->distinct(nodes: array_merge($nodes, $this->from(data: $data, nodes: $nodes, path: $inner))),
			'zeroOrMore'  => $this->closure(data: $data, start: $nodes, path: $inner),
			'oneOrMore'   => $this->closure(data: $data, start: $this->from(data: $data, nodes: $nodes, path: $inner), path: $inner),
			default       => throw new InvalidArgumentException(message: 'Unknown compiled path kind "'.$kind.'".'),
		};
	}//end from()

	/**
	 * One predicate step from each node; a literal has no outgoing triples.
	 *
	 * @param Graph                        $data     The data graph.
	 * @param array<int, Resource|Literal> $nodes    The start nodes.
	 * @param string                       $property `<iri>`, or `^<iri>` for the inverse.
	 *
	 * @return array<int, Resource|Literal> Distinct.
	 *
	 * @throws PathLimitExceededException When a cap is reached.
	 */
	private function step(Graph $data, array $nodes, string $property): array {
		$reached = [];
		foreach ($nodes as $node) {
			$this->visit();
			if ($node instanceof Resource) {
				$reached = array_merge($reached, $data->all($node->getUri(), $property));
			}
		}

		return $this->capped(nodes: $this->distinct(nodes: $reached));
	}//end step()

	/**
	 * A sequence: each member from the nodes the previous one reached.
	 *
	 * @param Graph                            $data    The data graph.
	 * @param array<int, Resource|Literal>     $nodes   The start nodes.
	 * @param array<int, array<string, mixed>> $members The member paths.
	 *
	 * @return array<int, Resource|Literal>
	 */
	private function sequence(Graph $data, array $nodes, array $members): array {
		foreach ($members as $member) {
			$nodes = $this->from(data: $data, nodes: $nodes, path: $member);
		}

		return $nodes;
	}//end sequence()

	/**
	 * An alternative: the union of what each member reaches.
	 *
	 * @param Graph                            $data    The data graph.
	 * @param array<int, Resource|Literal>     $nodes   The start nodes.
	 * @param array<int, array<string, mixed>> $members The member paths.
	 *
	 * @return array<int, Resource|Literal>
	 */
	private function alternative(Graph $data, array $nodes, array $members): array {
		$reached = [];
		foreach ($members as $member) {
			$reached = array_merge($reached, $this->from(data: $data, nodes: $nodes, path: $member));
		}

		return $this->capped(nodes: $this->distinct(nodes: $reached));
	}//end alternative()

	/**
	 * The start nodes and everything a path reaches from them, repeated.
	 *
	 * @param Graph                        $data  The data graph.
	 * @param array<int, Resource|Literal> $start The start nodes, included in the result.
	 * @param array<string, mixed>         $path  The repeated path.
	 *
	 * @return array<int, Resource|Literal>
	 *
	 * @throws PathLimitExceededException When a cap is reached.
	 */
	private function closure(Graph $data, array $start, array $path): array {
		$seen     = $this->distinct(nodes: $start);
		$frontier = $seen;
		while ($frontier !== []) {
			$known    = array_flip(array_map(fn ($node): string => $this->key(node: $node), $seen));
			$frontier = array_values(
				array_filter(
					$this->from(data: $data, nodes: $frontier, path: $path),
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
		if ($this->visits > self::VISIT_CAP) {
			throw new PathLimitExceededException(limit: 'path visits', cap: self::VISIT_CAP);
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
		if (count($nodes) > self::VALUE_CAP) {
			throw new PathLimitExceededException(limit: 'value nodes per path', cap: self::VALUE_CAP);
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
