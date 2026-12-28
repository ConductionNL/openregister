<?php

/**
 * Direct tests for CalculationTrialService::objectNotFound(): a trial against an object that cannot be resolved
 * fails with its own code, names the object and the reason, and still lists what the expression reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Calculation\CalculationAnnotationValidator;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\Calculation\CalculationPayloadBuilder;
use OCA\OpenRegister\Service\Calculation\CalculationTrialService;
use OCA\OpenRegister\Service\Calculation\UnresolvedTrialObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Calculation\CalculationTrialService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\UnresolvedTrialObject::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\CalculationAnnotationValidator::class)]
final class CalculationTrialObjectNotFoundTest extends TestCase {

	/**
	 * Expressions the evaluator was asked about.
	 *
	 * @var list<mixed>
	 */
	private array $asked = [];

	/**
	 * A service whose evaluator says every expression reads amount and rate.
	 *
	 * @return CalculationTrialService
	 */
	private function service(): CalculationTrialService {
		$evaluator = $this->createMock(CalculationEvaluatorInterface::class);
		$evaluator->method('referencedProperties')->willReturnCallback(
			function (mixed $expression): array {
				$this->asked[] = $expression;
				return ['amount', 'rate'];
			}
		);

		return new CalculationTrialService(new CalculationAnnotationValidator(), $evaluator, $this->createStub(CalculationPayloadBuilder::class));
	}

	/**
	 * The failure names the object and reason and lists the dependencies of the expression.
	 *
	 * @return void
	 */
	public function testTheFailureNamesTheObjectAndReason(): void {
		$expression = ['*' => [['var' => 'amount'], ['var' => 'rate']]];

		$this->assertSame(
			[
				'ok'           => false,
				'error'        => ['code' => 'calculation-trial-object-not-found', 'message' => 'Could not resolve object "o-9": not in this register'],
				'dependencies' => ['amount', 'rate'],
			],
			$this->service()->objectNotFound(['type' => 'number', 'expression' => $expression], new UnresolvedTrialObject('o-9', 'not in this register'))
		);
		$this->assertSame([$expression], $this->asked);
	}

	/**
	 * A declaration without an expression asks about null.
	 *
	 * @return void
	 */
	public function testADeclarationWithoutAnExpressionAsksAboutNull(): void {
		$result = $this->service()->objectNotFound([], new UnresolvedTrialObject('', ''));

		$this->assertFalse($result['ok']);
		$this->assertSame('Could not resolve object "": ', $result['error']['message']);
		$this->assertSame([null], $this->asked);
	}
}//end class
