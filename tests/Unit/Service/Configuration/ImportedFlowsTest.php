<?php

/**
 * Unit tests for ImportedFlows.
 *
 * @category Test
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
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Kernel\Contracts\ConfigurationFlowTransferInterface;
use OCA\OpenRegister\Service\Configuration\ImportedFlows;
use OCA\OpenRegister\Service\Configuration\ImportRun;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each flow entry reaches the transfer once, and a failing entry is counted
 * as skipped without stopping the rest.
 */
class ImportedFlowsTest extends TestCase {

	private ConfigurationFlowTransferInterface&MockObject $transfer;

	private LoggerInterface&MockObject $logger;

	private ImportedFlows $flows;

	/**
	 * Build the importer with a mocked transfer and logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->transfer = $this->createMock(ConfigurationFlowTransferInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->flows = new ImportedFlows(flowTransfer: $this->transfer, logger: $this->logger);
	}//end setUp()

	/**
	 * An import run for organisation org-1, owned by alice.
	 *
	 * @param bool $force Whether the import is forced.
	 *
	 * @return ImportRun
	 */
	private static function importRun(bool $force): ImportRun {
		$configuration = new Configuration();
		$configuration->setOrganisation('org-1');

		$run = new ImportRun(data: [], configuration: $configuration);
		$run->owner = 'alice';
		$run->force = $force;
		$run->result = ['flows' => [], 'skipped' => ['flows' => 0]];

		return $run;
	}//end importRun()

	/**
	 * An unforced import uses importFlow, with the string key as uuid when the entry has none.
	 *
	 * @return void
	 */
	public function testAnUnforcedImportUsesImportFlowWithTheKeyAsUuid(): void {
		$flow = new Flow();
		$this->transfer->expects($this->never())->method('reimportFlow');
		$this->transfer->expects($this->once())->method('importFlow')
			->with(['name' => 'Intake', 'uuid' => 'flow-1'], 'alice', 'org-1')
			->willReturn($flow);

		$run = self::importRun(force: false);
		$this->flows->import(run: $run, flows: ['flow-1' => ['name' => 'Intake']]);

		self::assertSame([$flow], $run->result['flows']);
		self::assertSame(0, $run->result['skipped']['flows']);
	}//end testAnUnforcedImportUsesImportFlowWithTheKeyAsUuid()

	/**
	 * A forced import uses reimportFlow; an entry's own uuid wins over its key, and a numeric key adds none.
	 *
	 * @return void
	 */
	public function testAForcedImportUsesReimportFlowAndKeepsAnOwnUuid(): void {
		$seen = [];
		$this->transfer->expects($this->never())->method('importFlow');
		$this->transfer->expects($this->exactly(2))->method('reimportFlow')->willReturnCallback(
			static function (array $data) use (&$seen): ?object {
				$seen[] = $data;
				return null;
			}
		);

		$run = self::importRun(force: true);
		$this->flows->import(run: $run, flows: ['key' => ['uuid' => 'own'], 0 => ['name' => 'No key']]);

		self::assertSame([['uuid' => 'own'], ['name' => 'No key']], $seen);
		self::assertSame([], $run->result['flows'], 'A flow the transfer skipped is not listed.');
	}//end testAForcedImportUsesReimportFlowAndKeepsAnOwnUuid()

	/**
	 * A failing entry is logged and counted as skipped, and the next entry is still imported.
	 *
	 * @return void
	 */
	public function testAFailingEntryIsSkippedAndTheNextOneStillRuns(): void {
		$flow = new Flow();
		$this->transfer->method('importFlow')->willReturnCallback(
			static function (array $data) use ($flow): object {
				if ($data['uuid'] === 'broken') {
					throw new Exception('graph refused');
				}

				return $flow;
			}
		);
		$this->logger->expects($this->once())->method('error')->with(
			'[ImportHandler] Failed to import flow',
			$this->callback(
				static fn (array $context): bool => $context['flowKey'] === 'broken' && $context['error'] === 'graph refused'
			)
		);

		$run = self::importRun(force: false);
		$this->flows->import(run: $run, flows: ['broken' => [], 'fine' => []]);

		self::assertSame([$flow], $run->result['flows']);
		self::assertSame(1, $run->result['skipped']['flows']);
	}//end testAFailingEntryIsSkippedAndTheNextOneStillRuns()

	/**
	 * The start and the end of the import are logged with the counts.
	 *
	 * @return void
	 */
	public function testTheStartAndEndAreLoggedWithTheirCounts(): void {
		$this->transfer->method('importFlow')->willReturn(new Flow());
		$logged = [];
		$this->logger->method('debug')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[$message] = $context;
			}
		);

		$this->flows->import(run: self::importRun(force: false), flows: ['a' => [], 'b' => []]);

		self::assertSame(2, $logged['[ImportHandler] Starting flow import']['totalFlows']);
		self::assertSame(2, $logged['[ImportHandler] Flow import completed']['importedCount']);
	}//end testTheStartAndEndAreLoggedWithTheirCounts()
}//end class
