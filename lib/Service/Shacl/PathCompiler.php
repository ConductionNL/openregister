<?php

/**
 * OpenRegister PathCompiler
 *
 * Compiles the SHACL property paths of one shapes graph.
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
use EasyRdf\Resource;
use InvalidArgumentException;

/**
 * Turns the path a shapes graph declares at a node into the plain array form
 * PropertyPath documents.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.3
 */
final class PathCompiler {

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
	 * Constructor.
	 *
	 * @param Graph $shapes The shapes graph.
	 */
	public function __construct(
		private readonly Graph $shapes,
	) {
	}//end __construct()

	/**
	 * Compile the path declared at a node.
	 *
	 * @param Resource $node  The object of `sh:path`.
	 * @param int      $depth The nesting so far.
	 *
	 * @return array<string, mixed> The compiled path.
	 *
	 * @throws InvalidArgumentException When the node is not a well-formed path.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function compile(Resource $node, int $depth=0): array {
		if ($depth > self::NESTING_CAP) {
			throw new InvalidArgumentException(message: 'A property path nests deeper than '.self::NESTING_CAP.' levels.');
		}

		if ($node->isBNode() === false) {
			return ['predicate' => $node->getUri()];
		}

		return $this->blankPath(node: $node, depth: $depth + 1);
	}//end compile()

	/**
	 * Compile a blank path node: a list, a repeating path or an alternative.
	 *
	 * A node that is a list is a sequence, even when it also carries a path
	 * predicate, as the W3C suite's path-strange tests expect.
	 *
	 * @param Resource $node  The blank node.
	 * @param int      $depth The nesting of its members.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the node is not a well-formed path.
	 */
	private function blankPath(Resource $node, int $depth): array {
		if ($this->shapes->get($node->getUri(), '<'.self::RDF.'first>') !== null) {
			return ['sequence' => $this->compileList(head: $node, depth: $depth)];
		}

		return ($this->unaryPath(node: $node, depth: $depth) ?? $this->alternativePath(node: $node, depth: $depth));
	}//end blankPath()

	/**
	 * Compile the repeating or inverse path a node declares, if any.
	 *
	 * @param Resource $node  The blank node.
	 * @param int      $depth The nesting of the inner path.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws InvalidArgumentException When the inner path is not well-formed.
	 */
	private function unaryPath(Resource $node, int $depth): ?array {
		foreach (self::UNARY as $kind => $predicate) {
			$inner = $this->shapes->get($node->getUri(), '<'.self::SH.$predicate.'>');
			if ($inner instanceof Resource) {
				return [$kind => $this->compile(node: $inner, depth: $depth)];
			}
		}

		return null;
	}//end unaryPath()

	/**
	 * Compile an alternative path, or else read the node as a sequence.
	 *
	 * @param Resource $node  The blank node.
	 * @param int      $depth The nesting of the members.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the members are not a list of paths.
	 */
	private function alternativePath(Resource $node, int $depth): array {
		$alternatives = $this->shapes->get($node->getUri(), '<'.self::SH.'alternativePath>');
		if ($alternatives instanceof Resource) {
			return ['alternative' => $this->compileList(head: $alternatives, depth: $depth)];
		}

		return ['sequence' => $this->compileList(head: $node, depth: $depth)];
	}//end alternativePath()

	/**
	 * Compile the members of an RDF list of paths; a path list has two or more.
	 *
	 * @param Resource $head  The list's first cell.
	 * @param int      $depth The nesting so far.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When the node is not a list of two to NESTING_CAP paths ending in
	 *                                  rdf:nil, or the list is cyclic: never a path cut short.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-evaluation-limits-fail-closed-req-shv-015
	 */
	private function compileList(Resource $head, int $depth): array {
		$members = [];
		foreach ($this->listMembers(head: $head) as $first) {
			if ($first instanceof Resource === false) {
				throw new InvalidArgumentException(message: 'A property path is neither an IRI, a known path node nor a list of paths.');
			}

			$members[] = $this->compile(node: $first, depth: $depth);
		}

		if (count($members) < 2) {
			throw new InvalidArgumentException(message: 'A sequence or alternative path needs at least two members.');
		}

		return $members;
	}//end compileList()

	/**
	 * The `rdf:first` of every cell of an RDF list, read to its `rdf:nil`.
	 *
	 * @param Resource $head The list's first cell.
	 *
	 * @return array<int, mixed>
	 *
	 * @throws InvalidArgumentException When the list is cyclic, longer than NESTING_CAP or does not end in rdf:nil.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-evaluation-limits-fail-closed-req-shv-015
	 */
	private function listMembers(Resource $head): array {
		$firsts = [];
		$seen   = [];
		$cell   = $head;
		while ($cell instanceof Resource && $cell->getUri() !== self::RDF.'nil') {
			$this->guardCell(seen: $seen, uri: $cell->getUri());
			$seen[$cell->getUri()] = true;
			$firsts[] = $this->shapes->get($cell->getUri(), '<'.self::RDF.'first>');
			$cell     = $this->shapes->get($cell->getUri(), '<'.self::RDF.'rest>');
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
}//end class
