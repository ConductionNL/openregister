<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationAnnotationValidator;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\EvaluationException;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The stepped-fee (graduated, bandRate) and pick scenarios with the spec's own bands and cases.
 */
class BandAndPickScenarioTest extends TestCase {

	private function evaluator(): CalculationEvaluator {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		return new CalculationEvaluator(new PlaceholderResolver($session));
	}//end evaluator()

	/**
	 * The bands of the spec's stepped daily fee.
	 *
	 * @return array{lit: array<int, array<string, int>>}
	 */
	private static function bands(): array {
		return ['lit' => [['upTo' => 3, 'rate' => 2], ['upTo' => 8, 'rate' => 3], ['rate' => 5]]];
	}//end bands()

	/**
	 * The case the pick scenarios read.
	 *
	 * @return array<string, array<int, array<string, string>>>
	 */
	private static function theCase(): array {
		return [
			'properties' => [
				['name' => 'procedureSoort', 'value' => 'Europees openbaar, diensten'],
				['name' => 'geraamdeWaarde', 'value' => '€ 1.840.000 over 4 jaar'],
			],
			'published'  => [['name' => 'geraamdeWaarde', 'value' => '€ 1.500.000 over 4 jaar']],
		];
	}//end theCase()

	/**
	 * A pick expression over a list property.
	 *
	 * @param string $from   The list property.
	 * @param string $equals The name to look for.
	 *
	 * @return array<string, mixed>
	 */
	private static function pick(string $from, string $equals): array {
		return ['pick' => ['from' => ['prop' => $from], 'where' => 'name', 'equals' => $equals, 'take' => 'value']];
	}//end pick()

	/**
	 * Quantity 9 over the bands costs 3 x 2 + 5 x 3 + 1 x 5 = 26.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-a-stepped-daily-fee
	 * @e2e computed-fields::a-stepped-daily-fee
	 *
	 * @return void
	 */
	public function testASteppedDailyFee(): void {
		$value = $this->evaluator()->evaluate(['q' => 9], ['graduated' => [['prop' => 'q'], self::bands()]]);
		$this->assertEquals(26, $value);
	}//end testASteppedDailyFee()

	/**
	 * Quantity 13 would cost more than 40, so the cap of 40 holds.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-the-cap-holds
	 * @e2e computed-fields::the-cap-holds
	 *
	 * @return void
	 */
	public function testTheCapHolds(): void {
		$evaluator = $this->evaluator();
		$this->assertEquals(40, $evaluator->evaluate(['q' => 13], ['graduated' => [['prop' => 'q'], self::bands(), 40]]));
		$this->assertEquals(26, $evaluator->evaluate(['q' => 9], ['graduated' => [['prop' => 'q'], self::bands(), 40]]));
	}//end testTheCapHolds()

	/**
	 * Unit 3 is in the first band, 4 in the second, 9 in the open one.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-the-boundary-unit-belongs-to-the-lower-band
	 * @e2e computed-fields::the-boundary-unit-belongs-to-the-lower-band
	 *
	 * @return void
	 */
	public function testTheBoundaryUnitBelongsToTheLowerBand(): void {
		$evaluator = $this->evaluator();
		$rates     = [];
		foreach ([3, 4, 9] as $unit) {
			$rates[] = $evaluator->evaluate(['u' => $unit], ['bandRate' => [['prop' => 'u'], self::bands()]]);
		}

		$this->assertEquals([2, 3, 5], $rates);
	}//end testTheBoundaryUnitBelongsToTheLowerBand()

	/**
	 * Bands whose upper bounds fall are refused with an evaluation error.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-falling-bounds
	 * @e2e computed-fields::falling-bounds
	 *
	 * @return void
	 */
	public function testFallingBounds(): void {
		$falling = ['lit' => [['upTo' => 5, 'rate' => 1], ['upTo' => 3, 'rate' => 2]]];
		$this->expectException(EvaluationException::class);
		$this->evaluator()->evaluate(['q' => 4], ['graduated' => [['prop' => 'q'], $falling]]);
	}//end testFallingBounds()

	/**
	 * A schedule written in the expression validates without errors.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-a-schedule-written-in-the-expression
	 * @e2e computed-fields::a-schedule-written-in-the-expression
	 *
	 * @return void
	 */
	public function testAScheduleWrittenInTheExpression(): void {
		$schema = [
			'x-openregister-calculations' => [
				'fee' => ['type' => 'number', 'expression' => ['graduated' => [['prop' => 'hours'], ['lit' => [['upTo' => 3, 'rate' => 2], ['rate' => 5]]], 40]]],
			],
			'properties' => ['hours' => ['type' => 'number']],
		];
		$this->assertSame([], (new CalculationAnnotationValidator())->validate($schema));
	}//end testAScheduleWrittenInTheExpression()

	/**
	 * pick reads a case's answered property by its name.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-a-case-s-answered-property-is-read-by-name
	 * @e2e computed-fields::a-case-s-answered-property-is-read-by-name
	 *
	 * @return void
	 */
	public function testACasesAnsweredPropertyIsReadByName(): void {
		$value = $this->evaluator()->evaluate(self::theCase(), self::pick('properties', 'geraamdeWaarde'));
		$this->assertSame('€ 1.840.000 over 4 jaar', $value);
	}//end testACasesAnsweredPropertyIsReadByName()

	/**
	 * The live and the published value differ, so ne is true.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-a-live-value-compares-with-the-published-one
	 * @e2e computed-fields::a-live-value-compares-with-the-published-one
	 *
	 * @return void
	 */
	public function testALiveValueComparesWithThePublishedOne(): void {
		$expression = ['ne' => [self::pick('properties', 'geraamdeWaarde'), self::pick('published', 'geraamdeWaarde')]];
		$this->assertTrue($this->evaluator()->evaluate(self::theCase(), $expression));
	}//end testALiveValueComparesWithThePublishedOne()

	/**
	 * A name that is not in the list gives null.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-nothing-matches
	 * @e2e computed-fields::nothing-matches
	 *
	 * @return void
	 */
	public function testNothingMatches(): void {
		$this->assertNull($this->evaluator()->evaluate(self::theCase(), self::pick('properties', 'drempel')));
	}//end testNothingMatches()

	/**
	 * pick over a list operand instead of a map is an evaluation error.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-a-list-operand-is-refused
	 * @e2e computed-fields::a-list-operand-is-refused
	 *
	 * @return void
	 */
	public function testAListOperandIsRefused(): void {
		$this->expectException(EvaluationException::class);
		$this->evaluator()->evaluate(self::theCase(), ['pick' => [['prop' => 'properties'], 'name', 'cpv']]);
	}//end testAListOperandIsRefused()
}//end class
