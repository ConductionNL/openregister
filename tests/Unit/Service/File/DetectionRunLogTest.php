<?php

/**
 * Unit tests for DetectionRunLog.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Db\AnonymisationLog;
use OCA\OpenRegister\Files\Db\AnonymisationLogMapper;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Service\File\DetectionRunLog;
use OCA\OpenRegister\Service\File\ImageDetection;
use OCA\OpenRegister\Service\File\ImageRedactionBookkeeping;
use OCA\OpenRegister\Service\File\ImageRedactionRecords;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;

final class DetectionRunLogTest extends TestCase {

	private function log(?AnonymisationLogMapper $runs): DetectionRunLog {
		return new DetectionRunLog(records: new ImageRedactionRecords(
			chunks: $this->createMock(ChunkSourceReaderInterface::class),
			relations: $this->createMock(EntityRelationMapperInterface::class),
			entities: $this->createMock(GdprEntityMapperInterface::class),
			bookkeeping: new ImageRedactionBookkeeping(runs: $runs)
		));
	}

	private function file(): File {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(11);
		$file->method('getMimeType')->willReturn('image/png');
		return $file;
	}

	public function testAFileThatWasNotDetectedIsAFailedRunWithItsReason(): void {
		$rows = [];
		$runs = $this->createMock(AnonymisationLogMapper::class);
		$runs->method('insert')->willReturnCallback(
			function (AnonymisationLog $run) use (&$rows): AnonymisationLog {
				$rows[] = $run;
				return $run;
			}
		);
		$detection = ImageDetection::notDetected(reason: 'no words');

		$this->assertSame($detection, $this->log(runs: $runs)->recordRun(file: $this->file(), detection: $detection));

		$this->assertCount(1, $rows);
		$this->assertSame(AnonymisationLog::STATUS_FAILURE, $rows[0]->getStatus());
		$this->assertSame('no words', $rows[0]->getReason());
		$this->assertSame(11, $rows[0]->getFileId());
		$this->assertSame('skipped', json_decode((string) $rows[0]->getSteps(), true)['image-detection']['outcome']);
	}

	public function testADetectedFileIsASuccessfulRunThatRan(): void {
		$rows = [];
		$runs = $this->createMock(AnonymisationLogMapper::class);
		$runs->method('insert')->willReturnCallback(
			function (AnonymisationLog $run) use (&$rows): AnonymisationLog {
				$rows[] = $run;
				return $run;
			}
		);

		$this->log(runs: $runs)->recordRun(file: $this->file(), detection: new ImageDetection(detected: true, regions: [], detectors: []));

		$this->assertSame(AnonymisationLog::STATUS_SUCCESS, $rows[0]->getStatus());
		$step = json_decode((string) $rows[0]->getSteps(), true)['image-detection'];
		$this->assertSame('ran', $step['outcome']);
		$this->assertSame(0, $step['regions']);
	}

	public function testWithoutALogNothingIsWritten(): void {
		$detection = ImageDetection::notDetected(reason: 'no words');

		$this->assertSame($detection, $this->log(runs: null)->recordRun(file: $this->file(), detection: $detection));
	}
}
