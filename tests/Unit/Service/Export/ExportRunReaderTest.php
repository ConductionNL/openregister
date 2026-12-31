<?php

/**
 * Reading export runs: who may download one and why a run is gone, the list a viewer sees with expired runs named as such, counting a download, and the sweep's batch size.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Export\ExportRunReader;
use OCA\OpenRegister\Service\Export\ExportRunViewer;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotPermittedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/data-import-export/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunSweeper::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunViewer::class)]
#[UsesClass(\OCA\OpenRegister\Db\ExportRun::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[CoversClass(\OCA\OpenRegister\Service\Export\ExportRunReader::class)]
final class ExportRunReaderTest extends TestCase {

	private const NOW = '2026-12-26T12:00:00Z';

	/**
	 * The export run mapper.
	 *
	 * @var ExportRunMapper&MockObject
	 */
	private ExportRunMapper&MockObject $mapper;

	/**
	 * The root folder.
	 *
	 * @var IRootFolder&MockObject
	 */
	private IRootFolder&MockObject $root;

	private ExportRunReader $reader;

	/**
	 * Build the reader with the clock fixed at NOW.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper = $this->createMock(ExportRunMapper::class);
		$this->root = $this->createMock(IRootFolder::class);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime(self::NOW));

		$this->reader = new ExportRunReader(
			mapper: $this->mapper,
			rootFolder: $this->root,
			time: $time,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * A run owned by `alice`, with file 5, expiring at the given time (or kept when null).
	 *
	 * @param string|null $expiresAt When the run expires.
	 * @param string $status The stored status.
	 *
	 * @return ExportRun
	 */
	private function exportRun(?string $expiresAt = '2027-01-01T00:00:00Z', string $status = ExportRun::STATUS_AVAILABLE): ExportRun {
		$run = new ExportRun();
		$run->setUuid('run-1');
		$run->setActor('alice');
		$run->setFileId(5);
		$run->setStatus($status);
		if ($expiresAt !== null) {
			$run->setExpiresAt(new DateTime($expiresAt));
		}

		return $run;
	}//end exportRun()

	/**
	 * Make alice's folder hold the given nodes for file 5.
	 *
	 * @param array<int, mixed> $nodes The nodes `getById(5)` returns.
	 *
	 * @return void
	 */
	private function aliceFolderHolds(array $nodes): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->with(5)->willReturn($nodes);
		$this->root->method('getUserFolder')->with('alice')->willReturn($folder);
	}//end aliceFolderHolds()

	/**
	 * An unknown run, and another actor's run for a viewer who does not see every run, are 404.
	 *
	 * @return void
	 */
	public function testOpenForDownloadHidesUnknownAndForeignRuns(): void {
		$this->mapper->method('findByUuid')->willReturnCallback(
			fn (string $uuid): ExportRun => $uuid === 'run-1' ? $this->exportRun() : throw new DoesNotExistException('none')
		);

		$this->assertSame(404, $this->reader->openForDownload(uuid: 'nope', viewer: new ExportRunViewer(actor: 'alice'))['status']);
		$this->assertSame(404, $this->reader->openForDownload(uuid: 'run-1', viewer: new ExportRunViewer(actor: 'bob'))['status']);
		$this->assertSame('No export with this id.', $this->reader->openForDownload(uuid: 'run-1', viewer: new ExportRunViewer(actor: 'bob'))['error']);
	}//end testOpenForDownloadHidesUnknownAndForeignRuns()

	/**
	 * The owner, and a viewer who sees every run, get the run and its file.
	 *
	 * @return void
	 */
	public function testOpenForDownloadServesOwnerAndAdmin(): void {
		$run = $this->exportRun();
		$file = $this->createMock(File::class);
		$this->mapper->method('findByUuid')->willReturn($run);
		$this->aliceFolderHolds(nodes: [$this->createMock(Folder::class), $file]);

		$this->assertSame(['status' => 200, 'run' => $run, 'file' => $file], $this->reader->openForDownload(uuid: 'run-1', viewer: new ExportRunViewer(actor: 'alice')));
		$this->assertSame(200, $this->reader->openForDownload(uuid: 'run-1', viewer: new ExportRunViewer(actor: 'admin', seesEveryRun: true))['status']);
	}//end testOpenForDownloadServesOwnerAndAdmin()

	/**
	 * A run past its expiry is gone even before the sweep marked it, and so is one marked expired.
	 *
	 * @return void
	 */
	public function testOpenForDownloadOfExpiredRunIsGone(): void {
		$expired = 'This export has expired. Its file was removed; the record stays.';

		$this->mapper->method('findByUuid')->willReturnOnConsecutiveCalls(
			$this->exportRun(expiresAt: self::NOW),
			$this->exportRun(expiresAt: null, status: ExportRun::STATUS_EXPIRED)
		);
		$viewer = new ExportRunViewer(actor: 'alice');

		$this->assertSame(['status' => 410, 'error' => $expired], $this->reader->openForDownload(uuid: 'run-1', viewer: $viewer));
		$this->assertSame(['status' => 410, 'error' => $expired], $this->reader->openForDownload(uuid: 'run-1', viewer: $viewer));
	}//end testOpenForDownloadOfExpiredRunIsGone()

	/**
	 * A run that left no file, or has no actor to own it, is gone.
	 *
	 * @return void
	 */
	public function testOpenForDownloadOfRunWithoutFileIsGone(): void {
		$withoutFile = $this->exportRun();
		$withoutFile->setFileId(null);
		$withoutActor = $this->exportRun();
		$withoutActor->setActor('');
		$this->mapper->method('findByUuid')->willReturnOnConsecutiveCalls($withoutFile, $withoutActor);

		$handedOver = ['status' => 410, 'error' => 'This export was handed over directly and left no file to download.'];
		$this->assertSame($handedOver, $this->reader->openForDownload(uuid: 'run-1', viewer: new ExportRunViewer(actor: 'alice')));
		$this->assertSame($handedOver, $this->reader->openForDownload(uuid: 'run-1', viewer: new ExportRunViewer(actor: 'admin', seesEveryRun: true)));
	}//end testOpenForDownloadOfRunWithoutFileIsGone()

	/**
	 * A file no longer among the owner's files, or a folder that cannot be read, is gone.
	 *
	 * @return void
	 */
	public function testOpenForDownloadOfMissingFileIsGone(): void {
		$this->mapper->method('findByUuid')->willReturn($this->exportRun());
		$this->aliceFolderHolds(nodes: [$this->createMock(Folder::class)]);

		$this->assertSame(
			['status' => 410, 'error' => 'The file of this export is no longer in its owner\'s files.'],
			$this->reader->openForDownload(uuid: 'run-1', viewer: new ExportRunViewer(actor: 'alice'))
		);
	}//end testOpenForDownloadOfMissingFileIsGone()

	/**
	 * An unreadable user folder is treated as a missing file.
	 *
	 * @return void
	 */
	public function testOpenForDownloadWithUnreadableFolderIsGone(): void {
		$this->mapper->method('findByUuid')->willReturn($this->exportRun());
		$this->root->method('getUserFolder')->willThrowException(new NotPermittedException('no'));

		$this->assertSame(410, $this->reader->openForDownload(uuid: 'run-1', viewer: new ExportRunViewer(actor: 'alice'))['status']);
	}//end testOpenForDownloadWithUnreadableFolderIsGone()

	/**
	 * A viewer without an actor sees nothing and the mapper is not asked.
	 *
	 * @return void
	 */
	public function testListVisibleWithoutActorIsEmpty(): void {
		$this->mapper->expects($this->never())->method('listForActor');

		$this->assertSame([], $this->reader->listVisible(viewer: new ExportRunViewer(actor: null), query: new ListQuery()));
		$this->assertSame([], $this->reader->listVisible(viewer: new ExportRunViewer(actor: ''), query: new ListQuery()));
	}//end testListVisibleWithoutActorIsEmpty()

	/**
	 * A viewer lists their own runs, an admin every run; the page starts at offset 0 when none is given and keeps the filters.
	 *
	 * @return void
	 */
	public function testListVisibleScopesTheMapperQuery(): void {
		$calls = [];
		$this->mapper->method('listForActor')->willReturnCallback(
			function (?string $actor, ListQuery $query) use (&$calls): array {
				$calls[] = [$actor, $query->limit, $query->offset, $query->filters];
				return [];
			}
		);

		$this->reader->listVisible(viewer: new ExportRunViewer(actor: 'alice'), query: new ListQuery(limit: 5, filters: ['format' => 'csv']));
		$this->reader->listVisible(viewer: new ExportRunViewer(actor: 'admin', seesEveryRun: true), query: new ListQuery(limit: 7, offset: 14));

		$this->assertSame([['alice', 5, 0, ['format' => 'csv']], [null, 7, 14, []]], $calls);
	}//end testListVisibleScopesTheMapperQuery()

	/**
	 * A listed run says whether it expired and can be downloaded; one past its expiry shows the expired status.
	 *
	 * @return void
	 */
	public function testListVisibleNamesExpiredRuns(): void {
		$withoutFile = $this->exportRun();
		$withoutFile->setFileId(null);
		$this->mapper->method('listForActor')->willReturn([
			$this->exportRun(),
			$this->exportRun(expiresAt: '2026-12-01T00:00:00Z'),
			$this->exportRun(expiresAt: null, status: ExportRun::STATUS_EXPIRED),
			$withoutFile,
		]);

		$rows = $this->reader->listVisible(viewer: new ExportRunViewer(actor: 'alice'), query: new ListQuery());

		$this->assertSame(
			[
				[false, true, ExportRun::STATUS_AVAILABLE],
				[true, false, ExportRun::STATUS_EXPIRED],
				[true, false, ExportRun::STATUS_EXPIRED],
				[false, false, ExportRun::STATUS_AVAILABLE],
			],
			array_map(fn (array $row): array => [$row['expired'], $row['downloadable'], $row['status']], $rows)
		);
		$this->assertSame('run-1', $rows[0]['uuid']);
	}//end testListVisibleNamesExpiredRuns()

	/**
	 * Counting a download adds one, stamps the update time, and writes the run; an unknown run counts nothing.
	 *
	 * @return void
	 */
	public function testCountDownload(): void {
		$run = $this->exportRun();
		$run->setDownloadCount(2);
		$this->mapper->method('findByUuid')->willReturnCallback(
			fn (string $uuid): ExportRun => $uuid === 'run-1' ? $run : throw new DoesNotExistException('none')
		);
		$this->mapper->expects($this->once())->method('update')->with($run)->willReturnArgument(0);

		$this->assertNull($this->reader->countDownload(uuid: 'nope'));
		$counted = $this->reader->countDownload(uuid: 'run-1');

		$this->assertSame($run, $counted);
		$this->assertSame(3, $run->getDownloadCount());
		$this->assertSame((new DateTimeImmutable(self::NOW))->getTimestamp(), $run->getUpdated()->getTimestamp());
	}//end testCountDownload()

	/**
	 * The sweep asks for the default batch, or the given limit, of runs due at the current time.
	 *
	 * @return void
	 */
	public function testSweepUsesTheBatchSize(): void {
		$limits = [];
		$this->mapper->method('findDueForSweep')->willReturnCallback(
			function (DateTime $now, int $limit) use (&$limits): array {
				$limits[] = [$now->getTimestamp(), $limit];
				return [];
			}
		);

		$this->assertSame(0, $this->reader->sweep());
		$this->assertSame(0, $this->reader->sweep(limit: 3));

		$now = (new DateTimeImmutable(self::NOW))->getTimestamp();
		$this->assertSame([[$now, ExportRunReader::SWEEP_BATCH], [$now, 3]], $limits);
		$this->assertSame(100, ExportRunReader::SWEEP_BATCH);
	}//end testSweepUsesTheBatchSize()
}//end class
