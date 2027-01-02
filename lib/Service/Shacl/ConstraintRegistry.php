<?php

/**
 * OpenRegister ConstraintRegistry
 *
 * The constraint components the engine knows, by component IRI.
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
use OCA\OpenRegister\Service\Shacl\Constraint\ConstraintComponent;
use OCA\OpenRegister\Service\Shacl\Constraint\ShippedConstraints;

/**
 * The table of constraint components: component IRI, parameter IRIs, class.
 *
 * A shape uses a component when it declares the component's first parameter;
 * `declaredBy()` returns those uses with every parameter's values as RDF/PHP
 * terms, which is what CompiledShapes keeps. The table is the contract the
 * test suite checks.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class ConstraintRegistry {

	private const RDF = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';

	/**
	 * The components by IRI.
	 *
	 * @var array<string, ConstraintComponent>
	 */
	private array $components = [];

	/**
	 * Constructor.
	 *
	 * @param array<int, ConstraintComponent>|null $components The components; null for the shipped set.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function __construct(?array $components=null) {
		foreach ($components ?? (new ShippedConstraints())->all() as $component) {
			$this->components[$component->iri()] = $component;
		}
	}//end __construct()

	/**
	 * The component IRIs with their parameter IRIs.
	 *
	 * @return array<string, array<int, string>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function table(): array {
		return array_map(static fn (ConstraintComponent $component): array => $component->parameters(), $this->components);
	}//end table()

	/**
	 * The component with an IRI.
	 *
	 * @param string $iri The component IRI.
	 *
	 * @return ConstraintComponent
	 *
	 * @throws InvalidArgumentException When the engine does not know it.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function component(string $iri): ConstraintComponent {
		if (isset($this->components[$iri]) === false) {
			throw new InvalidArgumentException(message: 'Unknown SHACL constraint component "'.$iri.'".');
		}

		return $this->components[$iri];
	}//end component()

	/**
	 * The components a shape uses, each with its parameter values: one entry per
	 * value of the component's first parameter, so each value is a constraint of
	 * its own, as the recommendation reads it.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $shape  The shape.
	 *
	 * @return array<int, array{0: string, 1: array<string, array<int, array<string, string>>>}>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function declaredBy(Graph $shapes, Resource $shape): array {
		$uses = [];
		foreach ($this->components as $iri => $component) {
			$names      = $component->parameters();
			$parameters = [];
			foreach (array_slice($names, 1) as $parameter) {
				$parameters[$parameter] = $this->terms(shapes: $shapes, values: $shapes->all($shape->getUri(), '<'.$parameter.'>'));
			}

			// Each value of the first parameter is a constraint of its own: two sh:or lists are two disjunctions.
			foreach ($shapes->all($shape->getUri(), '<'.$names[0].'>') as $value) {
				$uses[] = [$iri, array_merge([$names[0] => $this->terms(shapes: $shapes, values: [$value])], $parameters)];
			}
		}

		return $uses;
	}//end declaredBy()

	/**
	 * Parameter values as RDF/PHP terms; an RDF list (sh:in, sh:languageIn)
	 * gives its members, and the empty list rdf:nil gives none.
	 *
	 * @param Graph                        $shapes The shapes graph.
	 * @param array<int, Resource|Literal> $values The parameter's objects.
	 *
	 * @return array<int, array<string, string>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function terms(Graph $shapes, array $values): array {
		$terms = [];
		foreach ($values as $value) {
			$terms = array_merge($terms, $this->termsOf(shapes: $shapes, value: $value));
		}

		return $terms;
	}//end terms()

	/**
	 * The terms one parameter object stands for: itself, an RDF list's members, or none for rdf:nil.
	 *
	 * @param Graph            $shapes The shapes graph.
	 * @param Resource|Literal $value  The parameter object.
	 *
	 * @return array<int, array<string, string>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function termsOf(Graph $shapes, Resource|Literal $value): array {
		if ($value instanceof Literal) {
			return [$value->toRdfPhp()];
		}

		if ($value->getUri() === self::RDF.'nil') {
			return [];
		}

		if ($shapes->get($value->getUri(), '<'.self::RDF.'first>') === null) {
			return [$value->toRdfPhp()];
		}

		return $this->listMembers(shapes: $shapes, head: $value);
	}//end termsOf()

	/**
	 * The members of an RDF list, at most 1,000.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $head   The first cell.
	 *
	 * @return array<int, array<string, string>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function listMembers(Graph $shapes, Resource $head): array {
		$members = [];
		$cell    = $head;
		$cells   = 0;
		while ($cell instanceof Resource && $cell->getUri() !== self::RDF.'nil' && $cells < 1000) {
			$first = $shapes->get($cell->getUri(), '<'.self::RDF.'first>');
			if ($first !== null) {
				$members[] = $first->toRdfPhp();
			}

			$cell = $shapes->get($cell->getUri(), '<'.self::RDF.'rest>');
			$cells++;
		}

		return $members;
	}//end listMembers()
}//end class
