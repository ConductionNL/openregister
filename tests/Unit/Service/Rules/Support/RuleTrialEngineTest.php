<?php

/**
 * Unit tests for RuleTrialEngine
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules\Support;

use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\Calculation\CalculationPayloadBuilderInterface;
use OCA\OpenRegister\Service\Rules\ConditionDialect;
use OCA\OpenRegister\Service\Rules\ConditionTracer;
use OCA\OpenRegister\Service\Rules\Support\RuleTrialEngine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the bundle RuleTrialService reads its evaluators from: each one comes
 * back as the very instance it was given, in its own slot.
 */
#[CoversClass(RuleTrialEngine::class)]
#[UsesClass(ConditionDialect::class)]
#[UsesClass(ConditionTracer::class)]
final class RuleTrialEngineTest extends TestCase {

	/**
	 * The evaluator, tracer, dialect and payload builder are the instances given, not copies or swaps.
	 *
	 * @return void
	 */
	public function testEachEvaluatorIsTheInstanceGiven(): void {
		$evaluator      = $this->createMock(CalculationEvaluatorInterface::class);
		$otherEvaluator = $this->createMock(CalculationEvaluatorInterface::class);
		$dialect        = new ConditionDialect(ast: $evaluator);
		$tracer         = new ConditionTracer(dialect: new ConditionDialect(ast: $otherEvaluator));
		$payloads       = $this->createMock(CalculationPayloadBuilderInterface::class);

		$engine = new RuleTrialEngine(evaluator: $evaluator, tracer: $tracer, dialect: $dialect, payloads: $payloads);

		$this->assertSame($evaluator, $engine->evaluator);
		$this->assertNotSame($otherEvaluator, $engine->evaluator);
		$this->assertSame($tracer, $engine->tracer);
		$this->assertSame($dialect, $engine->dialect);
		$this->assertSame($payloads, $engine->payloads);
	}//end testEachEvaluatorIsTheInstanceGiven()

	/**
	 * Two engines built from different parts keep their own parts.
	 *
	 * @return void
	 */
	public function testEnginesDoNotShareParts(): void {
		$first  = $this->engine();
		$second = $this->engine();

		$this->assertNotSame($first->evaluator, $second->evaluator);
		$this->assertNotSame($first->dialect, $second->dialect);
		$this->assertNotSame($first->tracer, $second->tracer);
		$this->assertNotSame($first->payloads, $second->payloads);
	}//end testEnginesDoNotShareParts()

	/**
	 * An engine built from fresh parts.
	 *
	 * @return RuleTrialEngine
	 */
	private function engine(): RuleTrialEngine {
		$evaluator = $this->createMock(CalculationEvaluatorInterface::class);
		$dialect   = new ConditionDialect(ast: $evaluator);

		return new RuleTrialEngine(
			evaluator: $evaluator,
			tracer: new ConditionTracer(dialect: $dialect),
			dialect: $dialect,
			payloads: $this->createMock(CalculationPayloadBuilderInterface::class)
		);
	}//end engine()
}//end class
