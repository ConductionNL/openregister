<?php

/**
 * RematerialisePreResolvers hands the rematerialiser the two reference pre-resolvers it was given.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command\Support;

use OCA\OpenRegister\Command\Support\RematerialiseEvaluation;
use OCA\OpenRegister\Command\Support\RematerialisePreResolvers;
use OCA\OpenRegister\Service\Calculation\AggregateReferenceResolverInterface;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\Calculation\ReferenceResolverInterface;
use PHPUnit\Framework\TestCase;

/**
 * The bundles keep each service in its own slot.
 */
class RematerialisePreResolversTest extends TestCase {
	public function testItKeepsTheReferenceAndAggregateResolvers(): void {
		$references = $this->createMock(ReferenceResolverInterface::class);
		$aggregates = $this->createMock(AggregateReferenceResolverInterface::class);

		$pre = new RematerialisePreResolvers(references: $references, aggregates: $aggregates);

		self::assertSame($references, $pre->references);
		self::assertSame($aggregates, $pre->aggregates);
	}

	public function testTheEvaluationKeepsTheEvaluatorAndThePreResolvers(): void {
		$evaluator = $this->createMock(CalculationEvaluatorInterface::class);
		$pre       = new RematerialisePreResolvers(
			references: $this->createMock(ReferenceResolverInterface::class),
			aggregates: $this->createMock(AggregateReferenceResolverInterface::class)
		);

		$evaluation = new RematerialiseEvaluation(evaluator: $evaluator, preResolvers: $pre);

		self::assertSame($evaluator, $evaluation->evaluator);
		self::assertSame($pre, $evaluation->preResolvers);
	}
}//end class
