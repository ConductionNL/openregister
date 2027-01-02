<?php

declare(strict_types=1);

/**
 * SettingsService: plain delegations and the outer failure path of getStats().
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\Settings\CacheSettingsHandler;
use OCA\OpenRegister\Service\Settings\ConfigurationSettingsHandler;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Service\Settings\LlmSettingsHandler;
use OCA\OpenRegister\Service\Settings\ObjectRetentionHandler;
use OCA\OpenRegister\Service\Settings\SearchBackendHandler;
use OCA\OpenRegister\Service\Settings\ValidationOperationsHandler;
use OCA\OpenRegister\Service\Settings\SettingsOperationHandlers;
use OCA\OpenRegister\Service\Settings\SettingsStoreHandlers;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\SettingsPlatform;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\SettingsService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\SettingsOperationHandlers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Settings\SettingsStoreHandlers::class)]
class SettingsServiceCoverageTest extends TestCase {

	/**
	 * Build the service with mocked handlers.
	 *
	 * @param LoggerInterface|null        $logger    The logger, or a fresh mock
	 * @param IDBConnection|null          $db        The database, or a fresh mock
	 * @param FileSettingsHandler|null    $files     The file settings handler, or a fresh mock
	 * @param ObjectRetentionHandler|null $retention The retention handler, or a fresh mock
	 *
	 * @return SettingsService
	 */
	private function makeService(
		?LoggerInterface $logger=null,
		?IDBConnection $db=null,
		?FileSettingsHandler $files=null,
		?ObjectRetentionHandler $retention=null
	): SettingsService {
		return new SettingsService(
			platform: new SettingsPlatform(config: $this->createMock(IConfig::class), logger: ($logger ?? $this->createMock(LoggerInterface::class)), db: ($db ?? $this->createMock(IDBConnection::class))),
			container: null,
			stores: new SettingsStoreHandlers(
				llm: $this->createMock(LlmSettingsHandler::class),
				file: ($files ?? $this->createMock(FileSettingsHandler::class)),
				retention: ($retention ?? $this->createMock(ObjectRetentionHandler::class)),
				configuration: $this->createMock(ConfigurationSettingsHandler::class)
			),
			operations: new SettingsOperationHandlers(
				validation: $this->createMock(ValidationOperationsHandler::class),
				searchBackend: $this->createMock(SearchBackendHandler::class),
				cache: $this->createMock(CacheSettingsHandler::class)
			)
		);
	}//end makeService()

	/**
	 * The OpenAnonymiser password comes from the file settings handler.
	 *
	 * @return void
	 */
	public function testOpenAnonymiserPasswordIsReadFromTheFileHandler(): void {
		$files = $this->createMock(FileSettingsHandler::class);
		$files->expects($this->once())->method('getOpenAnonymiserPassword')->willReturn('s3cret');

		$service = $this->makeService(files: $files);

		$this->assertSame('s3cret', $service->getOpenAnonymiserPassword());
	}//end testOpenAnonymiserPasswordIsReadFromTheFileHandler()

	/**
	 * The archival settings come from the retention handler.
	 *
	 * @return void
	 */
	public function testArchivalSettingsAreReadFromTheRetentionHandler(): void {
		$retention = $this->createMock(ObjectRetentionHandler::class);
		$retention->expects($this->once())->method('getArchivalSettingsOnly')->willReturn(['enabled' => true]);

		$service = $this->makeService(retention: $retention);

		$this->assertSame(['enabled' => true], $service->getArchivalSettingsOnly());
	}//end testArchivalSettingsAreReadFromTheRetentionHandler()

	/**
	 * When even the fallback path fails, getStats() logs and answers an error array.
	 *
	 * @return void
	 */
	public function testGetStatsAnswersAnErrorWhenTheFallbackPathThrows(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new \RuntimeException('db down'));

		$messages = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			static function (string $message, array $context=[]) use (&$messages): void {
				$messages[] = [$message, ($context['error'] ?? null)];
				if ($message === '[SettingsService] Failed to load database statistics') {
					throw new \RuntimeException('log sink full');
				}
			}
		);

		$service = $this->makeService(logger: $logger, db: $db);

		$this->assertSame(
			['error' => 'Failed to retrieve stats', 'message' => 'log sink full'],
			$service->getStats()
		);
		$this->assertSame(
			[
				['[SettingsService] Failed to load database statistics', 'db down'],
				['[SettingsService] Failed to retrieve stats', 'log sink full'],
			],
			$messages
		);
	}//end testGetStatsAnswersAnErrorWhenTheFallbackPathThrows()
}//end class
