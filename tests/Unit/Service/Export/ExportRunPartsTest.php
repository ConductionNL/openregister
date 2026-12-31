<?php

/**
 * Unit tests for ExportRunParts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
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

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapper;
use OCA\OpenRegister\Service\Export\ExportRunParts;
use OCA\OpenRegister\Service\Export\ExportRunReader;
use OCA\OpenRegister\Service\Export\ExportRunWriter;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * ExportRunParts builds the run writer and reader over the recorder's own mapper and clock.
 */
class ExportRunPartsTest extends TestCase {

	/**
	 * The runs.
	 *
	 * @var ExportRunMapper&MockObject
	 */
	private ExportRunMapper&MockObject $mapper;

	/**
	 * The clock.
	 *
	 * @var ITimeFactory&MockObject
	 */
	private ITimeFactory&MockObject $time;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(ExportRunMapper::class);
		$this->time   = $this->createMock(ITimeFactory::class);
		$this->time->method('getDateTime')->willReturn(new DateTime('2026-12-27 01:00:00'));
	}//end setUp()

	/**
	 * Build the parts under test.
	 *
	 * @return ExportRunParts
	 */
	private function parts(): ExportRunParts {
		return new ExportRunParts(
			mapper: $this->mapper,
			rootFolder: $this->createMock(IRootFolder::class),
			time: $this->time,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end parts()

	/**
	 * The reader counts a download on the run the given mapper finds, and saves it through that mapper.
	 *
	 * @return void
	 */
	public function testTheReaderWorksOnTheGivenMapper(): void {
		$run = new ExportRun();
		$run->setDownloadCount(2);
		$this->mapper->expects($this->once())->method('findByUuid')->with('run-1')->willReturn($run);
		$this->mapper->expects($this->once())->method('update')->with($run)->willReturnArgument(0);

		$counted = $this->parts()->reader->countDownload(uuid: 'run-1');

		$this->assertSame($run, $counted);
		$this->assertSame(3, $counted->getDownloadCount());
	}//end testTheReaderWorksOnTheGivenMapper()

	/**
	 * An unknown run counts nothing and saves nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownRunIsNotCounted(): void {
		$this->mapper->method('findByUuid')->willThrowException(new DoesNotExistException('none'));
		$this->mapper->expects($this->never())->method('update');

		$this->assertNull($this->parts()->reader->countDownload(uuid: 'missing'));
	}//end testAnUnknownRunIsNotCounted()

	/**
	 * Each parts object builds its own writer and reader.
	 *
	 * @return void
	 */
	public function testEachPartsObjectBuildsItsOwnWriterAndReader(): void {
		$first  = $this->parts();
		$second = $this->parts();

		$this->assertNotSame($first->writer, $second->writer);
		$this->assertNotSame($first->reader, $second->reader);
	}//end testEachPartsObjectBuildsItsOwnWriterAndReader()

	/**
	 * The writer and the reader are both built over the mapper the parts were given.
	 *
	 * @return void
	 */
	public function testTheWriterAndReaderShareTheGivenMapper(): void {
		$parts = $this->parts();

		$this->assertInstanceOf(ExportRunWriter::class, $parts->writer);
		$this->assertInstanceOf(ExportRunReader::class, $parts->reader);
		$this->assertSame($this->mapper, (new ReflectionProperty($parts->writer, 'mapper'))->getValue($parts->writer));
		$this->assertSame($this->mapper, (new ReflectionProperty($parts->reader, 'mapper'))->getValue($parts->reader));
	}//end testTheWriterAndReaderShareTheGivenMapper()
}//end class
