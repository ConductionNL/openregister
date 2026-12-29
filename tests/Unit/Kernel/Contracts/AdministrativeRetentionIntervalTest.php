<?php

/**
 * Direct test of the interval an administrative audit retention names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AdministrativeRetentionInterval;
use OCA\OpenRegister\Kernel\Contracts\AdministrativeRetentionPeriod;
use OCA\OpenRegister\Service\Audit\AdministrativeRetention;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins AdministrativeRetentionInterval::of and that both old entry points delegate.
 */
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\AdministrativeRetentionInterval::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\AdministrativeRetentionPeriod::class)]
#[CoversClass(\OCA\OpenRegister\Service\Audit\AdministrativeRetention::class)]
final class AdministrativeRetentionIntervalTest extends TestCase {

	/**
	 * An ISO 8601 duration reads as its interval.
	 *
	 * @return void
	 */
	public function testReadsADuration(): void {
		$this->assertSame(10, AdministrativeRetentionInterval::of(period: 'P10Y')->y);
		$this->assertSame(6, AdministrativeRetentionInterval::of(period: 'P6M')->m);
		$this->assertSame(36, AdministrativeRetentionInterval::of(period: 'PT36H')->h);
		$this->assertSame(14, AdministrativeRetentionInterval::of(period: 'P2W')->d);
	}//end testReadsADuration()

	/**
	 * Values that are not a duration.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function refused(): array {
		return [
			'empty' => [''],
			'a bare P' => ['P'],
			'a bare T' => ['PT'],
			'words' => ['ten years'],
			'a number' => ['10'],
			'lowercase' => ['p10y'],
		];
	}//end refused()

	/**
	 * Anything else is refused with the value named.
	 *
	 * @param string $period The value.
	 *
	 * @return void
	 */
	#[DataProvider('refused')]
	public function testRefusesWhatIsNotADuration(string $period): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('must be an ISO 8601 duration such as P10Y, got "' . $period . '"');

		AdministrativeRetentionInterval::of(period: $period);
	}//end testRefusesWhatIsNotADuration()

	/**
	 * The two old entry points delegate, so their callers get the same interval and refusal.
	 *
	 * @return void
	 */
	public function testOldEntryPointsDelegate(): void {
		$this->assertEquals(AdministrativeRetentionInterval::of(period: 'P1Y6M'), AdministrativeRetentionPeriod::interval(period: 'P1Y6M'));
		$this->assertEquals(AdministrativeRetentionInterval::of(period: 'P1Y6M'), AdministrativeRetention::interval(period: 'P1Y6M'));

		$this->expectException(InvalidArgumentException::class);
		AdministrativeRetention::interval(period: 'forever');
	}//end testOldEntryPointsDelegate()

	/**
	 * A period the pattern accepts but DateInterval cannot hold is refused with
	 * the same message, the parser's own error kept as the previous exception.
	 *
	 * @return void
	 */
	public function testAnOverflowingDurationIsRefusedWithTheParserErrorKept(): void {
		$period = 'P99999999999999999999Y';

		try {
			AdministrativeRetentionInterval::of(period: $period);
			$this->fail('An overflowing duration must be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('must be an ISO 8601 duration such as P10Y, got "' . $period . '"', $e->getMessage());
			$this->assertNotNull($e->getPrevious());
		}
	}//end testAnOverflowingDurationIsRefusedWithTheParserErrorKept()
}//end class
