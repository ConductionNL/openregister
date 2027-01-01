<?php

/**
 * A working calendar reads its declared service hours into sorted minute windows.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\Flow\Timer\ServiceHoursDeclaration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Calls ServiceHoursDeclaration::windows() by name.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class ServiceHoursDeclarationDirectTest extends TestCase {

	/**
	 * A calendar `office` working Monday to Friday.
	 *
	 * @return ServiceHoursDeclaration
	 */
	private function declaration(): ServiceHoursDeclaration {
		return new ServiceHoursDeclaration(slug: 'office', workingWeekdays: [1, 2, 3, 4, 5]);
	}//end declaration()

	/**
	 * Weekday names and numbers become ISO days, windows minutes sorted by start.
	 *
	 * @return void
	 */
	public function testWindowsAreSortedMinutesPerIsoWeekday(): void {
		$windows = $this->declaration()->windows(
			value: [
				'Friday' => [['start' => '13:00', 'end' => '17:00'], ['start' => '08:30', 'end' => '12:00']],
				'1'      => [['start' => 540, 'end' => '24:00']],
			]
		);

		$this->assertSame(
			expected: [
				1 => [['start' => 540, 'end' => 1440]],
				5 => [['start' => 510, 'end' => 720], ['start' => 780, 'end' => 1020]],
			],
			actual: $windows
		);
	}//end testWindowsAreSortedMinutesPerIsoWeekday()

	/**
	 * Windows that touch end to start are not an overlap.
	 *
	 * @return void
	 */
	public function testTouchingWindowsAreAllowed(): void {
		$windows = $this->declaration()->windows(
			value: ['tuesday' => [['start' => '12:00', 'end' => '13:00'], ['start' => '09:00', 'end' => '12:00']]]
		);

		$this->assertSame(expected: [2 => [['start' => 540, 'end' => 720], ['start' => 720, 'end' => 780]]], actual: $windows);
	}//end testTouchingWindowsAreAllowed()

	/**
	 * Each unusable declaration, with the refusal it gets.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function refusals(): array {
		return [
			'not a map' => [
				'9-17',
				'declares serviceHours that is not a map of weekday to windows.',
			],
			'not a weekday' => [
				['funday' => [['start' => '09:00', 'end' => '17:00']]],
				'declares serviceHours for \'funday\', which is not a weekday.',
			],
			'weekday number 8' => [
				[8 => [['start' => '09:00', 'end' => '17:00']]],
				'declares serviceHours for \'8\', which is not a weekday.',
			],
			'not a working day' => [
				['saturday' => [['start' => '09:00', 'end' => '17:00']]],
				'declares service hours on Saturday, which is not one of its working weekdays.',
			],
			'no window' => [
				['monday' => []],
				'declares no usable window on Monday.',
			],
			'unreadable bound' => [
				['monday' => [['start' => '9', 'end' => '17:00']]],
				'declares a window on Monday without a readable start and end (HH:MM).',
			],
			'minute past a day' => [
				['monday' => [['start' => 0, 'end' => 1441]]],
				'declares a window on Monday without a readable start and end (HH:MM).',
			],
			'minutes past 59' => [
				['monday' => [['start' => '09:60', 'end' => '17:00']]],
				'declares a window on Monday without a readable start and end (HH:MM).',
			],
			'window not a map' => [
				['monday' => ['09:00-17:00']],
				'declares a window on Monday without a readable start and end (HH:MM).',
			],
			'ends before start' => [
				['monday' => [['start' => '17:00', 'end' => '17:00']]],
				'declares a window on Monday that ends at or before it starts.',
			],
			'overlapping' => [
				['wednesday' => [['start' => '09:00', 'end' => '12:00'], ['start' => '11:59', 'end' => '13:00']]],
				'declares overlapping service hours on Wednesday; the overlap would be counted twice'
				.' and every hours term on this calendar would fire early.',
			],
		];
	}//end refusals()

	/**
	 * A declaration the calendar cannot use is refused with the reason.
	 *
	 * @param mixed  $value   The declared service hours.
	 * @param string $message The refusal after the calendar's name.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testAnUnusableDeclarationIsRefused(mixed $value, string $message): void {
		$this->expectException(exception: FlowTimerValidationException::class);
		$this->expectExceptionMessage(message: "Working calendar 'office' ".$message);

		$this->declaration()->windows(value: $value);
	}//end testAnUnusableDeclarationIsRefused()
}//end class
