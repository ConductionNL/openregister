<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use OCA\OpenRegister\Db\ExportRunMapper;
use OCA\OpenRegister\Service\Export\ExportRunParts;
use OCA\OpenRegister\Service\Export\ExportRunReader;
use OCA\OpenRegister\Service\Export\ExportRunWriter;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Pins the two halves ExportRunRecorder delegates to: a writer and a reader
 * built over the same mapper and clock.
 */
final class ExportRunPartsTest extends TestCase {

	public function testItBuildsAWriterAndAReaderOverTheSameMapper(): void {
		$mapper = $this->createMock(ExportRunMapper::class);
		$parts  = new ExportRunParts(
			mapper: $mapper,
			rootFolder: $this->createMock(IRootFolder::class),
			time: $this->createMock(ITimeFactory::class),
			logger: $this->createMock(LoggerInterface::class),
		);

		$this->assertInstanceOf(ExportRunWriter::class, $parts->writer);
		$this->assertInstanceOf(ExportRunReader::class, $parts->reader);

		$read = static fn (object $o, string $p): mixed => (new \ReflectionProperty($o, $p))->getValue($o);
		$this->assertSame($mapper, $read($parts->writer, 'mapper'));
		$this->assertSame($mapper, $read($parts->reader, 'mapper'));
	}
}
