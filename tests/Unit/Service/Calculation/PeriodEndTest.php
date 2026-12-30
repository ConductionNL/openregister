<?php

/**
 * OpenRegister PeriodEndTest
 *
 * Unit tests for the `periodEnd` operator in CalculationEvaluator.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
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

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\OperatorCatalogue;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the periodEnd calculation operator.
 */
class PeriodEndTest extends TestCase {

	private CalculationEvaluator $eval;

	/**
	 * Set up the evaluator with a stub session.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$this->eval = new CalculationEvaluator(new PlaceholderResolver($session));
	}//end setUp()

	/**
	 * Periods and the last day each one gives.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function periodProvider(): array {
		return [
			'quarter 1'        => ['2026-Q1', '2026-03-31'],
			'quarter 2'        => ['2026-Q2', '2026-06-30'],
			'quarter 3'        => ['2026-Q3', '2026-09-30'],
			'quarter 4'        => ['2026-Q4', '2026-12-31'],
			'lower case q'     => ['2026-q3', '2026-09-30'],
			'month'            => ['2026-07', '2026-07-31'],
			'leap february'    => ['2028-02', '2028-02-29'],
			'common february'  => ['2027-02', '2027-02-28'],
			'year'             => ['2026', '2026-12-31'],
		];
	}//end periodProvider()

	/**
	 * A quarter, a month and a year give their last day.
	 *
	 * @param string $period   The period value.
	 * @param string $expected The last day.
	 *
	 * @return void
	 */
	#[DataProvider('periodProvider')]
	public function testPeriodGivesItsLastDay(string $period, string $expected): void {
		$this->assertSame($expected, $this->eval->evaluate(['plannedPeriod' => $period], ['periodEnd' => [['prop' => 'plannedPeriod']]]));
	}//end testPeriodGivesItsLastDay()

	/**
	 * A value that is not a period gives null and does not throw.
	 *
	 * @return void
	 */
	public function testValueThatIsNotAPeriodGivesNull(): void {
		foreach (['soon', '', '2026-Q5', '2026-13', '2026-00', '26-Q1', null, 2026] as $value) {
			$this->assertNull(
				$this->eval->evaluate(['plannedPeriod' => $value], ['periodEnd' => ['prop' => 'plannedPeriod']]),
				'value ' . var_export($value, true)
			);
		}

		$this->assertNull($this->eval->evaluate([], ['periodEnd' => [['prop' => 'plannedPeriod']]]));
	}//end testValueThatIsNotAPeriodGivesNull()

	/**
	 * The operator is listed with its argument and result type.
	 *
	 * @return void
	 */
	public function testOperatorIsListedInTheCatalogue(): void {
		$catalogue = new OperatorCatalogue();
		$this->assertTrue($catalogue->has('periodEnd'));
		$rows = array_values(array_filter($catalogue->all(), static fn (array $row): bool => $row['op'] === 'periodEnd'));
		$this->assertSame(['period'], $rows[0]['operands']);
		$this->assertSame('date', $rows[0]['result']);
	}//end testOperatorIsListedInTheCatalogue()
}//end class
