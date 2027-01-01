<?php

/**
 * Tests of a flow timer extension: its validation and the reason it records.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A timer extension needs a rationale and a positive amount, and records both in its reason.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Timer\FlowTimerExtension::class)]
final class FlowTimerExtensionTest extends TestCase {

	/**
	 * A valid extension passes and keeps its values.
	 *
	 * @return void
	 */
	public function testAValidExtensionPassesAndKeepsItsValues(): void {
		$extension = new FlowTimerExtension(amount: 6, unit: 'weeks', rationale: 'Advice requested', basis: 'Awb 4:15');

		$extension->assertValid();

		$this->assertSame(6, $extension->amount);
		$this->assertSame('weeks', $extension->unit);
		$this->assertSame('Awb 4:15', $extension->basis);
	}//end testAValidExtensionPassesAndKeepsItsValues()

	/**
	 * The reason names the rationale, the amount and the unit.
	 *
	 * @return void
	 */
	public function testTheReasonNamesRationaleAmountAndUnit(): void {
		$extension = new FlowTimerExtension(amount: 2, unit: 'days', rationale: 'Missing documents', basis: '');

		$this->assertSame('Missing documents (+2 days)', $extension->reason());
	}//end testTheReasonNamesRationaleAmountAndUnit()

	/**
	 * Blank rationales, including whitespace only.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function blankRationales(): array {
		return ['empty' => [''], 'spaces' => ['   '], 'newline and tab' => ["\n\t"]];
	}//end blankRationales()

	/**
	 * An extension without a rationale is refused.
	 *
	 * @param string $rationale The blank rationale.
	 *
	 * @return void
	 */
	#[DataProvider('blankRationales')]
	public function testABlankRationaleIsRefused(string $rationale): void {
		$this->expectException(FlowTimerValidationException::class);
		$this->expectExceptionMessage('non-empty rationale');

		(new FlowTimerExtension(amount: 1, unit: 'days', rationale: $rationale, basis: ''))->assertValid();
	}//end testABlankRationaleIsRefused()

	/**
	 * Zero and negative amounts are refused, naming the amount.
	 *
	 * @return array<string, array{0: int}>
	 */
	public static function nonPositiveAmounts(): array {
		return ['zero' => [0], 'negative' => [-3]];
	}//end nonPositiveAmounts()

	/**
	 * An extension that does not extend is refused.
	 *
	 * @param int $amount The amount.
	 *
	 * @return void
	 */
	#[DataProvider('nonPositiveAmounts')]
	public function testANonPositiveAmountIsRefused(int $amount): void {
		$this->expectException(FlowTimerValidationException::class);
		$this->expectExceptionMessage('must be positive; got '.$amount.'.');

		(new FlowTimerExtension(amount: $amount, unit: 'days', rationale: 'Reason', basis: ''))->assertValid();
	}//end testANonPositiveAmountIsRefused()

	/**
	 * The rationale is checked before the amount.
	 *
	 * @return void
	 */
	public function testTheRationaleIsCheckedFirst(): void {
		$this->expectExceptionMessage('non-empty rationale');

		(new FlowTimerExtension(amount: 0, unit: 'days', rationale: '', basis: ''))->assertValid();
	}//end testTheRationaleIsCheckedFirst()
}//end class
