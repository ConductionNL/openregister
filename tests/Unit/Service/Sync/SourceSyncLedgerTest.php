<?php

/**
 * SourceSyncLedgerTest
 *
 * The source lookup a harvest starts from and the last sync it records.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use DateTime;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SourceMapperInterface;
use OCA\OpenRegister\Service\Sync\SourceSyncLedger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Sync\SourceSyncLedger::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
final class SourceSyncLedgerTest extends TestCase {

	/**
	 * The sources.
	 *
	 * @var SourceMapperInterface&MockObject
	 */
	private SourceMapperInterface $sources;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The ledger under test.
	 *
	 * @var SourceSyncLedger
	 */
	private SourceSyncLedger $ledger;

	/**
	 * Build the ledger over mocked sources and logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->sources = $this->createMock(originalClassName: SourceMapperInterface::class);
		$this->logger  = $this->createMock(originalClassName: LoggerInterface::class);
		$this->ledger  = new SourceSyncLedger(sources: $this->sources, logger: $this->logger);
	}//end setUp()

	/**
	 * The lookup asks the mapper for the source across every organisation.
	 *
	 * @return void
	 */
	public function testFindReadsTheSourceForTheSystem(): void {
		$source = new Source();
		$this->sources->expects($this->once())->method('findForSystem')->with('src-1')->willReturn($source);

		$this->assertSame(expected: $source, actual: $this->ledger->find(sourceId: 'src-1'));
	}//end testFindReadsTheSourceForTheSystem()

	/**
	 * A source that does not exist is null.
	 *
	 * @return void
	 */
	public function testFindAnswersNullForAMissingSource(): void {
		$this->sources->method('findForSystem')->willReturn(null);

		$this->assertNull(actual: $this->ledger->find(sourceId: 'gone'));
	}//end testFindAnswersNullForAMissingSource()

	/**
	 * Recording writes the status and the date on the source.
	 *
	 * @return void
	 */
	public function testRecordWritesTheStatusAndDate(): void {
		$source = new Source();
		$before = new DateTime();
		$this->sources->expects($this->once())->method('update')->with($source)->willReturn($source);
		$this->logger->expects($this->never())->method('warning');

		$this->ledger->record(source: $source, status: 'partial');

		$this->assertSame(expected: 'partial', actual: $source->getLastSyncStatus());
		$this->assertGreaterThanOrEqual(expected: $before->getTimestamp(), actual: $source->getLastSyncDate()->getTimestamp());
	}//end testRecordWritesTheStatusAndDate()

	/**
	 * A failed write is logged and not thrown.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsLoggedNotThrown(): void {
		$source = new Source();
		$source->setUuid('src-uuid');
		$this->sources->method('update')->willThrowException(new RuntimeException('database gone'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains(string: 'src-uuid: database gone'));

		$this->ledger->record(source: $source, status: 'failed');

		$this->assertSame(expected: 'failed', actual: $source->getLastSyncStatus());
	}//end testAFailedWriteIsLoggedNotThrown()
}//end class
