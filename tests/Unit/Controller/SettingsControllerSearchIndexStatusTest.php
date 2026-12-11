<?php

/**
 * The wire contract of GET /api/settings/search-index.
 *
 * This is the one endpoint an administrator reads to learn the state of the
 * indexes behind object search, and the one `occ openregister:tables:search-index
 * status` mirrors. Its response shape is the contract: a caller that renders
 * `indexCount` or reads `lastRun` breaks silently if a key is renamed, so the
 * keys are asserted by name and the counts are asserted against the inventory
 * they summarise.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\SettingsControllerFactory;
use Exception;
use OCA\OpenRegister\Controller\SettingsController;
use OCA\OpenRegister\Search\Service\Search\SearchIndexMaintenance;
use OCA\OpenRegister\Search\Service\Search\SearchIndexMaintenanceInterface;
use OCA\OpenRegister\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * SettingsController::getSearchIndexStatus(), answered and refused.
 */
class SettingsControllerSearchIndexStatusTest extends TestCase {

	/**
	 * A controller whose container hands out the given maintenance service.
	 *
	 * @param SearchIndexMaintenance $maintenance The service the endpoint reads.
	 *
	 * @return SettingsController The controller under test.
	 */
	private function controllerWith(SearchIndexMaintenance $maintenance): SettingsController {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')
			->with(SearchIndexMaintenanceInterface::class)
			->willReturn($maintenance);

		return SettingsControllerFactory::create(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			config: $this->createMock(IAppConfig::class),
			db: $this->createMock(IDBConnection::class),
			container: $container,
			settingsService: $this->createMock(SettingsService::class),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end controllerWith()

	/**
	 * The inventory, the platform answer and the last run arrive under their names.
	 *
	 * @return void
	 */
	public function testTheStatusCarriesTheInventoryAndTheLastRun(): void {
		$lastRun = ['finishedAt' => '2026-09-16T08:00:00+00:00', 'created' => 2, 'failed' => 0];

		$maintenance = $this->createMock(SearchIndexMaintenance::class);
		$maintenance->method('supportsConcurrentRebuild')->willReturn(true);
		$maintenance->method('tablesInScope')->willReturn(['oc_openregister_table_1_2', 'oc_openregister_table_1_3']);
		$maintenance->method('indexNamesFor')->willReturn(
			[
				'oc_openregister_table_1_2' => ['idx_a', 'idx_b'],
				'oc_openregister_table_1_3' => ['idx_c'],
			]
		);
		$maintenance->method('lastRun')->willReturn($lastRun);

		$response = $this->controllerWith(maintenance: $maintenance)->getSearchIndexStatus();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			[
				'concurrentRebuildSupported' => true,
				'tables' => [
					'oc_openregister_table_1_2' => ['idx_a', 'idx_b'],
					'oc_openregister_table_1_3' => ['idx_c'],
				],
				'tableCount' => 2,
				'indexCount' => 3,
				'lastRun' => $lastRun,
			],
			$response->getData()
		);
	}//end testTheStatusCarriesTheInventoryAndTheLastRun()

	/**
	 * The row counts arrive beside the inventory, under their own names.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-the-search-index-status-names-how-many-rows-it-covers
	 */
	public function testTheStatusCarriesTheRowCounts(): void {
		$maintenance = $this->createMock(SearchIndexMaintenance::class);
		$maintenance->method('tablesInScope')->willReturn([]);
		$maintenance->method('indexNamesFor')->willReturn([]);
		$maintenance->method('lastRun')->willReturn([]);
		$maintenance->method('rowCounts')->willReturn(['rowsInTables' => 44320, 'indexed' => ['cases' => 12418, 'documents' => 31902]]);

		$data = $this->controllerWith(maintenance: $maintenance)->getSearchIndexStatus()->getData();

		$this->assertSame(44320, $data['rowsInTables']);
		$this->assertSame(['cases' => 12418, 'documents' => 31902], $data['indexed']);
		$this->assertSame([], $data['lastRun']);
	}//end testTheStatusCarriesTheRowCounts()

	/**
	 * Before the first rebuild the counts are zero and lastRun is empty, not missing.
	 *
	 * A caller that reads `lastRun` must find the key on a fresh instance too.
	 *
	 * @return void
	 */
	public function testAFreshInstanceAnswersWithEmptyValuesRatherThanMissingKeys(): void {
		$maintenance = $this->createMock(SearchIndexMaintenance::class);
		$maintenance->method('supportsConcurrentRebuild')->willReturn(false);
		$maintenance->method('tablesInScope')->willReturn([]);
		$maintenance->method('indexNamesFor')->willReturn([]);
		$maintenance->method('lastRun')->willReturn([]);

		$data = $this->controllerWith(maintenance: $maintenance)->getSearchIndexStatus()->getData();

		$this->assertSame(false, $data['concurrentRebuildSupported']);
		$this->assertSame([], $data['tables']);
		$this->assertSame(0, $data['tableCount']);
		$this->assertSame(0, $data['indexCount']);
		$this->assertSame([], $data['lastRun']);
	}//end testAFreshInstanceAnswersWithEmptyValuesRatherThanMissingKeys()

	/**
	 * An inventory that cannot be read is a 500 naming the error.
	 *
	 * @return void
	 */
	public function testAnUnreadableInventoryIsA500NamingTheError(): void {
		$maintenance = $this->createMock(SearchIndexMaintenance::class);
		$maintenance->method('supportsConcurrentRebuild')->willReturn(true);
		$maintenance->method('tablesInScope')->willThrowException(new Exception('information_schema is unreachable'));

		$response = $this->controllerWith(maintenance: $maintenance)->getSearchIndexStatus();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'information_schema is unreachable'], $response->getData());
	}//end testAnUnreadableInventoryIsA500NamingTheError()
}//end class
