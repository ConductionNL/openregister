<?php

/**
 * TimeProvider health against the configured backing app.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Db\TimeTrackerLinkMapperInterface;
use OCA\OpenRegister\Service\Integration\Providers\LeafMarkerScanning;
use OCA\OpenRegister\Service\Integration\Providers\TimeProvider;
use OCP\App\IAppManager;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Health reports ok with no message when the configured backend is installed, and names it otherwise.
 */
#[CoversClass(\OCA\OpenRegister\Service\Integration\Providers\TimeProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\Providers\LeafMarkerScanning::class)]
class TimeProviderHealthTest extends TestCase {

	/**
	 * A provider whose backend app is `kimai`, installed or not.
	 *
	 * @param bool $installed Whether the backend app is installed.
	 *
	 * @return TimeProvider The provider.
	 */
	private function provider(bool $installed): TimeProvider {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->expects($this->once())->method('isInstalled')->with('kimai')->willReturn($installed);
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->willReturn('kimai');

		return new TimeProvider(
			leaf: new LeafMarkerScanning(
				$this->createMock(IDBConnection::class),
				$appManager,
				$this->createMock(IL10N::class),
				$this->createMock(LoggerInterface::class)
			),
			linkMapper: $this->createMock(TimeTrackerLinkMapperInterface::class),
			config: $config
		);
	}//end provider()

	/**
	 * An installed backend is healthy with no message.
	 *
	 * @return void
	 */
	public function testAnInstalledBackendIsOk(): void {
		$this->assertSame(
			['status' => 'ok', 'authStatus' => 'configured', 'message' => null],
			$this->provider(true)->health()
		);
	}//end testAnInstalledBackendIsOk()

	/**
	 * A missing backend is unavailable and named.
	 *
	 * @return void
	 */
	public function testAMissingBackendIsUnavailableAndNamed(): void {
		$this->assertSame(
			['status' => 'unavailable', 'authStatus' => 'configured', 'message' => 'Backing time-tracking app (kimai) is not installed'],
			$this->provider(false)->health()
		);
	}//end testAMissingBackendIsUnavailableAndNamed()
}//end class
