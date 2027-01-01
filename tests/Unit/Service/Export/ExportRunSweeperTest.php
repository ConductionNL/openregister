<?php

/**
 * ExportRunSweeper: an expired export run loses its file and is marked expired, even when the file is already gone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapper;
use OCA\OpenRegister\Service\Export\ExportRunSweeper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Db\ExportRun::class)]
#[CoversClass(\OCA\OpenRegister\Service\Export\ExportRunSweeper::class)]
final class ExportRunSweeperTest extends TestCase {

	/** @var ExportRunMapper&MockObject */
	private ExportRunMapper $mapper;

	/** @var IRootFolder&MockObject */
	private IRootFolder $root;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * Fresh doubles for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper = $this->createMock(ExportRunMapper::class);
		$this->root   = $this->createMock(IRootFolder::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The sweeper, with the clock at 2027-01-15 10:00 UTC.
	 *
	 * @return ExportRunSweeper
	 */
	private function sweeper(): ExportRunSweeper {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2027-01-15T10:00:00Z'));

		return new ExportRunSweeper(mapper: $this->mapper, rootFolder: $this->root, time: $time, logger: $this->logger);
	}//end sweeper()

	/**
	 * An available export run.
	 *
	 * @param string      $uuid   The uuid
	 * @param int|null    $fileId Its file
	 * @param string|null $actor  Who exported it
	 *
	 * @return ExportRun
	 */
	private function exportRun(string $uuid, ?int $fileId, ?string $actor): ExportRun {
		$run = new ExportRun();
		$run->setUuid($uuid);
		$run->setFileId($fileId);
		$run->setFilePath('/exports/' . $uuid . '.csv');
		$run->setActor($actor);
		$run->setStatus(ExportRun::STATUS_AVAILABLE);

		return $run;
	}//end run()

	/**
	 * Due runs lose their file, are marked expired at the clock's time, and are counted.
	 *
	 * @return void
	 */
	public function testDueRunsAreExpiredAndTheirFileDeleted(): void {
		$withFile = $this->exportRun(uuid: 'a', fileId: 41, actor: 'alice');
		$noFile   = $this->exportRun(uuid: 'b', fileId: null, actor: 'bob');
		$noActor  = $this->exportRun(uuid: 'c', fileId: 43, actor: '');
		$this->mapper->expects($this->once())->method('findDueForSweep')
			->with($this->callback(static fn (DateTime $now): bool => $now->getTimestamp() === 1800007200), 25)
			->willReturn([$withFile, $noFile, $noActor]);
		$this->mapper->expects($this->exactly(3))->method('update');

		$file   = $this->createMock(File::class);
		$file->expects($this->once())->method('delete');
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->with(41)->willReturn([$file, 'not a node', new \stdClass()]);
		$this->root->expects($this->once())->method('getUserFolder')->with('alice')->willReturn($folder);
		$this->logger->expects($this->never())->method('debug');

		$this->assertSame(3, $this->sweeper()->sweep(limit: 25));

		foreach ([$withFile, $noFile, $noActor] as $run) {
			$this->assertSame(ExportRun::STATUS_EXPIRED, $run->getStatus());
			$this->assertNull($run->getFileId());
			$this->assertNull($run->getFilePath());
			$this->assertSame(1800007200, $run->getUpdated()->getTimestamp());
		}
	}//end testDueRunsAreExpiredAndTheirFileDeleted()

	/**
	 * A file that is already gone is logged at debug and the run is still marked expired.
	 *
	 * @return void
	 */
	public function testMissingFileStillExpiresTheRun(): void {
		$run = $this->exportRun(uuid: 'a', fileId: 41, actor: 'alice');
		$this->mapper->method('findDueForSweep')->willReturn([$run]);
		$this->mapper->expects($this->once())->method('update')->with($run);
		$this->root->method('getUserFolder')->willThrowException(new NotFoundException('gone'));
		$this->logger->expects($this->once())->method('debug')->with('[ExportRunRecorder] Nothing to delete for an expired export run');

		$this->assertSame(1, $this->sweeper()->sweep(limit: 10));
		$this->assertSame(ExportRun::STATUS_EXPIRED, $run->getStatus());
	}//end testMissingFileStillExpiresTheRun()

	/**
	 * A run the mapper cannot update is logged and not counted; the others still are.
	 *
	 * @return void
	 */
	public function testFailedUpdateIsNotCounted(): void {
		$failing = $this->exportRun(uuid: 'fails', fileId: null, actor: null);
		$fine    = $this->exportRun(uuid: 'fine', fileId: null, actor: null);
		$this->mapper->method('findDueForSweep')->willReturn([$failing, $fine]);
		$this->mapper->method('update')->willReturnCallback(
			static function (ExportRun $run): ExportRun {
				if ($run->getUuid() === 'fails') {
					throw new RuntimeException('db down');
				}

				return $run;
			}
		);
		$this->logger->expects($this->once())->method('warning')->with(
			'[ExportRunRecorder] Could not mark an expired export run',
			$this->callback(static fn (array $context): bool => $context['uuid'] === 'fails' && $context['error'] === 'db down')
		);

		$this->assertSame(1, $this->sweeper()->sweep(limit: 10));
	}//end testFailedUpdateIsNotCounted()

	/**
	 * Nothing due sweeps nothing.
	 *
	 * @return void
	 */
	public function testNothingDue(): void {
		$this->mapper->method('findDueForSweep')->willReturn([]);
		$this->mapper->expects($this->never())->method('update');

		$this->assertSame(0, $this->sweeper()->sweep(limit: 10));
	}//end testNothingDue()
}//end class
