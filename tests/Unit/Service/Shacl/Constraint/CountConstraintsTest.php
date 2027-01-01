<?php

/**
 * Unit test for the sh:minCount and sh:maxCount constraint components.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint;

use EasyRdf\Graph;
use EasyRdf\Literal;
use EasyRdf\Resource;
use OCA\OpenRegister\Service\Shacl\Constraint\ConstraintInput;
use OCA\OpenRegister\Service\Shacl\Constraint\MaxCountConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\MinCountConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\ValueNodes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Both components give one result without a value when the number of value
 * nodes passes their bound, and none otherwise.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
#[CoversClass(MinCountConstraint::class)]
#[CoversClass(MaxCountConstraint::class)]
#[UsesClass(ConstraintInput::class)]
#[UsesClass(ValueNodes::class)]
final class CountConstraintsTest extends TestCase {

	private const SH = 'http://www.w3.org/ns/shacl#';

	/**
	 * Runs a component on a number of value nodes.
	 *
	 * @param MinCountConstraint|MaxCountConstraint $component The component.
	 * @param int                                   $count     How many value nodes.
	 * @param string|null                           $bound     The bound's lexical value, or null for no parameter value.
	 *
	 * @return array<int, Resource|Literal|null>
	 */
	private function resultsOf(MinCountConstraint|MaxCountConstraint $component, int $count, ?string $bound): array {
		$graph  = new Graph();
		$focus  = $graph->resource('http://example.org/focus');
		$values = [];
		for ($i = 0; $i < $count; $i++) {
			$values[] = new Literal('v'.$i);
		}

		$parameters = [];
		if ($bound !== null) {
			$parameters[$component->parameters()[0]] = [['type' => 'literal', 'value' => $bound]];
		}

		$input = new ConstraintInput(data: $graph, nodes: new ValueNodes(focus: $focus, values: $values));

		return $component->validate(input: $input, parameters: $parameters);
	}//end resultsOf()

	/**
	 * Each component names its SHACL component IRI and its one parameter.
	 *
	 * @return void
	 */
	public function testComponentsNameTheirIriAndParameter(): void {
		$min = new MinCountConstraint();
		$max = new MaxCountConstraint();

		$this->assertSame(self::SH.'MinCountConstraintComponent', $min->iri());
		$this->assertSame([self::SH.'minCount'], $min->parameters());
		$this->assertSame(self::SH.'MaxCountConstraintComponent', $max->iri());
		$this->assertSame([self::SH.'maxCount'], $max->parameters());
	}//end testComponentsNameTheirIriAndParameter()

	/**
	 * Value-node counts against a bound, and whether sh:minCount reports.
	 *
	 * @return array<string, array{0: int, 1: string|null, 2: bool}>
	 */
	public static function minCases(): array {
		return [
			'none, bound 1'           => [0, '1', true],
			'one short of bound 3'    => [2, '3', true],
			'exactly the bound'       => [3, '3', false],
			'above the bound'         => [5, '3', false],
			'bound 0 never reports'   => [0, '0', false],
			'no bound reads as 0'     => [0, null, false],
		];
	}//end minCases()

	/**
	 * Fewer value nodes than sh:minCount give one result without a value.
	 *
	 * @param int         $count   How many value nodes.
	 * @param string|null $bound   The bound.
	 * @param bool        $reports Whether a result is expected.
	 *
	 * @return void
	 */
	#[DataProvider('minCases')]
	public function testTooFewValuesBreakMinCount(int $count, ?string $bound, bool $reports): void {
		$results = $this->resultsOf(new MinCountConstraint(), $count, $bound);

		if ($reports === true) {
			$this->assertSame([null], $results);
			return;
		}

		$this->assertSame([], $results);
	}//end testTooFewValuesBreakMinCount()

	/**
	 * Value-node counts against a bound, and whether sh:maxCount reports.
	 *
	 * @return array<string, array{0: int, 1: string|null, 2: bool}>
	 */
	public static function maxCases(): array {
		return [
			'none, bound 1'                => [0, '1', false],
			'exactly the bound'            => [2, '2', false],
			'one over the bound'           => [3, '2', true],
			'bound 0 with one value'       => [1, '0', true],
			'bound 0 with none'            => [0, '0', false],
			'no bound reads as 0'          => [1, null, true],
		];
	}//end maxCases()

	/**
	 * More value nodes than sh:maxCount give one result without a value.
	 *
	 * @param int         $count   How many value nodes.
	 * @param string|null $bound   The bound.
	 * @param bool        $reports Whether a result is expected.
	 *
	 * @return void
	 */
	#[DataProvider('maxCases')]
	public function testTooManyValuesBreakMaxCount(int $count, ?string $bound, bool $reports): void {
		$results = $this->resultsOf(new MaxCountConstraint(), $count, $bound);

		if ($reports === true) {
			$this->assertSame([null], $results);
			return;
		}

		$this->assertSame([], $results);
	}//end testTooManyValuesBreakMaxCount()
}//end class
