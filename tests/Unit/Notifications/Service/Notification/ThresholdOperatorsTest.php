<?php

/**
 * Whether a value meets every threshold operator a notification trigger declares.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\ThresholdOperators;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ThresholdOperators.
 */
class ThresholdOperatorsTest extends TestCase {

	/**
	 * Each operator alone, numeric and textual.
	 *
	 * @param mixed                $value     The value.
	 * @param array<string, mixed> $operators The operators.
	 * @param bool                 $holds     Whether they hold.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testTheOperatorHolds(mixed $value, array $operators, bool $holds): void {
		$this->assertSame(expected: $holds, actual: (new ThresholdOperators())->allHold(value: $value, operators: $operators));
	}//end testTheOperatorHolds()

	/**
	 * The cases.
	 *
	 * @return array<string, array{0: mixed, 1: array<string, mixed>, 2: bool}>
	 */
	public static function cases(): array {
		return [
			'no operators hold' => [5, [], true],
			'eq numeric across types' => ['5', ['eq' => 5.0], true],
			'eq numeric reads the number, not the text' => ['5.0', ['eq' => 5], true],
			'eq numeric differs' => [5, ['eq' => 6], false],
			'eq text' => ['open', ['eq' => 'open'], true],
			'eq text is case-sensitive' => ['Open', ['eq' => 'open'], false],
			'ne numeric across types' => ['5', ['ne' => 5], false],
			'ne text' => ['open', ['ne' => 'gesloten'], true],
			'lt' => [4, ['lt' => 5], true],
			'lt at the bound' => [5, ['lt' => 5], false],
			'lte at the bound' => [5, ['lte' => '5'], true],
			'gt' => ['10.5', ['gt' => 10], true],
			'gt at the bound' => [10, ['gt' => 10], false],
			'gte at the bound' => [10, ['gte' => 10], true],
			'gte below' => [9.99, ['gte' => 10], false],
			'ordering on text never holds' => ['b', ['gt' => 'a'], false],
			'ordering with a text threshold never holds' => [5, ['lt' => 'tien'], false],
			'unknown operator never holds' => [5, ['between' => 5], false],
			'range holds inside' => [50, ['gte' => 10, 'lt' => 100], true],
			'range fails outside' => [100, ['gte' => 10, 'lt' => 100], false],
		];
	}//end cases()
}//end class
