<?php

/**
 * ConnectionHealthOptions unit tests: the options of a connection-health report are normalised or refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ConnectionHealthOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConnectionHealthOptions::class)]
final class ConnectionHealthOptionsTest extends TestCase {

	public function testNoOptionsGiveTheDefaults(): void {
		$defaults = ['onlyWhenAttention' => false, 'lookbackHours' => 24];

		self::assertSame($defaults, ConnectionHealthOptions::normalise(null));
		self::assertSame($defaults, ConnectionHealthOptions::normalise([]));
	}//end testNoOptionsGiveTheDefaults()

	public function testGivenOptionsAreKeptAndUnknownKeysDropped(): void {
		self::assertSame(
			['onlyWhenAttention' => true, 'lookbackHours' => 168],
			ConnectionHealthOptions::normalise(['onlyWhenAttention' => true, 'lookbackHours' => 168, 'extra' => 'x'])
		);
		self::assertSame(1, ConnectionHealthOptions::normalise(['lookbackHours' => 1])['lookbackHours']);
	}//end testGivenOptionsAreKeptAndUnknownKeysDropped()

	/**
	 * Options that are refused, with the message that names the reason.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function refusedOptions(): array {
		return [
			'not an object' => ['daily', 'options must be an object.'],
			'onlyWhenAttention as text' => [['onlyWhenAttention' => 'yes'], 'options.onlyWhenAttention must be true or false.'],
			'onlyWhenAttention as a number' => [['onlyWhenAttention' => 1], 'options.onlyWhenAttention must be true or false.'],
			'lookback of zero' => [['lookbackHours' => 0], 'options.lookbackHours must be a whole number from 1 to 168.'],
			'lookback above a week' => [['lookbackHours' => 169], 'options.lookbackHours must be a whole number from 1 to 168.'],
			'lookback as text' => [['lookbackHours' => '24'], 'options.lookbackHours must be a whole number from 1 to 168.'],
			'lookback as a fraction' => [['lookbackHours' => 1.5], 'options.lookbackHours must be a whole number from 1 to 168.'],
		];
	}//end refusedOptions()

	#[DataProvider('refusedOptions')]
	public function testInvalidOptionsAreRefused(mixed $options, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		ConnectionHealthOptions::normalise($options);
	}//end testInvalidOptionsAreRefused()

	public function testTheKindsIncludeConnectionHealth(): void {
		self::assertContains('connection-health', ConnectionHealthOptions::KINDS);
		self::assertCount(3, ConnectionHealthOptions::KINDS);
	}//end testTheKindsIncludeConnectionHealth()
}//end class
