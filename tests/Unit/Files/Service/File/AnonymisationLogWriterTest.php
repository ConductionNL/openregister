<?php

/**
 * AnonymisationLogWriterTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use Exception;
use OCA\OpenRegister\Files\Service\File\AnonymisationRunRecords;
use OCA\OpenRegister\Files\Db\AnonymisationLog;
use OCA\OpenRegister\Files\Db\AnonymisationLogMapper;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\AnonymisationLogWriter;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionServices;
use OCA\OpenRegister\Files\Service\File\OfficeDocumentSanitizer;
use OCA\OpenRegister\Files\Service\File\SanitizationReport;
use OCA\OpenRegister\Kernel\Contracts\DetectorRecordInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The per-run anonymisation log row: what it records and that a failure never
 * reaches the caller.
 *
 * @spec exclude Unit test of the anonymisation log row writer.
 */
class AnonymisationLogWriterTest extends TestCase {

	/**
	 * The row of a plain-text run carries the file, the engine, the count and the profile.
	 *
	 * @return void
	 */
	public function testPlainTextRunRecordsEngineCountAndProfile(): void {
		$inserted = null;
		$mapper   = $this->createMock(AnonymisationLogMapper::class);
		$mapper->expects(self::once())->method('insert')->willReturnCallback(
			static function (AnonymisationLog $entity) use (&$inserted): AnonymisationLog {
				$inserted = $entity;
				return $entity;
			}
		);

		$this->writer(mapper: $mapper)->persist(
			fileId: 42,
			mimeType: 'text/plain',
			replacements: 3,
			run: new AnonymisationRunRecords(
				records: [
					'stepsRan'     => [],
					'sanitization' => null,
					'profile'      => ['name' => 'strict', 'maskForms' => ['x']],
					'verification' => ['verdict' => 'irreversible'],
				]
			),
		);

		self::assertInstanceOf(AnonymisationLog::class, $inserted);
		self::assertSame(42, $inserted->getFileId());
		self::assertSame('text/plain', $inserted->getMimeType());
		self::assertSame('TextReplacer', $inserted->getEngine());
		self::assertSame(3, $inserted->getReplacements());
		self::assertSame(AnonymisationLog::STATUS_SUCCESS, $inserted->getStatus());
		self::assertSame('{"name":"strict"}', $inserted->getProfile());
		self::assertSame('{"verdict":"irreversible"}', $inserted->getVerification());
		self::assertNull($inserted->getSanitization());
	}//end testPlainTextRunRecordsEngineCountAndProfile()

	/**
	 * The engine follows the MIME type: PDF text replacer, otherwise the text replacer.
	 *
	 * @return void
	 */
	public function testPdfRunNamesThePdfEngine(): void {
		$inserted = null;
		$mapper   = $this->createMock(AnonymisationLogMapper::class);
		$mapper->method('insert')->willReturnCallback(
			static function (AnonymisationLog $entity) use (&$inserted): AnonymisationLog {
				$inserted = $entity;
				return $entity;
			}
		);

		$this->writer(mapper: $mapper)->persist(
			fileId: 1,
			mimeType: 'application/pdf',
			replacements: 0,
			run: new AnonymisationRunRecords(
				records: [
					'stepsRan'     => [],
					'sanitization' => null,
					'profile'      => null,
					'verification' => null,
				]
			),
		);

		self::assertSame('PdfTextReplacer', $inserted->getEngine());
		self::assertNull($inserted->getProfile());
		self::assertNull($inserted->getVerification());
	}//end testPdfRunNamesThePdfEngine()

	/**
	 * A sanitised Office run stores the sanitisation report and names the sanitiser.
	 *
	 * @return void
	 */
	public function testSanitisedOfficeRunStoresTheReport(): void {
		$inserted = null;
		$mapper   = $this->createMock(AnonymisationLogMapper::class);
		$mapper->method('insert')->willReturnCallback(
			static function (AnonymisationLog $entity) use (&$inserted): AnonymisationLog {
				$inserted = $entity;
				return $entity;
			}
		);
		$sanitizer = $this->createMock(OfficeDocumentSanitizer::class);
		$sanitizer->method('isSanitizable')->willReturn(true);

		$report = new SanitizationReport();
		$this->writer(mapper: $mapper, sanitizer: $sanitizer)->persist(
			fileId: 7,
			mimeType: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			replacements: 2,
			run: new AnonymisationRunRecords(
				records: [
					'stepsRan'     => [],
					'sanitization' => $report,
					'profile'      => null,
					'verification' => null,
				]
			),
		);

		self::assertSame('OfficeDocumentSanitizer', $inserted->getEngine());
		self::assertSame(json_encode($report->jsonSerialize()), $inserted->getSanitization());
	}//end testSanitisedOfficeRunStoresTheReport()

	/**
	 * The detector version record is stored on the row when the backend has one.
	 *
	 * @return void
	 */
	public function testDetectorRecordIsStored(): void {
		$inserted = null;
		$mapper   = $this->createMock(AnonymisationLogMapper::class);
		$mapper->method('insert')->willReturnCallback(
			static function (AnonymisationLog $entity) use (&$inserted): AnonymisationLog {
				$inserted = $entity;
				return $entity;
			}
		);
		$detectors = $this->createMock(DetectorRecordInterface::class);
		$detectors->method('detectorRecord')->willReturn('{"backend":"local"}');

		$this->writer(mapper: $mapper, detectors: $detectors)->persist(
			fileId: 1,
			mimeType: 'text/plain',
			replacements: 1,
			run: new AnonymisationRunRecords(
				records: [
					'stepsRan'     => [],
					'sanitization' => null,
					'profile'      => null,
					'verification' => null,
				]
			),
		);

		self::assertSame('{"backend":"local"}', $inserted->getDetector());
	}//end testDetectorRecordIsStored()

	/**
	 * Without a log mapper nothing is written and nothing fails.
	 *
	 * @return void
	 */
	public function testWithoutAMapperNothingHappens(): void {
		$writer = new AnonymisationLogWriter(
			redaction: new DocumentRedactionServices(
				entityRelationMapper: $this->createMock(EntityRelationMapperInterface::class),
				sanitizer: $this->createMock(OfficeDocumentSanitizer::class),
			),
			logger: $this->createMock(LoggerInterface::class),
		);

		$writer->persist(fileId: 1, mimeType: 'text/plain', replacements: 1, run: new AnonymisationRunRecords());

		$this->addToAssertionCount(1);
	}//end testWithoutAMapperNothingHappens()

	/**
	 * A failing insert is logged without the error reaching the caller.
	 *
	 * @return void
	 */
	public function testFailingInsertIsLoggedAndSwallowed(): void {
		$mapper = $this->createMock(AnonymisationLogMapper::class);
		$mapper->method('insert')->willThrowException(new Exception('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			self::stringContains('persistence failed'),
			self::callback(static fn (array $context): bool => $context['fileId'] === 9 && $context['error'] === 'db down')
		);

		$this->writer(mapper: $mapper, logger: $logger)->persist(fileId: 9, mimeType: 'text/plain', replacements: 1, run: new AnonymisationRunRecords());
	}//end testFailingInsertIsLoggedAndSwallowed()

	/**
	 * Build a writer over the given mapper and collaborators.
	 *
	 * @param AnonymisationLogMapper       $mapper    The log mapper.
	 * @param OfficeDocumentSanitizer|null $sanitizer The sanitiser; a mock when null.
	 * @param DetectorRecordInterface|null $detectors The detector record source, if any.
	 * @param LoggerInterface|null         $logger    The logger; a mock when null.
	 *
	 * @return AnonymisationLogWriter
	 */
	private function writer(
		AnonymisationLogMapper $mapper,
		?OfficeDocumentSanitizer $sanitizer = null,
		?DetectorRecordInterface $detectors = null,
		?LoggerInterface $logger = null,
	): AnonymisationLogWriter {
		return new AnonymisationLogWriter(
			redaction: new DocumentRedactionServices(
				entityRelationMapper: $this->createMock(EntityRelationMapperInterface::class),
				sanitizer: ($sanitizer ?? $this->createMock(OfficeDocumentSanitizer::class)),
				records: new DocumentRedactionRecords(anonymisationLogs: $mapper, detectors: $detectors),
			),
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
		);
	}//end writer()
}//end class
