<?php

/**
 * AccentFoldingState: the Core port's implementation over the stored choice and the probe.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper\AccentFoldingSetting;
use OCA\OpenRegister\Db\MagicMapper\AccentFoldingState;
use OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe;
use OCA\OpenRegister\Kernel\Contracts\Core\AccentFoldingStateInterface;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class AccentFoldingStateTest extends TestCase {

	/**
	 * The port's reason is the literal the probe gives today.
	 *
	 * @return void
	 */
	public function testThePortReasonEqualsTheProbeReason(): void {
		$this->assertSame(MagicUnaccentProbe::REASON_UNSUPPORTED, AccentFoldingStateInterface::REASON_UNSUPPORTED);
	}//end testThePortReasonEqualsTheProbeReason()

	/**
	 * The choice is read from and stored in app config under the setting's key.
	 *
	 * @return void
	 */
	public function testTheChoiceGoesThroughTheSetting(): void {
		$stored    = [];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$stored): string {
				return ($stored[$key] ?? $default);
			}
		);
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$stored): bool {
				$stored[$key] = $value;
				return true;
			}
		);

		$state = new AccentFoldingState(appConfig: $appConfig, db: $this->createMock(IDBConnection::class), logger: $this->createMock(LoggerInterface::class));

		$this->assertTrue($state->enabled());
		$state->store(enabled: false);
		$this->assertSame('false', $stored[AccentFoldingSetting::KEY]);
		$this->assertFalse($state->enabled());
	}//end testTheChoiceGoesThroughTheSetting()

	/**
	 * The reason comes from the probe: '' where the database folds, the probe's reason where it cannot.
	 *
	 * @return void
	 */
	public function testTheReasonComesFromTheProbe(): void {
		$this->assertSame('', $this->state(platform: new MySQLPlatform())->unavailableReason());
		$this->assertSame(MagicUnaccentProbe::REASON_UNSUPPORTED, $this->state(platform: new SqlitePlatform())->unavailableReason());
	}//end testTheReasonComesFromTheProbe()

	/**
	 * A probe that cannot ask the database reads as unsupported.
	 *
	 * @return void
	 */
	public function testAFailingProbeReadsAsUnsupported(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willThrowException(new RuntimeException('no connection'));
		$state = new AccentFoldingState(appConfig: $this->createMock(IAppConfig::class), db: $db, logger: $this->createMock(LoggerInterface::class));

		$this->assertSame(AccentFoldingStateInterface::REASON_UNSUPPORTED, $state->unavailableReason());
	}//end testAFailingProbeReadsAsUnsupported()

	/**
	 * A state over a connection on the given platform.
	 *
	 * @param object $platform The database platform.
	 *
	 * @return AccentFoldingState
	 */
	private function state(object $platform): AccentFoldingState {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);

		return new AccentFoldingState(appConfig: $this->createMock(IAppConfig::class), db: $db, logger: $this->createMock(LoggerInterface::class));
	}//end state()
}//end class
