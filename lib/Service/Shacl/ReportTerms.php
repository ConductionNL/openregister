<?php

/**
 * OpenRegister ReportTerms
 *
 * A validation report as RDF: an EasyRdf graph for Turtle, and expanded JSON-LD nodes.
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

/**
 * Writes a report as the W3C vocabulary (REQ-SHV-006): one
 * sh:ValidationReport with sh:conforms and one sh:ValidationResult per
 * listed result, carrying sh:focusNode, sh:resultPath for a property shape,
 * sh:value when there is one, sh:sourceShape, sh:sourceConstraintComponent
 * and sh:resultSeverity. A compiled path is written back as its SHACL path
 * expression.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.6
 */
final class ReportTerms {

	/**
	 * The SHACL namespace.
	 */
	private const SH = 'http://www.w3.org/ns/shacl#';

	/**
	 * The RDF namespace.
	 */
	private const RDF = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';

	/**
	 * The SHACL predicate of each unary path kind.
	 */
	private const UNARY = [
		'inverse'    => 'inversePath',
		'zeroOrMore' => 'zeroOrMorePath',
		'oneOrMore'  => 'oneOrMorePath',
		'zeroOrOne'  => 'zeroOrOnePath',
	];

	/**
	 * The report as an RDF graph.
	 *
	 * @param ShaclReport $report The report.
	 *
	 * @return Graph
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.6
	 */
	public function graph(ShaclReport $report): Graph {
		$graph = new Graph();
		$node  = $graph->newBNode([self::SH.'ValidationReport']);
		$graph->addLiteral($node, self::SH.'conforms', $report->conforms());
		foreach ($report->results() as $result) {
			$graph->addResource($node, self::SH.'result', $this->result(graph: $graph, result: $result));
		}

		return $graph;
	}//end graph()

	/**
	 * One sh:ValidationResult node in the graph.
	 *
	 * @param Graph       $graph  The graph to write into.
	 * @param ShaclResult $result The result.
	 *
	 * @return Resource
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.6
	 */
	private function result(Graph $graph, ShaclResult $result): Resource {
		$entry = $graph->newBNode([self::SH.'ValidationResult']);
		$graph->add($entry, self::SH.'focusNode', $this->term(graph: $graph, term: $result->focusNode));
		$graph->addResource($entry, self::SH.'resultSeverity', $result->severity);
		$graph->addResource($entry, self::SH.'sourceConstraintComponent', $result->component);
		$shape = ['type' => $this->kindOf(id: $result->shape), 'value' => $result->shape];
		$graph->add($entry, self::SH.'sourceShape', $this->term(graph: $graph, term: $shape, space: 'shape'));
		foreach ($this->optionalTerms(graph: $graph, result: $result) as [$predicate, $object]) {
			$graph->add($entry, $predicate, $object);
		}

		return $entry;
	}//end result()

	/**
	 * The result's path, messages and value, as predicate and object pairs, for those it has.
	 *
	 * @param Graph       $graph  The graph to write into.
	 * @param ShaclResult $result The result.
	 *
	 * @return list<array{0: string, 1: Resource|Literal}>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.6
	 */
	private function optionalTerms(Graph $graph, ShaclResult $result): array {
		$terms = [];
		if ($result->path !== null) {
			$terms[] = [self::SH.'resultPath', $this->path(graph: $graph, path: $result->path)];
		}

		foreach ((new ResultMessage())->all(result: $result) as $message) {
			$terms[] = [self::SH.'resultMessage', $this->term(graph: $graph, term: $message)];
		}

		if ($result->value !== null) {
			$terms[] = [self::SH.'value', $this->term(graph: $graph, term: $result->value)];
		}

		return $terms;
	}//end optionalTerms()

	/**
	 * A compiled path as a SHACL path node in the graph.
	 *
	 * @param Graph                $graph The graph to write into.
	 * @param array<string, mixed> $path  The compiled path.
	 *
	 * @return Resource
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.6
	 */
	public function path(Graph $graph, array $path): Resource {
		$kind = (string)array_key_first($path);
		if ($kind === 'predicate') {
			return $graph->resource((string)$path[$kind]);
		}

		if (isset(self::UNARY[$kind]) === true) {
			$node = $graph->newBNode();
			$graph->add($node, self::SH.self::UNARY[$kind], $this->path(graph: $graph, path: $path[$kind]));
			return $node;
		}

		return $this->listPath(graph: $graph, path: $path);
	}//end path()

	/**
	 * A sequence path as an RDF list, or an alternative path as a node naming one.
	 *
	 * @param Graph                $graph The graph to write into.
	 * @param array<string, mixed> $path  The compiled sequence or alternative path.
	 *
	 * @return Resource
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.6
	 */
	private function listPath(Graph $graph, array $path): Resource {
		$kind    = (string)array_key_first($path);
		$members = array_map(fn (array $member): Resource => $this->path(graph: $graph, path: $member), $path[$kind]);
		if ($kind !== 'alternative') {
			return $this->listOf(graph: $graph, members: $members);
		}

		$node = $graph->newBNode();
		$graph->add($node, self::SH.'alternativePath', $this->listOf(graph: $graph, members: $members));
		return $node;
	}//end listPath()

	/**
	 * An RDF list of the members.
	 *
	 * @param Graph          $graph   The graph to write into.
	 * @param list<Resource> $members The members.
	 *
	 * @return Resource
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.6
	 */
	private function listOf(Graph $graph, array $members): Resource {
		$head = $graph->resource(self::RDF.'nil');
		foreach (array_reverse($members) as $member) {
			$cell = $graph->newBNode();
			$graph->add($cell, self::RDF.'first', $member);
			$graph->add($cell, self::RDF.'rest', $head);
			$head = $cell;
		}

		return $head;
	}//end listOf()

	/**
	 * An RDF/PHP term as a node of the graph.
	 *
	 * A blank node keeps its label, prefixed with the graph it came from. The
	 * shapes graph, the data graph and the report graph each number their blank
	 * nodes `_:genid1`, `_:genid2` and so on, so without the prefix a shape, a
	 * focus node and the report node itself could become one node.
	 *
	 * @param Graph                 $graph The graph.
	 * @param array<string, string> $term  The term.
	 * @param string                $space Where the term comes from: `shape` or `data`.
	 *
	 * @return Resource|Literal
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.6
	 */
	private function term(Graph $graph, array $term, string $space='data'): Resource|Literal {
		if (($term['type'] ?? '') === 'literal') {
			return new Literal((string)$term['value'], ($term['lang'] ?? null), ($term['datatype'] ?? null));
		}

		$value = (string)$term['value'];
		if (str_starts_with($value, '_:') === true) {
			$value = '_:'.$space.'_'.substr($value, 2);
		}

		return $graph->resource($value);
	}//end term()

	/**
	 * Whether a shape id is a blank node or an IRI.
	 *
	 * @param string $id The shape id.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.6
	 */
	private function kindOf(string $id): string {
		if (str_starts_with($id, '_:') === true) {
			return 'bnode';
		}

		return 'uri';
	}//end kindOf()
}//end class
