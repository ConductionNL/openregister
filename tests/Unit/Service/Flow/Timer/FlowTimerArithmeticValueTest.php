<?php

/**
 * Unit tests for the FlowTimerArithmetic value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use OCA\OpenRegister\Service\Flow\Timer\EscalationLadderService;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerArithmetic;
use OCA\OpenRegister\Service\Flow\Timer\SlaCalculatorInterface;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The calendars, calculator and ladder the timer service computes with. Every constructor argument is carried unchanged.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(FlowTimerArithmetic::class)]
final class FlowTimerArithmeticValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$calendars = $this->createMock(WorkingCalendarService::class);
		$calculator = $this->createMock(SlaCalculatorInterface::class);
		$ladder = $this->createMock(EscalationLadderService::class);

		$value = new FlowTimerArithmetic(calendars: $calendars, calculator: $calculator, ladder: $ladder);

		$this->assertSame($calendars, $value->calendars);
		$this->assertSame($calculator, $value->calculator);
		$this->assertSame($ladder, $value->ladder);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
