<?php

/**
 * A captured time reads the request's fields and refuses what TimeManager cannot hold.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Service\CapturedTime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\CapturedTime::class)]
class CapturedTimeTest extends TestCase {

	public function testFieldsBecomeAUtcStartADurationAndANote(): void {
		$time = CapturedTime::fromFields(['start' => '2026-11-29T10:15:00+01:00', 'durationMinutes' => '45', 'note' => '  Intake call  '], 'Zaak 12');

		$this->assertSame('2026-11-29 09:15:00', $time->start->format('Y-m-d H:i:s'));
		$this->assertSame('UTC', $time->start->getTimezone()->getName());
		$this->assertSame(45, $time->durationMinutes);
		$this->assertSame('Intake call', $time->note);
		$this->assertSame('Zaak 12', $time->taskName);
		$this->assertSame('2026-11-29 10:00:00', $time->end()->format('Y-m-d H:i:s'));
	}

	public function testTheProjectDefaultsToTheDecidedOneAndCanBeNamed(): void {
		$default = CapturedTime::fromFields(['start' => '2026-11-29T10:00:00Z', 'durationMinutes' => 5, 'project' => '  '], 'x');
		$named   = CapturedTime::fromFields(['start' => '2026-11-29T10:00:00Z', 'durationMinutes' => 5, 'project' => 'Sales'], 'x');

		$this->assertSame('Pipelinq', $default->projectName);
		$this->assertSame('Sales', $named->projectName);
		$this->assertSame('', $default->note);
	}

	public static function refusedFields(): array {
		return [
			'no start'         => [['durationMinutes' => 5], 'start is required'],
			'empty start'      => [['start' => ' ', 'durationMinutes' => 5], 'start is required'],
			'start not a date' => [['start' => 'yesterday-ish', 'durationMinutes' => 5], 'start must be'],
			'start an array'   => [['start' => ['2026'], 'durationMinutes' => 5], 'start is required'],
			'no duration'      => [['start' => '2026-11-29T10:00:00Z'], 'durationMinutes must be'],
			'zero minutes'     => [['start' => '2026-11-29T10:00:00Z', 'durationMinutes' => 0], 'durationMinutes must be'],
			'more than a day'  => [['start' => '2026-11-29T10:00:00Z', 'durationMinutes' => 1441], 'durationMinutes must be'],
			'fraction'         => [['start' => '2026-11-29T10:00:00Z', 'durationMinutes' => '1.5'], 'durationMinutes must be'],
		];
	}

	#[DataProvider('refusedFields')]
	public function testRefusedFieldsAnswer400(array $fields, string $message): void {
		try {
			CapturedTime::fromFields($fields, 'x');
			$this->fail('Expected a refusal');
		} catch (Exception $e) {
			$this->assertSame(400, $e->getCode());
			$this->assertStringStartsWith($message, $e->getMessage());
		}
	}

	public function testADayIsTheLongestEntry(): void {
		$time = CapturedTime::fromFields(['start' => '2026-11-29T00:00:00Z', 'durationMinutes' => 1440], 'x');

		$this->assertSame('2026-11-30 00:00:00', $time->end()->format('Y-m-d H:i:s'));
	}
}
