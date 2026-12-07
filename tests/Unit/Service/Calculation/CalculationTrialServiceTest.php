<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\CalculationAnnotationValidator;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\CalculationPayloadBuilder;
use OCA\OpenRegister\Service\Calculation\CalculationTrialService;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Try it before you save it.
 *
 * Covers the spec scenario "an administrator tries an expression before
 * committing it": the value comes back, and no schema is written. The service
 * holds no mapper at all, so the sample path cannot reach the schema or object
 * store.
 */
class CalculationTrialServiceTest extends TestCase {
	/**
	 * @var CalculationTrialService The dry-run service under test.
	 */
	private CalculationTrialService $trials;

	/**
	 * Wire the collaborators this suite needs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);

		$this->trials = new CalculationTrialService(
			new CalculationAnnotationValidator(),
			new CalculationEvaluator(new PlaceholderResolver($userSession)),
			$this->createMock(CalculationPayloadBuilder::class),
		);
	}

	/**
	 * A sample trial returns the value and writes nothing.
	 *
	 * @return void
	 */
	public function testASampleTrialReturnsTheValueAndWritesNothing(): void {
		$result = $this->trials->trySample(
			[
				'type' => 'date',
				'expression' => ['dateAdd' => ['date' => ['prop' => 'ontvangstdatum'], 'amount' => 6, 'unit' => 'weeks']],
			],
			['ontvangstdatum' => '2026-01-01']
		);

		$this->assertTrue($result['ok']);
		$this->assertSame('2026-02-12', $result['value']);
		$this->assertSame(['ontvangstdatum'], $result['dependencies']);
	}

	/**
	 * An unknown operator comes back as an error not an exception.
	 *
	 * @return void
	 */
	public function testAnUnknownOperatorComesBackAsAnErrorNotAnException(): void {
		$result = $this->trials->trySample(
			['type' => 'integer', 'expression' => ['frobnicate' => [['prop' => 'aantal']]]],
			['aantal' => 3]
		);

		$this->assertFalse($result['ok']);
		$this->assertSame('calculation-unknown-op', $result['error']['code']);
		$this->assertStringContainsString('frobnicate', $result['error']['message']);
	}

	/**
	 * An expression that fails at runtime reports the evaluator message.
	 *
	 * @return void
	 */
	public function testAnExpressionThatFailsAtRuntimeReportsTheEvaluatorMessage(): void {
		$result = $this->trials->trySample(
			['type' => 'number', 'expression' => ['/' => [['prop' => 'a'], ['prop' => 'b']]]],
			['a' => 10, 'b' => 0]
		);

		$this->assertFalse($result['ok']);
		$this->assertSame('calculation-trial-failed', $result['error']['code']);
		$this->assertSame(['a', 'b'], $result['dependencies']);
	}

	/**
	 * A trial never burns A sequence number.
	 *
	 * @return void
	 */
	public function testATrialNeverBurnsASequenceNumber(): void {
		$result = $this->trials->trySample(
			['type' => 'string', 'expression' => ['sequence' => ['scope' => 'yearly']]],
			[]
		);

		$this->assertTrue($result['ok']);
		$this->assertNull($result['value'], 'a trial must not reserve a running number');
	}
}
