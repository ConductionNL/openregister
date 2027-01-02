<?php

/**
 * ExportRunRecorder: an appended run without a file id, and downloads of runs
 * that left no file or whose owner's files cannot be opened.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapper;
use OCA\OpenRegister\Service\Export\ExportRunFile;
use OCA\OpenRegister\Service\Export\ExportRunOrigin;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IRootFolder;
use OCP\Files\NotPermittedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Export\ExportRunRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Db\ExportRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunFile::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunOrigin::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunViewer::class)]
class ExportRunRecorderDownloadGapsTest extends TestCase {

	private ExportRunMapper&MockObject $mapper;

	private IRootFolder&MockObject $rootFolder;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper     = $this->createMock(ExportRunMapper::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
	}//end setUp()

	/**
	 * The recorder under test.
	 *
	 * @return ExportRunRecorder The recorder.
	 */
	private function recorder(): ExportRunRecorder {
		return new ExportRunRecorder(
			mapper: $this->mapper,
			rootFolder: $this->rootFolder,
			time: $this->createMock(ITimeFactory::class),
			logger: new NullLogger()
		);
	}//end recorder()

	/**
	 * A stored available run.
	 *
	 * @param int|null $fileId Its file.
	 * @param string   $actor  Who made it.
	 *
	 * @return ExportRun The run.
	 */
	private function storedRun(?int $fileId, string $actor): ExportRun {
		$run = new ExportRun();
		$run->setUuid('run-1');
		$run->setActor($actor);
		$run->setStatus(ExportRun::STATUS_AVAILABLE);
		$run->setFileId($fileId);

		return $run;
	}//end run()

	/**
	 * An appended run must name the file it appends to.
	 *
	 * @return void
	 */
	public function testAnAppendedRunWithoutFileIdIsRefused(): void {
		$this->mapper->expects($this->never())->method('findOpenForFile');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('An appended export run is keyed on its file id');

		$this->recorder()->recordAppended(new ExportRunOrigin(source: 'flow', actor: 'alice'), 'csv', new ExportRunFile(filename: 'a.csv'), null);
	}//end testAnAppendedRunWithoutFileIdIsRefused()

	/**
	 * A run handed over directly left no file to download.
	 *
	 * @return void
	 */
	public function testARunWithoutFileIsGone(): void {
		$this->mapper->method('findByUuid')->willReturn($this->storedRun(fileId: null, actor: 'alice'));
		$this->rootFolder->expects($this->never())->method('getUserFolder');

		$this->assertSame(
			['status' => 410, 'error' => 'This export was handed over directly and left no file to download.'],
			$this->recorder()->openForDownload('run-1', 'alice', false)
		);
	}//end testARunWithoutFileIsGone()

	/**
	 * A run whose owner's files cannot be opened has no file any more.
	 *
	 * @return void
	 */
	public function testARunWhoseOwnerFolderCannotBeOpenedIsGone(): void {
		$this->mapper->method('findByUuid')->willReturn($this->storedRun(fileId: 42, actor: 'alice'));
		$this->rootFolder->expects($this->once())->method('getUserFolder')->with('alice')->willThrowException(new NotPermittedException('gone'));

		$this->assertSame(
			['status' => 410, 'error' => 'The file of this export is no longer in its owner\'s files.'],
			$this->recorder()->openForDownload('run-1', 'bob', true)
		);
	}//end testARunWhoseOwnerFolderCannotBeOpenedIsGone()
}//end class
