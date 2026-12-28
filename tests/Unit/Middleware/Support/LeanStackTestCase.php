<?php

/**
 * LeanStackTestCase: the Nextcloud services the lean entry's checks read, as mocks in the fake server.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\Util;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Registers app config flags, an app manager, an empty cache and the upgrade state in \OC::$server.
 */
abstract class LeanStackTestCase extends TestCase {

	/**
	 * The app manager the checks read.
	 *
	 * @var IAppManager&MockObject
	 */
	protected IAppManager&MockObject $appManager;

	/**
	 * The distributed cache the listener plan is read from; empty unless a test stubs get().
	 *
	 * @var ICache&MockObject
	 */
	protected ICache&MockObject $cache;

	/**
	 * The server container before the test.
	 *
	 * @var mixed
	 */
	private mixed $originalServer = null;

	/**
	 * Register the services; every flag off, OpenRegister enabled, no upgrade pending.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->originalServer = \OC::$server;
		\OC::$server          = clone \OC::$server;
		$this->appManager     = $this->createMock(IAppManager::class);
		$this->appManager->method('isEnabledForAnyone')->willReturn(true);
		$this->appManager->method('getAppInstalledVersions')->willReturn(['openregister' => '1.0.0']);
		\OC::$server->registerService(IAppManager::class, fn () => $this->appManager);
		$this->cache = $this->createMock(ICache::class);
		$factory     = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($this->cache);
		\OC::$server->registerService(ICacheFactory::class, fn () => $factory);
		$this->flags(flags: []);
		$this->upgradePending(pending: false);
	}//end setUp()

	/**
	 * Restore the server container and the upgrade cache.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		\OC::$server = $this->originalServer;
		(new \ReflectionProperty(Util::class, 'needUpgradeCache'))->setValue(null, null);
	}//end tearDown()

	/**
	 * Turn the named OpenRegister flags on, every other one off.
	 *
	 * @param array<int, string> $flags The app config keys that are '1'.
	 *
	 * @return void
	 */
	protected function flags(array $flags): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default) => in_array($key, $flags, true) === true ? '1' : $default
		);
		\OC::$server->registerService(IAppConfig::class, fn () => $config);
	}//end flags()

	/**
	 * The fake server as a PSR container, read at each lookup so later registrations count.
	 *
	 * @return ContainerInterface
	 */
	protected function container(): ContainerInterface {
		return new class implements ContainerInterface {
			/**
			 * The service registered under the id.
			 *
			 * @param string $id The service id.
			 *
			 * @return mixed
			 */
			public function get(string $id): mixed {
				return \OC::$server->get($id);
			}//end get()

			/**
			 * Whether a service is registered under the id.
			 *
			 * @param string $id The service id.
			 *
			 * @return bool
			 */
			public function has(string $id): bool {
				return \OC::$server->get($id) !== null;
			}//end has()
		};
	}//end container()

	/**
	 * Set what OCP\Util::needUpgrade() answers.
	 *
	 * @param bool $pending Whether an upgrade is pending.
	 *
	 * @return void
	 */
	protected function upgradePending(bool $pending): void {
		(new \ReflectionProperty(Util::class, 'needUpgradeCache'))->setValue(null, $pending);
	}//end upgradePending()
}//end class
