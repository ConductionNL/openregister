<?php

/**
 * Unit tests for FileExtractionStatsReader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Files\Controller\Support\FileExtractionStatsReader;
use OCA\OpenRegister\Files\Db\ChunkIndexOverviewInterface;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtractionRunsInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The file-extraction statistics combine the file table, the chunk index and the extraction service.
 */
#[CoversClass(FileExtractionStatsReader::class)]
final class FileExtractionStatsReaderTest extends TestCase {

	/**
	 * Build a reader over a container holding the three sources.
	 *
	 * @param int $totalBytes Bytes the file table reports.
	 *
	 * @return FileExtractionStatsReader
	 */
	private function reader(int $totalBytes): FileExtractionStatsReader {
		$files = $this->createMock(FileMapperInterface::class);
		$files->method('countAllFiles')->willReturn(40);
		$files->method('getTotalFilesSize')->willReturn($totalBytes);

		$chunks = $this->createMock(ChunkIndexOverviewInterface::class);
		$chunks->method('countFileSourceSummaries')->willReturn(25);
		$chunks->method('countIndexed')->willReturn(300);
		$chunks->method('countVectorized')->willReturn(120);

		$extraction = $this->createMock(TextExtractionRunsInterface::class);
		$extraction->method('getStats')->willReturn(
			['untrackedFiles' => 6, 'totalChunks' => 310, 'totalEntities' => 77, 'unused' => 'x']
		);

		$services = [
			FileMapperInterface::class => $files,
			ChunkIndexOverviewInterface::class => $chunks,
			TextExtractionRunsInterface::class => $extraction,
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

		return new FileExtractionStatsReader($container);
	}

	/**
	 * Every figure lands under its own key, the processed count doubling as the completed count.
	 *
	 * @return void
	 */
	public function testItCombinesTheThreeSources(): void {
		$stats = $this->reader(totalBytes: 3 * 1048576 + 524288)->measure();

		$this->assertSame(
			[
				'totalFiles' => 40,
				'processedFiles' => 25,
				'untrackedFiles' => 6,
				'totalFilesStorageMB' => '3.50',
				'completed' => 25,
				'indexed' => 300,
				'vectorized' => 120,
				'totalChunks' => 310,
				'totalEntities' => 77,
			],
			$stats
		);
	}

	/**
	 * Storage is reported in megabytes, rounded to two decimals and formatted with a thousands separator.
	 *
	 * @return void
	 */
	public function testStorageIsRoundedMegabytes(): void {
		$this->assertSame('0.00', $this->reader(totalBytes: 0)->measure()['totalFilesStorageMB']);
		$this->assertSame('0.01', $this->reader(totalBytes: 10486)->measure()['totalFilesStorageMB']);
		$this->assertSame('2,048.00', $this->reader(totalBytes: 2048 * 1048576)->measure()['totalFilesStorageMB']);
	}
}
