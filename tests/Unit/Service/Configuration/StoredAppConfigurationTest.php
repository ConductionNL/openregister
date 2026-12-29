<?php

/**
 * Unit tests for StoredAppConfiguration: which stored Configuration an app import updates.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use Exception;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Service\Configuration\StoredAppConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Locks the order of the two lookups and what a failed one means.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(StoredAppConfiguration::class)]
#[UsesClass(AppImport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
final class StoredAppConfigurationTest extends TestCase
{

	/** @var ConfigurationMapperInterface&MockObject The configuration mapper double. */
	private ConfigurationMapperInterface&MockObject $mapper;

	/** @var StoredAppConfiguration The class under test. */
	private StoredAppConfiguration $stored;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(ConfigurationMapperInterface::class);
		$this->stored = new StoredAppConfiguration(configurationMapper: $this->mapper, logger: new NullLogger());
	}//end setUp()

	private static function configuration(int $id): Configuration {
		$configuration = new Configuration();
		$configuration->setId($id);
		$configuration->setVersion('1.0.0');
		return $configuration;
	}//end configuration()

	private static function import(?string $sourceUrl): AppImport {
		$data = [];
		if ($sourceUrl !== null) {
			$data['x-openregister'] = ['sourceUrl' => $sourceUrl];
		}

		return new AppImport(appId: 'zaakapp', data: $data, version: '2.0.0', force: false);
	}//end import()

	public function testTheConfigurationWithTheSourceUrlWins(): void {
		$bySource = self::configuration(7);
		$this->mapper->expects($this->once())->method('findBySourceUrl')->with('https://example.org/app.json', true)->willReturn($bySource);
		$this->mapper->expects($this->never())->method('findByApp');

		$this->assertSame($bySource, $this->stored->findAppConfiguration(import: self::import('https://example.org/app.json')));
	}//end testTheConfigurationWithTheSourceUrlWins()

	public function testWithoutAMatchOnTheSourceUrlTheAppsFirstConfigurationIsUsed(): void {
		$first = self::configuration(5);
		$this->mapper->method('findBySourceUrl')->willReturnOnConsecutiveCalls(null, $this->throwException(new Exception('no table')));
		$this->mapper->expects($this->exactly(3))->method('findByApp')->with('zaakapp', 50, 0, true)->willReturn([$first, self::configuration(6)]);

		$this->assertSame($first, $this->stored->findAppConfiguration(import: self::import('https://example.org/app.json')));
		$this->assertSame($first, $this->stored->findAppConfiguration(import: self::import('https://example.org/app.json')));
		$this->assertSame($first, $this->stored->findAppConfiguration(import: self::import(null)));
	}//end testWithoutAMatchOnTheSourceUrlTheAppsFirstConfigurationIsUsed()

	public function testNoStoredConfigurationOrAFailedLookupGivesNull(): void {
		$this->mapper->method('findByApp')->willReturnOnConsecutiveCalls([], $this->throwException(new Exception('no table')));

		$this->assertNull($this->stored->findAppConfiguration(import: self::import(null)));
		$this->assertNull($this->stored->findAppConfigurationByApp(import: self::import(null)));
	}//end testNoStoredConfigurationOrAFailedLookupGivesNull()
}//end class
