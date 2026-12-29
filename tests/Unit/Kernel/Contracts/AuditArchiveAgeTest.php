<?php

/**
 * Unit tests for the audit archive age setting.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AuditArchiveAge;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The archive age is read, validated and stored like the administrative retention.
 */
#[CoversClass(AuditArchiveAge::class)]
final class AuditArchiveAgeTest extends TestCase {

	/**
	 * A setting whose app config holds one stored value.
	 *
	 * @param string   $stored The stored value.
	 * @param TestCase $test   The test that builds the mock.
	 *
	 * @return AuditArchiveAge
	 */
	private static function storing(string $stored, TestCase $test): AuditArchiveAge {
		$config = $test->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($stored);

		return new AuditArchiveAge(appConfig: $config);
	}//end storing()

	public function testAStoredDurationIsReadAndAnEmptyOrBrokenOneMeansOff(): void {
		$this->assertSame('P2Y', self::storing(' P2Y ', $this)->period());
		$this->assertSame('', self::storing('', $this)->period(), 'unset is off');
		$this->assertSame('', self::storing('two years', $this)->period(), 'an unreadable value is off');
		$this->assertSame('', self::storing('P0D', $this)->period(), 'a duration without length is off');
		$this->assertSame('', (new AuditArchiveAge())->period(), 'no config is off');
	}//end testAStoredDurationIsReadAndAnEmptyOrBrokenOneMeansOff()

	public function testASaveWithoutTheKeyLeavesTheSettingAlone(): void {
		$age = new AuditArchiveAge();

		$this->assertNull($age->submitted(audit: null));
		$this->assertNull($age->submitted(audit: ['administrativeRetention' => 'P10Y']));
		$this->assertNull($age->submitted(audit: ['archiveAfter' => null]));
	}//end testASaveWithoutTheKeyLeavesTheSettingAlone()

	public function testASaveCarriesADurationOrSwitchesArchivingOff(): void {
		$age = new AuditArchiveAge();

		$this->assertSame('P18M', $age->submitted(audit: ['archiveAfter' => ' P18M ']));
		$this->assertSame('', $age->submitted(audit: ['archiveAfter' => '  ']), 'empty switches archiving off');
	}//end testASaveCarriesADurationOrSwitchesArchivingOff()

	public function testAValueThatIsNotADurationIsRefused(): void {
		$age = new AuditArchiveAge();
		foreach (['two years', 'P0D', 30] as $value) {
			try {
				$age->submitted(audit: ['archiveAfter' => $value]);
				$this->fail(var_export($value, true) . ' is refused');
			} catch (InvalidArgumentException $refused) {
				$this->assertStringContainsString('ISO 8601 duration', $refused->getMessage());
			}
		}
	}//end testAValueThatIsNotADurationIsRefused()

	public function testStoreWritesTheKeyTheMoverReads(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('setValueString')->with('openregister', 'audit.archiveAfter', 'P2Y');

		(new AuditArchiveAge(appConfig: $config))->store(period: 'P2Y');
	}//end testStoreWritesTheKeyTheMoverReads()
}//end class
