<?php

/**
 * Unit tests for ExportRunWriter.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapper;
use OCA\OpenRegister\Service\Export\ExportRunContent;
use OCA\OpenRegister\Service\Export\ExportRunFile;
use OCA\OpenRegister\Service\Export\ExportRunOrigin;
use OCA\OpenRegister\Service\Export\ExportRunWriter;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ExportRunWriter: recording an export run, its retention and appending rows to an open run.
 */
class ExportRunWriterTest extends TestCase {

	/**
	 * The fixed clock time, 2026-12-26T12:00:00Z.
	 *
	 * @var int
	 */
	private const NOW = 1798286400;

	/**
	 * The mapper.
	 *
	 * @var ExportRunMapper&MockObject
	 */
	private ExportRunMapper&MockObject $mapper;

	/**
	 * The writer under test.
	 *
	 * @var ExportRunWriter
	 */
	private ExportRunWriter $writer;

	/**
	 * Mock the mapper (insert and update hand the run back) and fix the clock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper = $this->createMock(ExportRunMapper::class);
		$this->mapper->method('insert')->willReturnArgument(0);
		$this->mapper->method('update')->willReturnArgument(0);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('@' . self::NOW));
		$this->writer = new ExportRunWriter(mapper: $this->mapper, time: $time);
	}

	/**
	 * Seconds from the fixed clock to $at.
	 *
	 * @param \DateTimeInterface|null $at The moment.
	 *
	 * @return int|null
	 */
	private function secondsAfterNow(?\DateTimeInterface $at): ?int {
		if ($at === null) {
			return null;
		}

		return $at->getTimestamp() - self::NOW;
	}

	/**
	 * A recorded run carries its origin, content and file, is available, and expires after the default week.
	 *
	 * @return void
	 */
	public function testRecordDescribesTheRun(): void {
		$this->mapper->expects($this->once())->method('insert');
		$run = $this->writer->record(
			new ExportRunOrigin(source: 'ui', actor: 'alice', profile: 'monthly'),
			[
				'content'          => new ExportRunContent(format: 'csv', rowCount: 12, registerName: 'CRM', schemaName: 'Person'),
				'file'             => new ExportRunFile(filename: 'p.csv', fileId: 9, filePath: '/exports/p.csv', downloadCount: 2),
				'retentionSeconds' => ExportRunWriter::DEFAULT_RETENTION_SECONDS,
			]
		);

		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $run->getUuid());
		$this->assertSame(ExportRun::STATUS_AVAILABLE, $run->getStatus());
		$this->assertSame('ui', $run->getSource());
		$this->assertSame('alice', $run->getActor());
		$this->assertSame('monthly', $run->getProfile());
		$this->assertSame('CRM', $run->getRegisterName());
		$this->assertSame('Person', $run->getSchemaName());
		$this->assertSame('csv', $run->getFormat());
		$this->assertSame(12, $run->getRowCount());
		$this->assertSame('p.csv', $run->getFilename());
		$this->assertSame(9, $run->getFileId());
		$this->assertSame('/exports/p.csv', $run->getFilePath());
		$this->assertSame(2, $run->getDownloadCount());
		$this->assertSame(ExportRunWriter::DEFAULT_RETENTION_SECONDS, $run->getRetentionSeconds());
		$this->assertSame(0, $this->secondsAfterNow($run->getProducedAt()));
		$this->assertSame(ExportRunWriter::DEFAULT_RETENTION_SECONDS, $this->secondsAfterNow($run->getExpiresAt()));
		$this->assertSame(0, $this->secondsAfterNow($run->getCreated()));
		$this->assertSame(0, $this->secondsAfterNow($run->getUpdated()));
	}

	/**
	 * A status in the origin is kept.
	 *
	 * @return void
	 */
	public function testAnOriginStatusIsKept(): void {
		$run = $this->writer->record(new ExportRunOrigin(source: 'api', actor: 'bob', status: ExportRun::STATUS_SERVED), ['content' => new ExportRunContent(format: 'json', rowCount: 0), 'file' => new ExportRunFile(), 'retentionSeconds' => ExportRunWriter::DEFAULT_RETENTION_SECONDS]);
		$this->assertSame(ExportRun::STATUS_SERVED, $run->getStatus());
	}

	/**
	 * Retention is clamped between one minute and ninety days; null means the run never expires.
	 *
	 * @return void
	 */
	public function testRetentionIsClamped(): void {
		$origin  = new ExportRunOrigin(source: 'ui', actor: 'alice');
		$content = new ExportRunContent(format: 'csv', rowCount: 1);

		$short = $this->writer->record($origin, ['content' => $content, 'file' => new ExportRunFile(), 'retentionSeconds' => 5]);
		$this->assertSame(60, $short->getRetentionSeconds());
		$this->assertSame(60, $this->secondsAfterNow($short->getExpiresAt()));

		$long = $this->writer->record($origin, ['content' => $content, 'file' => new ExportRunFile(), 'retentionSeconds' => 999999999]);
		$this->assertSame(ExportRunWriter::MAX_RETENTION_SECONDS, $long->getRetentionSeconds());

		$exact = $this->writer->record($origin, ['content' => $content, 'file' => new ExportRunFile(), 'retentionSeconds' => 3600]);
		$this->assertSame(3600, $this->secondsAfterNow($exact->getExpiresAt()));

		$forever = $this->writer->record($origin, ['content' => $content, 'file' => new ExportRunFile(), 'retentionSeconds' => null]);
		$this->assertNull($forever->getRetentionSeconds());
		$this->assertNull($forever->getExpiresAt());
	}

	/**
	 * Appending to a file without an open run records a new one-row run.
	 *
	 * @return void
	 */
	public function testAppendingWithoutAnOpenRunRecordsOne(): void {
		$this->mapper->expects($this->once())->method('findOpenForFile')->with(9)->willReturn(null);
		$this->mapper->expects($this->once())->method('insert');
		$run = $this->writer->recordAppended(new ExportRunOrigin(source: 'flow', actor: 'system'), ['format' => 'csv', 'file' => new ExportRunFile(fileId: 9), 'retentionSeconds' => 3600]);
		$this->assertSame(1, $run->getRowCount());
		$this->assertSame('csv', $run->getFormat());
		$this->assertSame(9, $run->getFileId());
		$this->assertSame(3600, $run->getRetentionSeconds());
	}

	/**
	 * Appending to a file with an open run grows that run by one row and touches it.
	 *
	 * @return void
	 */
	public function testAppendingToAnOpenRunGrowsIt(): void {
		$open = new ExportRun();
		$open->setRowCount(4);
		$this->mapper->method('findOpenForFile')->willReturn($open);
		$this->mapper->expects($this->never())->method('insert');
		$this->mapper->expects($this->once())->method('update')->with($open);

		$run = $this->writer->recordAppended(new ExportRunOrigin(source: 'flow', actor: 'system'), ['format' => 'csv', 'file' => new ExportRunFile(fileId: 9), 'retentionSeconds' => 3600]);

		$this->assertSame($open, $run);
		$this->assertSame(5, $run->getRowCount());
		$this->assertSame(0, $this->secondsAfterNow($run->getUpdated()));
	}

	/**
	 * An appended run must name its file.
	 *
	 * @return void
	 */
	public function testAppendingWithoutAFileIdIsRefused(): void {
		$this->mapper->expects($this->never())->method('findOpenForFile');
		$this->expectException(InvalidArgumentException::class);
		$this->writer->recordAppended(new ExportRunOrigin(source: 'flow', actor: 'system'), ['format' => 'csv', 'file' => new ExportRunFile(), 'retentionSeconds' => 3600]);
	}
}
