<?php

/**
 * Tail tests for CalculationRematerialiser: nothing materialised, an actor with no rights service, and a failed aggregate.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Service\Calculation\CalculationRematerialiser;
use OCA\OpenRegister\Service\Calculation\RecomputeResult;
use OCA\OpenRegister\Service\Calculation\RecomputeSelection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * The run's two refusals that need no row work, and a row whose aggregate cannot be resolved.
 *
 * @covers \OCA\OpenRegister\Service\Calculation\CalculationRematerialiser
 * @uses \OCA\OpenRegister\Command\RematerialiseRun
 * @uses \OCA\OpenRegister\Command\Support\RematerialiseEvaluation
 * @uses \OCA\OpenRegister\Command\Support\RematerialiseStorage
 * @uses \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses \OCA\OpenRegister\Db\Register
 * @uses \OCA\OpenRegister\Db\RegisterSchema
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\SchemaCatalog
 * @uses \OCA\OpenRegister\Kernel\Contracts\ListQuery
 * @uses \OCA\OpenRegister\Service\Calculation\RecomputeResult
 * @uses \OCA\OpenRegister\Service\Calculation\RecomputeSelection
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 */
final class CalculationRematerialiserTailTest extends TestCase {

	/**
	 * A schema that materialises nothing reads no row and saves nothing.
	 *
	 * @return void
	 */
	public function testASchemaWithoutMaterialisedCalculationsTouchesNothing(): void {
		$fixture = RecomputeFixture::fourCases();
		$fixture->schema->setConfiguration(['x-openregister-calculations' => ['label' => ['expression' => 'upper-title']]]);
		[$storage, $evaluation, $types] = $fixture->wiring(test: $this);

		$result = (new CalculationRematerialiser(storage: $storage, evaluation: $evaluation, types: $types))->run(
			table: new RegisterSchema(register: $fixture->register, schema: $fixture->schema),
			selection: RecomputeSelection::ofIds(ids: ['a'], actor: null),
			dryRun: false
		);

		$this->assertSame(['touched' => 0, 'unchanged' => 0, 'failed' => []], $result->toArray());
		$this->assertSame([], $fixture->saved);
	}//end testASchemaWithoutMaterialisedCalculationsTouchesNothing()

	/**
	 * A named actor without a rights service may update nothing: every row is forbidden.
	 *
	 * @return void
	 */
	public function testAnActorWithoutARightsServiceIsForbidden(): void {
		$fixture = RecomputeFixture::fourCases();
		[$storage, $evaluation, $types] = $fixture->wiring(test: $this);

		$result = (new CalculationRematerialiser(storage: $storage, evaluation: $evaluation, types: $types))->run(
			table: new RegisterSchema(register: $fixture->register, schema: $fixture->schema),
			selection: RecomputeSelection::ofIds(ids: ['a'], actor: 'officer'),
			dryRun: false
		);

		$this->assertSame([['id' => 'a', 'reason' => RecomputeResult::REASON_FORBIDDEN]], $result->failed);
		$this->assertSame([], $fixture->saved);
	}//end testAnActorWithoutARightsServiceIsForbidden()

	/**
	 * A row whose aggregate cannot be resolved is FAILED, is not saved, and its error line names the aggregate and the row.
	 *
	 * @return void
	 */
	public function testARowWithAnUnresolvableAggregateFailsWithItsErrorLine(): void {
		$fixture = RecomputeFixture::fourCases();
		$fixture->schema->setConfiguration(
			[
				'x-openregister-calculations'   => ['label' => ['expression' => 'upper-title', 'materialise' => true]],
				'x-openregister-aggregate-refs' => [['name' => 'total']],
			]
		);
		[$storage, $evaluation, $types] = $fixture->wiring(test: $this);
		$evaluation->preResolvers->aggregates->method('resolveOutcome')->willReturn(
			['values' => [], 'failed' => ['total' => 'the register is gone']]
		);
		$output = new BufferedOutput();

		$result = (new CalculationRematerialiser(storage: $storage, evaluation: $evaluation, types: $types))->run(
			table: new RegisterSchema(register: $fixture->register, schema: $fixture->schema),
			selection: RecomputeSelection::ofIds(ids: ['a'], actor: null),
			dryRun: false,
			output: $output
		);

		$this->assertSame([['id' => 'a', 'reason' => RecomputeResult::REASON_AGGREGATE]], $result->failed);
		$this->assertSame([], $fixture->saved);
		$this->assertStringContainsString('! aggregate total on a: the register is gone', $output->fetch());
	}//end testARowWithAnUnresolvableAggregateFailsWithItsErrorLine()
}//end class
