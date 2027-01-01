<?php

/**
 * Tests for NextcloudLogReader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\BugReport
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BugReport;

use OCA\OpenRegister\Service\BugReport\NextcloudLogReader;
use OCP\Log\IFileBased;
use OCP\Log\ILogFactory;
use OCP\Log\IWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NextcloudLogReader::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class NextcloudLogReaderTest extends TestCase {

	/**
	 * The reader over a writer.
	 *
	 * @param IWriter $writer The writer the factory returns for 'file'
	 *
	 * @return NextcloudLogReader The reader
	 */
	private function reader(IWriter $writer): NextcloudLogReader {
		$factory = $this->createMock(originalClassName: ILogFactory::class);
		$factory->method('get')->with('file')->willReturn($writer);

		return new NextcloudLogReader(logFactory: $factory);
	}//end reader()

	/**
	 * Entries come back as arrays, read with the scan window.
	 *
	 * @return void
	 */
	public function testNewestEntriesDecodesTheFileLogEntries(): void {
		$writer = $this->createMockForIntersectionOfInterfaces(interfaces: [IWriter::class, IFileBased::class]);
		$writer->method('getLogFilePath')->willReturn(__FILE__);
		$writer->expects($this->once())->method('getEntries')->with(NextcloudLogReader::SCAN_WINDOW)
			->willReturn([(object)['reqId' => 'abc', 'message' => 'hi'], null]);

		$this->assertSame(expected: [['reqId' => 'abc', 'message' => 'hi']], actual: $this->reader(writer: $writer)->newestEntries());
	}//end testNewestEntriesDecodesTheFileLogEntries()

	/**
	 * A missing log file reads as no entries, without calling the reader.
	 *
	 * @return void
	 */
	public function testNewestEntriesIsEmptyWhenTheLogFileIsMissing(): void {
		$writer = $this->createMockForIntersectionOfInterfaces(interfaces: [IWriter::class, IFileBased::class]);
		$writer->method('getLogFilePath')->willReturn('/nonexistent/nextcloud.log');
		$writer->expects($this->never())->method('getEntries');

		$this->assertSame(expected: [], actual: $this->reader(writer: $writer)->newestEntries());
	}//end testNewestEntriesIsEmptyWhenTheLogFileIsMissing()

	/**
	 * A writer that is not file based reads as no entries.
	 *
	 * @return void
	 */
	public function testNewestEntriesIsEmptyForAWriterWithoutAFile(): void {
		$this->assertSame(expected: [], actual: $this->reader(writer: $this->createMock(originalClassName: IWriter::class))->newestEntries());
	}//end testNewestEntriesIsEmptyForAWriterWithoutAFile()
}//end class
