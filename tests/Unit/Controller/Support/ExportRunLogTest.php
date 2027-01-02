<?php

/**
 * ExportRunLog records an ad-hoc API export as a run, by the acting user,
 * and never lets a failure to record it break the export that was served.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Controller\Support
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ExportRunLog;
use OCA\OpenRegister\Controller\Support\ExportServiceLookup;
use OCA\OpenRegister\Controller\Support\ObjectExport;
use OCA\OpenRegister\Controller\Support\ServedExport;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Export\ExportRunContent;
use OCA\OpenRegister\Service\Export\ExportRunFile;
use OCA\OpenRegister\Service\Export\ExportRunOrigin;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

/**
 * Tests for recording an API export run.
 */
#[CoversClass(ExportRunLog::class)]
#[UsesClass(ExportServiceLookup::class)]
#[UsesClass(ObjectExport::class)]
#[UsesClass(ServedExport::class)]
#[UsesClass(ExportRunContent::class)]
#[UsesClass(ExportRunFile::class)]
#[UsesClass(ExportRunOrigin::class)]
#[UsesClass(\OCA\OpenRegister\Db\ExportRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ExportRunLogTest extends TestCase {

	/**
	 * An export of register `zaken` / schema id 7.
	 *
	 * @return ObjectExport
	 */
	private function export(): ObjectExport {
		$register = new Register();
		$register->setSlug('zaken');
		$schema = new Schema();
		$schema->setId(7);

		return new ObjectExport(register: $register, schema: $schema, filters: [], filenameBase: 'zaken');
	}//end export()

	/**
	 * A container that answers ExportRunRecorder with the given value.
	 *
	 * @param object $recorder What the container gives for the recorder.
	 *
	 * @return ContainerInterface
	 */
	private function container(object $recorder): ContainerInterface {
		$container = $this->createStub(type: ContainerInterface::class);
		$container->method('get')->willReturn(value: $recorder);

		return $container;
	}//end container()

	/**
	 * The run is recorded as an ad-hoc API export by the actor, with the served format and count and one download.
	 *
	 * @return void
	 */
	public function testRecordsAnAdHocApiRunByTheActor(): void {
		$seen = [];
		$recorder = $this->createMock(type: ExportRunRecorder::class);
		$recorder->expects($this->once())->method('record')->willReturnCallback(
			static function (ExportRunOrigin $origin, ExportRunContent $content, ExportRunFile $file, ?int $retentionSeconds) use (&$seen): ExportRun {
				$seen = [$origin, $content, $file, $retentionSeconds];
				return new ExportRun();
			}
		);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$log = new ExportRunLog(lookup: new ExportServiceLookup(container: $this->container(recorder: $recorder), logger: $logger));
		$log->forActor(actor: 'alice')->record(export: $this->export(), served: new ServedExport(format: 'csv', rowCount: 12));

		self::assertSame(expected: ['api', 'alice', 'ad-hoc'], actual: [$seen[0]->source, $seen[0]->actor, $seen[0]->profile]);
		self::assertSame(expected: ['csv', 12, 'zaken', '7'], actual: [$seen[1]->format, $seen[1]->rowCount, $seen[1]->registerName, $seen[1]->schemaName]);
		self::assertSame(expected: 1, actual: $seen[2]->downloadCount);
		self::assertNull(actual: $seen[3], message: 'An API export run is kept without an expiry.');
	}//end testRecordsAnAdHocApiRunByTheActor()

	/**
	 * forActor() gives a copy: the original keeps its own (empty) actor.
	 *
	 * @return void
	 */
	public function testForActorLeavesTheOriginalUntouched(): void {
		$actors = [];
		$recorder = $this->createMock(type: ExportRunRecorder::class);
		$recorder->method('record')->willReturnCallback(
			static function (ExportRunOrigin $origin) use (&$actors): ExportRun {
				$actors[] = $origin->actor;
				return new ExportRun();
			}
		);
		$lookup = new ExportServiceLookup(
			container: $this->container(recorder: $recorder),
			logger: $this->createStub(type: LoggerInterface::class)
		);
		$log = new ExportRunLog(lookup: $lookup);

		$log->forActor(actor: 'bob')->record(export: $this->export(), served: new ServedExport(format: 'json', rowCount: 0));
		$log->record(export: $this->export(), served: new ServedExport(format: 'json', rowCount: 0));

		self::assertSame(expected: ['bob', ''], actual: $actors);
	}//end testForActorLeavesTheOriginalUntouched()

	/**
	 * A recorder that fails is logged as a warning and does not throw.
	 *
	 * @return void
	 */
	public function testAFailingRecorderIsLoggedNotThrown(): void {
		$recorder = $this->createStub(type: ExportRunRecorder::class);
		$recorder->method('record')->willThrowException(exception: new RuntimeException(message: 'disk full'));
		$warnings = [];
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);

		$log = new ExportRunLog(lookup: new ExportServiceLookup(container: $this->container(recorder: $recorder), logger: $logger));
		$log->record(export: $this->export(), served: new ServedExport(format: 'csv', rowCount: 1));

		self::assertStringContainsString(needle: 'Could not record the export run', haystack: $warnings[0][0]);
		self::assertSame(expected: ['error' => 'disk full'], actual: $warnings[0][1]);
	}//end testAFailingRecorderIsLoggedNotThrown()

	/**
	 * Without a recorder in the container nothing is recorded and nothing is logged.
	 *
	 * @return void
	 */
	public function testNoRecorderRecordsNothing(): void {
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$log = new ExportRunLog(lookup: new ExportServiceLookup(container: $this->container(recorder: new stdClass()), logger: $logger));
		$log->record(export: $this->export(), served: new ServedExport(format: 'csv', rowCount: 1));

		$this->addToAssertionCount(count: 1);
	}//end testNoRecorderRecordsNothing()
}//end class
