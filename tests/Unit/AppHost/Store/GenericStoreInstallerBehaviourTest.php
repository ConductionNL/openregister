<?php

/**
 * Behaviour tests for the setAppConfig failure branch of GenericStoreInstaller.
 *
 * A config write that throws must be reported per component as an error,
 * never thrown out of install(), and must not mark the item a success.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Store
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Store;

use OCA\OpenRegister\AppHost\Store\GenericStoreInstaller;
use OCA\OpenRegister\AppHost\Store\StoreInstallChoice;
use OCA\OpenRegister\AppHost\Store\StoreInstallPlan;
use OCA\OpenRegister\AppHost\Store\StoreManifest;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers the config-write catch path of the installer.
 */
class GenericStoreInstallerBehaviourTest extends TestCase {

	/**
	 * A store that allows one config key.
	 *
	 * @return StoreManifest
	 */
	private function store(): StoreManifest {
		return StoreManifest::fromManifest(
			'integriq',
			['store' => ['schema' => 'catalog_item', 'configurable' => ['enableSoapAdapter']]]
		);
	}//end store()

	/**
	 * A config store that throws is reported as an error for that key, logged
	 * server-side, and the item is not a success.
	 *
	 * @return void
	 */
	public function testAFailingConfigWriteIsReportedAsAnErrorNotThrown(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())
			->method('setValueString')
			->with('integriq', 'enableSoapAdapter', '42')
			->willThrowException(new RuntimeException('db gone'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with($this->callback(static function (string $message): bool {
				return str_contains($message, 'enableSoapAdapter')
					&& str_contains($message, 'integriq')
					&& str_contains($message, 'db gone');
			}));

		$installer = new GenericStoreInstaller(
			$this->createMock(ObjectOperationsInterface::class),
			$appConfig,
			$logger
		);

		$report = $installer->install(
			plan: self::plan(store: $this->store()),
			item: ['components' => [['op' => 'setAppConfig', 'key' => 'enableSoapAdapter', 'value' => 42]]]
		);

		$this->assertFalse($report['success']);
		$this->assertSame(
			[[
				'schema' => 'enableSoapAdapter',
				'status' => 'error',
				'message' => 'The setting could not be written.',
			]],
			$report['components']
		);
	}//end testAFailingConfigWriteIsReportedAsAnErrorNotThrown()

	/**
	 * Paired allow path: the same write that succeeds is installed and logs nothing.
	 *
	 * @return void
	 */
	public function testASucceedingConfigWriteIsInstalledAndLogsNothing(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())
			->method('setValueString')
			->with('integriq', 'enableSoapAdapter', '42')
			->willReturn(true);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$installer = new GenericStoreInstaller(
			$this->createMock(ObjectOperationsInterface::class),
			$appConfig,
			$logger
		);

		$report = $installer->install(
			plan: self::plan(store: $this->store()),
			item: ['components' => [['op' => 'setAppConfig', 'key' => 'enableSoapAdapter', 'value' => 42]]]
		);

		$this->assertTrue($report['success']);
		$this->assertSame('installed', $report['components'][0]['status']);
	}//end testASucceedingConfigWriteIsInstalledAndLogsNothing()

	/**
	 * An object write that throws is logged with the slug, the app and the cause,
	 * and reported with the exact generic row; refusals keep their exact rows.
	 *
	 * @return void
	 */
	public function testObjectRowsAndFailureLogAreExact(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())
			->method('saveObject')
			->willThrowException(new RuntimeException('unique constraint'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with('[AppHost\\Store] installing catalog_item for integriq failed: unique constraint');

		$installer = new GenericStoreInstaller($objects, $this->createMock(IAppConfig::class), $logger);

		$store  = StoreManifest::fromManifest(
			'integriq',
			['store' => ['schema' => 'catalog_item', 'installable' => ['catalog_item'], 'configurable' => ['enableSoapAdapter']]]
		);
		$report = $installer->install(
			plan: self::plan(store: $store),
			item: ['components' => [
				['schema' => 'catalog_item', 'object' => ['title' => 'x']],
				['schema' => 'other', 'object' => ['title' => 'y']],
				['schema' => 'catalog_item'],
				['op' => 'dropTable', 'schema' => 'catalog_item'],
				['op' => 'setAppConfig', 'key' => 'enableSoapAdapter', 'value' => ['a']],
			]]
		);

		$this->assertFalse($report['success']);
		$this->assertSame(
			[
				['schema' => 'catalog_item', 'status' => 'error', 'message' => 'The component could not be written.'],
				['schema' => 'other', 'status' => 'refused', 'message' => 'This app does not allow the store to write into that schema.'],
				['schema' => 'catalog_item', 'status' => 'refused', 'message' => 'The component declares no object to install.'],
				['schema' => 'catalog_item', 'status' => 'refused', 'message' => 'This server does not understand that install operation.'],
				['schema' => 'enableSoapAdapter', 'status' => 'refused', 'message' => 'A setting must be a boolean, string or number.'],
			],
			$report['components']
		);
	}//end testObjectRowsAndFailureLogAreExact()

	/**
	 * The install plan for a store block and an optional target.
	 *
	 * @param StoreManifest $store  The declared store block.
	 * @param string        $target The chosen install target, '' for none.
	 *
	 * @return StoreInstallPlan The plan the installer takes.
	 */
	private static function plan(StoreManifest $store, string $target=''): StoreInstallPlan {
		return new StoreInstallPlan(store: $store, choice: new StoreInstallChoice(slug: 'an-item', target: $target));
	}//end plan()
}//end class
