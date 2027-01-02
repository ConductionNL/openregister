<?php

/**
 * ImportPreviewQueue: hands a preview or its commit to the background queue.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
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

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\BackgroundJob\ConfigurationJobHandlesInterface;
use OCA\OpenRegister\Controller\Support\ImportPreviewQueue;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewMapperInterface;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCA\OpenRegister\Service\Import\SourceRowReaderInterface;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec exclude refactor: the queueing moved out of ImportPreviewController unchanged, no capability of its own
 */
#[CoversClass(ImportPreviewQueue::class)]
class ImportPreviewQueueTest extends TestCase {

	public function testQueueingAPreviewStagesTheSourceAndAddsThePreviewJob(): void {
		$preview = new ImportPreview();
		$preview->setId(7);
		$preview->setUuid('uuid-7');

		$service = $this->createMock(ImportPreviewServiceInterface::class);
		$service->expects($this->once())->method('createPreview')->with(['filePath' => '/tmp/in.csv'], null)->willReturn($preview);
		$reader = $this->createMock(SourceRowReaderInterface::class);
		$reader->expects($this->once())->method('stage')->with('/tmp/in.csv', 'uuid-7')->willReturn('/staged/in.csv');
		$mapper = $this->createMock(ImportPreviewMapperInterface::class);
		$mapper->expects($this->once())->method('persist')->with($preview);
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->once())->method('add')->with(
			ConfigurationJobHandlesInterface::IMPORT_PREVIEW_RUNNER,
			['preview_id' => 7, 'phase' => ConfigurationJobHandlesInterface::IMPORT_PREVIEW_PHASE_PREVIEW]
		);

		$queued = (new ImportPreviewQueue($service, $reader, $mapper, $jobs))->queuePreview(params: ['filePath' => '/tmp/in.csv'], currentUser: null);

		$this->assertSame($preview, $queued);
		$this->assertSame('/staged/in.csv', $preview->getSourcePath());
	}//end testQueueingAPreviewStagesTheSourceAndAddsThePreviewJob()

	public function testQueueingACommitAddsTheCommitJobWithTheSourceHash(): void {
		$preview = new ImportPreview();
		$preview->setId(9);

		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->once())->method('add')->with(
			ConfigurationJobHandlesInterface::IMPORT_PREVIEW_RUNNER,
			['preview_id' => 9, 'phase' => ConfigurationJobHandlesInterface::IMPORT_PREVIEW_PHASE_COMMIT, 'source_hash' => 'abc']
		);

		(new ImportPreviewQueue(
			$this->createMock(ImportPreviewServiceInterface::class),
			$this->createMock(SourceRowReaderInterface::class),
			$this->createMock(ImportPreviewMapperInterface::class),
			$jobs
		))->queueCommit(preview: $preview, sourceHash: 'abc');
	}//end testQueueingACommitAddsTheCommitJobWithTheSourceHash()
}//end class
