<?php

/**
 * DomainRetentionFloorTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Audit\DomainRetentionFloor;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\Audit\DomainRetentionFloor::class)]
class DomainRetentionFloorTest extends TestCase {

	/**
	 * Nothing stored: ten years.
	 */
	public function testDefaultIsTenYears(): void {
		$this->assertSame(expected: 'P10Y', actual: (new DomainRetentionFloor())->period());
	}//end testDefaultIsTenYears()

	/**
	 * An unparsable stored value falls back to the default.
	 */
	public function testUnparsableStoredValueFallsBack(): void {
		$config = $this->createMock(type: IAppConfig::class);
		$config->method('getValueString')->willReturn('not-a-duration');

		$this->assertSame(expected: 'P10Y', actual: (new DomainRetentionFloor(appConfig: $config))->period());
	}//end testUnparsableStoredValueFallsBack()

	/**
	 * An unparsable stored value is noted at debug level, so the ignored setting can be found.
	 */
	public function testUnparsableStoredValueIsLoggedAtDebugLevel(): void {
		$config = $this->createMock(type: IAppConfig::class);
		$config->method('getValueString')->willReturn('not-a-duration');
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with($this->stringContains(string: 'default applies'));

		$this->assertSame(expected: 'P10Y', actual: (new DomainRetentionFloor(appConfig: $config, logger: $logger))->period());
	}//end testUnparsableStoredValueIsLoggedAtDebugLevel()

	/**
	 * The reason is read back trimmed, and empty when none is stored.
	 */
	public function testReasonIsReadBackTrimmed(): void {
		$config = $this->createMock(type: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => $key === DomainRetentionFloor::REASON_KEY ? ' Privacy ' : $default
		);

		$this->assertSame(expected: 'Privacy', actual: (new DomainRetentionFloor(appConfig: $config))->reason());
		$this->assertSame(expected: '', actual: (new DomainRetentionFloor())->reason());
	}//end testReasonIsReadBackTrimmed()

	/**
	 * A floor below the default is refused without a reason, and nothing is stored.
	 */
	public function testLoweringNeedsAReason(): void {
		$config = $this->createMock(type: IAppConfig::class);
		$config->expects($this->never())->method('setValueString');

		$this->expectException(exception: InvalidArgumentException::class);
		(new DomainRetentionFloor(appConfig: $config))->store(period: 'P2Y');
	}//end testLoweringNeedsAReason()

	/**
	 * A lowered floor with a reason stores both.
	 */
	public function testLoweringWithAReasonStoresBoth(): void {
		$stored = [];
		$config = $this->createMock(type: IAppConfig::class);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$stored): bool {
				$stored[$key] = $value;
				return true;
			}
		);

		$result = (new DomainRetentionFloor(appConfig: $config))->store(period: 'P2Y', reason: 'Data minimisation for short-lived requests');

		$this->assertSame(expected: 'P2Y', actual: $result);
		$this->assertSame(expected: 'P2Y', actual: $stored[DomainRetentionFloor::CONFIG_KEY]);
		$this->assertSame(expected: 'Data minimisation for short-lived requests', actual: $stored[DomainRetentionFloor::REASON_KEY]);
	}//end testLoweringWithAReasonStoresBoth()

	/**
	 * A floor at or above the default needs no reason and clears an old one.
	 */
	public function testRaisingNeedsNoReason(): void {
		$stored = [];
		$config = $this->createMock(type: IAppConfig::class);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$stored): bool {
				$stored[$key] = $value;
				return true;
			}
		);

		(new DomainRetentionFloor(appConfig: $config))->store(period: 'P15Y');

		$this->assertSame(expected: 'P15Y', actual: $stored[DomainRetentionFloor::CONFIG_KEY]);
		$this->assertSame(expected: '', actual: $stored[DomainRetentionFloor::REASON_KEY]);
	}//end testRaisingNeedsNoReason()
}//end class
