<?php

/**
 * Tail tests for CalculationRematerialiser: nothing materialised, and an actor with no rights service.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The run's two refusals that need no row work.
 */
#[CoversClass(\OCA\OpenRegister\Service\Calculation\CalculationRematerialiser::class)]
#[UsesClass(\OCA\OpenRegister\Command\RematerialiseRun::class)]
#[UsesClass(\OCA\OpenRegister\Command\Support\RematerialiseEvaluation::class)]
#[UsesClass(\OCA\OpenRegister\Command\Support\RematerialiseStorage::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\RecomputeResult::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\RecomputeSelection::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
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
}//end class
