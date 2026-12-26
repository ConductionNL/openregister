<?php

/**
 * Tests for ExampleSetExportRunWriter, which records an example set's export as an export run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapper;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRunWriter;
use OCA\OpenRegister\Service\Export\ExportRunContent;
use OCA\OpenRegister\Service\Export\ExportRunFile;
use OCA\OpenRegister\Service\Export\ExportRunOrigin;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCP\Files\File;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The example data becomes the run's origin, content and file; a producedAt backdates the run.
 */
final class ExampleSetExportRunWriterTest extends TestCase {

	/**
	 * The recorder the writer reaches through the container.
	 *
	 * @var ExportRunRecorder&MockObject
	 */
	private ExportRunRecorder&MockObject $recorder;

	/**
	 * The mapper the writer reaches through the container.
	 *
	 * @var ExportRunMapper&MockObject
	 */
	private ExportRunMapper&MockObject $mapper;

	/**
	 * The run the recorder returns.
	 *
	 * @var ExportRun
	 */
	private ExportRun $run;

	/**
	 * The file the export was written to.
	 *
	 * @var File&MockObject
	 */
	private File&MockObject $file;

	/**
	 * A writer whose container serves the recorder and the mapper.
	 *
	 * @return ExampleSetExportRunWriter The writer.
	 */
	private function writer(): ExampleSetExportRunWriter {
		$this->run = new ExportRun();
		$this->run->setUuid('run-uuid-1');
		$this->run->setRetentionSeconds(3600);

		$this->recorder = $this->createMock(originalClassName: ExportRunRecorder::class);
		$this->mapper   = $this->createMock(originalClassName: ExportRunMapper::class);
		$this->file     = $this->createMock(originalClassName: File::class);
		$this->file->method('getId')->willReturn(value: 42);
		$this->file->method('getPath')->willReturn(value: '/admin/files/exports/people.csv');

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnMap(
			valueMap: [
				[ExportRunRecorder::class, $this->recorder],
				[ExportRunMapper::class, $this->mapper],
			]
		);

		return new ExampleSetExportRunWriter(container: $container);
	}//end writer()

	/**
	 * Without producedAt the recorded run is returned as is; the format falls back to the file extension.
	 *
	 * @return void
	 */
	public function testRecordsTheRunWithoutBackdating(): void {
		$writer = $this->writer();
		$this->recorder->expects($this->once())->method('record')->willReturnCallback(
			function (ExportRunOrigin $origin, ExportRunContent $content, ExportRunFile $file): ExportRun {
				self::assertSame(expected: 'example-set', actual: $origin->source);
				self::assertSame(expected: 'alice', actual: $origin->actor);
				self::assertSame(expected: 'csv', actual: $content->format);
				self::assertSame(expected: 12, actual: $content->rowCount);
				self::assertSame(expected: 'People', actual: $content->registerName);
				self::assertNull(actual: $content->schemaName);
				self::assertSame(expected: 'people.csv', actual: $file->filename);
				self::assertSame(expected: 42, actual: $file->fileId);
				self::assertSame(expected: '/admin/files/exports/people.csv', actual: $file->filePath);
				self::assertSame(expected: 3, actual: $file->downloadCount);
				return $this->run;
			}
		);
		$this->mapper->expects($this->never())->method('update');

		$uuid = $writer->record(
			data: ['user' => 'alice', 'fileName' => 'people.csv', 'rowCount' => 12, 'registerName' => 'People', 'schemaName' => '', 'downloadCount' => 3],
			file: $this->file
		);

		self::assertSame(expected: 'run-uuid-1', actual: $uuid);
	}//end testRecordsTheRunWithoutBackdating()

	/**
	 * With producedAt the run reads as made then and expires its retention after that moment.
	 *
	 * @return void
	 */
	public function testProducedAtBackdatesTheRun(): void {
		$writer = $this->writer();
		$this->recorder->method('record')->willReturnCallback(fn (): ExportRun => $this->run);
		$this->mapper->expects($this->once())->method('update')->willReturnArgument(argumentIndex: 0);

		$writer->record(
			data: ['user' => 'bob', 'fileName' => 'people.xlsx', 'format' => 'excel', 'producedAt' => '2026-11-01T10:00:00+00:00'],
			file: $this->file
		);

		self::assertSame(expected: '2026-11-01T10:00:00+00:00', actual: $this->run->getProducedAt()->format(DATE_ATOM));
		self::assertSame(expected: '2026-11-01T10:00:00+00:00', actual: $this->run->getCreated()->format(DATE_ATOM));
		self::assertSame(expected: '2026-11-01T11:00:00+00:00', actual: $this->run->getExpiresAt()->format(DATE_ATOM));
	}//end testProducedAtBackdatesTheRun()
}//end class
