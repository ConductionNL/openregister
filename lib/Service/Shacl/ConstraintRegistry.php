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
use OCA\OpenRegister\Service\Shacl\Constraint\ClassConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\ConstraintComponent;
use OCA\OpenRegister\Service\Shacl\Constraint\DatatypeConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\LanguageInConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\MaxCountConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\MaxLengthConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\MinCountConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\MinLengthConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\NodeKindConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\PatternConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\UniqueLangConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\ValueRangeConstraint;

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
	 */
	public function __construct(?array $components=null) {
		foreach ($components ?? self::shipped() as $component) {
			$this->components[$component->iri()] = $component;
		}
	}//end __construct()

	/**
	 * The components the engine ships.
	 *
	 * @return array<int, ConstraintComponent>
	 */
	private static function shipped(): array {
		return [
			new MinCountConstraint(),
			new MaxCountConstraint(),
			new ClassConstraint(),
			new DatatypeConstraint(),
			new NodeKindConstraint(),
			new ValueRangeConstraint(parameter: 'minExclusive'),
			new ValueRangeConstraint(parameter: 'minInclusive'),
			new ValueRangeConstraint(parameter: 'maxExclusive'),
			new ValueRangeConstraint(parameter: 'maxInclusive'),
			new MinLengthConstraint(),
			new MaxLengthConstraint(),
			new PatternConstraint(),
			new LanguageInConstraint(),
			new UniqueLangConstraint(),
		];
	}//end shipped()

	/**
	 * The component IRIs with their parameter IRIs.
	 *
	 * @return array<string, array<int, string>>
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
	 */
	public function component(string $iri): ConstraintComponent {
		if (isset($this->components[$iri]) === false) {
			throw new InvalidArgumentException(message: 'Unknown SHACL constraint component "'.$iri.'".');
		}

		return $this->components[$iri];
	}//end component()

	/**
	 * The components a shape uses, each with its parameter values.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $shape  The shape.
	 *
	 * @return array<int, array{0: string, 1: array<string, array<int, array<string, string>>>}>
	 */
	public function declaredBy(Graph $shapes, Resource $shape): array {
		$uses = [];
		foreach ($this->components as $iri => $component) {
			$parameters = [];
			foreach ($component->parameters() as $parameter) {
				$parameters[$parameter] = $this->terms(shapes: $shapes, values: $shapes->all($shape, '<'.$parameter.'>'));
			}

			if ($parameters[$component->parameters()[0]] !== []) {
				$uses[] = [$iri, $parameters];
			}
		}

		return $uses;
	}//end declaredBy()

	/**
	 * Parameter values as RDF/PHP terms; an RDF list (sh:in, sh:languageIn)
	 * gives its members.
	 *
	 * @param Graph                        $shapes The shapes graph.
	 * @param array<int, Resource|Literal> $values The parameter's objects.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function terms(Graph $shapes, array $values): array {
		$terms = [];
		foreach ($values as $value) {
			$first = null;
			if ($value instanceof Resource) {
				$first = $shapes->get($value, '<'.self::RDF.'first>');
			}

			if ($first === null) {
				$terms[] = $value->toRdfPhp();
				continue;
			}

			$terms = array_merge($terms, $this->listMembers(shapes: $shapes, head: $value));
		}

		return $terms;
	}//end terms()

	/**
	 * The members of an RDF list, at most 1,000.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $head   The first cell.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function listMembers(Graph $shapes, Resource $head): array {
		$members = [];
		$cell    = $head;
		while ($cell instanceof Resource && $cell->getUri() !== self::RDF.'nil' && count($members) < 1000) {
			$first = $shapes->get($cell, '<'.self::RDF.'first>');
			if ($first !== null) {
				$members[] = $first->toRdfPhp();
			}

			$cell = $shapes->get($cell, '<'.self::RDF.'rest>');
		}

		return $members;
	}//end listMembers()
}//end class
