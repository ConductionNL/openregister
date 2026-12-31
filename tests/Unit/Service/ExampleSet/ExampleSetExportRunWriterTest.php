<?php

/**
 * ExampleSetExportRunWriter: an example set's export run is recorded, and backdated when it names a moment.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapper;
use OCA\OpenRegister\Db\ExportRunMapperInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRunWriter;
use OCA\OpenRegister\Service\Export\ExportRunContent;
use OCA\OpenRegister\Service\Export\ExportRunFile;
use OCA\OpenRegister\Service\Export\ExportRunOrigin;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDateValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunContent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunFile::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunOrigin::class)]
#[UsesClass(\OCA\OpenRegister\Db\ExportRun::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRunWriter::class)]
final class ExampleSetExportRunWriterTest extends TestCase {

	/** @var ExportRunRecorder&MockObject */
	private ExportRunRecorder $recorder;

	/** @var ExportRunMapper&MockObject */
	private ExportRunMapper $mapper;

	/** @var File&MockObject */
	private File $file;

	private ExampleSetExportRunWriter $writer;

	/**
	 * A writer whose container holds the recorder and the mapper.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->recorder = $this->createMock(ExportRunRecorder::class);
		$this->mapper = $this->createMock(ExportRunMapper::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap([
			[ExportRunRecorder::class, $this->recorder],
			[ExportRunMapperInterface::class, $this->mapper],
		]);
		$this->file = $this->createMock(File::class);
		$this->file->method('getId')->willReturn(55);
		$this->file->method('getPath')->willReturn('/admin/files/Exports/zaken.csv');
		$this->writer = new ExampleSetExportRunWriter($container);
	}//end setUp()

	/**
	 * A recorded run with the given retention.
	 *
	 * @param int|null $retention The retention in seconds.
	 *
	 * @return ExportRun
	 */
	private function exportRun(?int $retention): ExportRun {
		$run = new ExportRun();
		$run->setUuid('run-uuid');
		$run->setRetentionSeconds($retention);

		return $run;
	}//end exportRun()

	/**
	 * The run is recorded with the example-set source, the row's content and the file, and its uuid returned.
	 *
	 * @return void
	 */
	public function testTheRunIsRecordedFromTheRow(): void {
		$this->recorder->expects($this->once())->method('record')->with(
			$this->callback(static fn (ExportRunOrigin $origin): bool => $origin->source === 'example-set' && $origin->actor === 'alice'),
			$this->callback(static fn (ExportRunContent $content): bool => $content->format === 'xlsx' && $content->rowCount === 12
				&& $content->registerName === 'Zaken' && $content->schemaName === null),
			$this->callback(static fn (ExportRunFile $file): bool => $file->filename === 'zaken.csv' && $file->fileId === 55
				&& $file->filePath === '/admin/files/Exports/zaken.csv' && $file->downloadCount === 3)
		)->willReturn($this->exportRun(600));
		$this->mapper->expects($this->never())->method('update');

		$uuid = $this->writer->record(
			['user' => 'alice', 'fileName' => 'zaken.csv', 'format' => 'xlsx', 'rowCount' => '12', 'registerName' => 'Zaken', 'schemaName' => '', 'downloadCount' => 3, 'producedAt' => ' '],
			$this->file
		);

		$this->assertSame('run-uuid', $uuid);
	}//end testTheRunIsRecordedFromTheRow()

	/**
	 * Without a format the file's extension is used, and missing counts are zero.
	 *
	 * @return void
	 */
	public function testTheFormatFallsBackToTheExtension(): void {
		$this->recorder->expects($this->once())->method('record')->with(
			$this->anything(),
			$this->callback(static fn (ExportRunContent $content): bool => $content->format === 'csv' && $content->rowCount === 0 && $content->registerName === null),
			$this->callback(static fn (ExportRunFile $file): bool => $file->downloadCount === 0)
		)->willReturn($this->exportRun(600));

		$this->writer->record(['user' => 'alice', 'fileName' => 'zaken.csv', 'registerName' => 7], $this->file);
	}//end testTheFormatFallsBackToTheExtension()

	/**
	 * A produced-at moment backdates the run, and its expiry follows by the run's own retention.
	 *
	 * @return void
	 */
	public function testAProducedAtMomentBackdatesTheRun(): void {
		$run = $this->exportRun(3600);
		$this->recorder->method('record')->willReturn($run);
		$stored = $this->exportRun(3600);
		$stored->setUuid('stored-uuid');
		$this->mapper->expects($this->once())->method('update')->with($run)->willReturn($stored);

		$uuid = $this->writer->record(['user' => 'alice', 'fileName' => 'a.csv', 'producedAt' => '2026-03-01 10:00:00'], $this->file);

		$this->assertSame('stored-uuid', $uuid);
		$this->assertSame('2026-03-01 10:00:00', $run->getProducedAt()->format('Y-m-d H:i:s'));
		$this->assertSame('2026-03-01 10:00:00', $run->getCreated()->format('Y-m-d H:i:s'));
		$this->assertSame('2026-03-01 11:00:00', $run->getExpiresAt()->format('Y-m-d H:i:s'));
	}//end testAProducedAtMomentBackdatesTheRun()

	/**
	 * A run without its own retention keeps the default retention from the produced-at moment.
	 *
	 * @return void
	 */
	public function testAMissingRetentionUsesTheDefault(): void {
		$run = $this->exportRun(null);
		$this->recorder->method('record')->willReturn($run);
		$this->mapper->method('update')->willReturnArgument(0);

		$this->writer->record(['user' => 'alice', 'fileName' => 'a.csv', 'producedAt' => '2026-03-01 10:00:00'], $this->file);

		$this->assertSame(
			ExportRunRecorder::DEFAULT_RETENTION_SECONDS,
			$run->getExpiresAt()->getTimestamp() - $run->getProducedAt()->getTimestamp()
		);
	}//end testAMissingRetentionUsesTheDefault()
}//end class
