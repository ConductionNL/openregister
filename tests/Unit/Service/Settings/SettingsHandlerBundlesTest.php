<?php

/**
 * Tests for the two handler bundles SettingsService takes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Service\ConfigurationDeployment\SettingsDraftGate;
use OCA\OpenRegister\Service\Settings\CacheSettingsHandler;
use OCA\OpenRegister\Service\Settings\ConfigurationSettingsHandler;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Service\Settings\LlmSettingsHandler;
use OCA\OpenRegister\Service\Settings\ObjectRetentionHandler;
use OCA\OpenRegister\Service\Settings\SearchBackendHandler;
use OCA\OpenRegister\Service\Settings\SettingsOperationHandlers;
use OCA\OpenRegister\Service\Settings\SettingsStoreHandlers;
use OCA\OpenRegister\Service\Settings\ValidationOperationsHandler;
use OCA\OpenRegister\Service\SettingsPlatform;
use OCA\OpenRegister\Service\SettingsService;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The bundles carry each handler to SettingsService unchanged.
 */
final class SettingsHandlerBundlesTest extends TestCase {

	/**
	 * Every handler is optional in a bundle.
	 *
	 * @return void
	 */
	public function testBundlesDefaultToNoHandlers(): void {
		$stores     = new SettingsStoreHandlers();
		$operations = new SettingsOperationHandlers();

		$this->assertNull($stores->llm);
		$this->assertNull($stores->file);
		$this->assertNull($stores->retention);
		$this->assertNull($stores->configuration);
		$this->assertNull($operations->validation);
		$this->assertNull($operations->searchBackend);
		$this->assertNull($operations->cache);
		$this->assertNull($operations->draftGate);
	}//end testBundlesDefaultToNoHandlers()

	/**
	 * SettingsService delegates to the handler each bundle carries.
	 *
	 * @return void
	 */
	public function testServiceDelegatesToBundledHandlers(): void {
		$llm = $this->createMock(LlmSettingsHandler::class);
		$llm->method('getLLMSettingsOnly')->willReturn(['llm' => true]);
		$file = $this->createMock(FileSettingsHandler::class);
		$file->method('getFileSettingsOnly')->willReturn(['file' => true]);
		$retention = $this->createMock(ObjectRetentionHandler::class);
		$retention->method('getRetentionSettingsOnly')->willReturn(['retention' => true]);
		$configuration = $this->createMock(ConfigurationSettingsHandler::class);
		$configuration->method('getTenantId')->willReturn('tenant-1');
		$search = $this->createMock(SearchBackendHandler::class);
		$search->method('getSearchBackendConfig')->willReturn(['active' => 'database']);
		$cache = $this->createMock(CacheSettingsHandler::class);
		$cache->method('getCacheStats')->willReturn(['cache' => true]);

		$service = new SettingsService(
			platform: new SettingsPlatform(config: $this->createMock(IConfig::class), logger: $this->createMock(LoggerInterface::class), db: $this->createMock(IDBConnection::class)),
			container: null,
			stores: new SettingsStoreHandlers(llm: $llm, file: $file, retention: $retention, configuration: $configuration),
			operations: new SettingsOperationHandlers(
				validation: $this->createMock(ValidationOperationsHandler::class),
				searchBackend: $search,
				cache: $cache,
				draftGate: $this->createMock(SettingsDraftGate::class)
			)
		);

		$this->assertSame(['llm' => true], $service->getLLMSettingsOnly());
		$this->assertSame(['file' => true], $service->getFileSettingsOnly());
		$this->assertSame(['retention' => true], $service->getRetentionSettingsOnly());
		$this->assertSame('tenant-1', $service->getTenantId());
		$this->assertSame(['active' => 'database'], $service->getSearchBackendConfig());
		$this->assertSame(['cache' => true], $service->getCacheStats());
	}//end testServiceDelegatesToBundledHandlers()
}//end class
