<?php

/**
 * ObjectTextExtractionChunkJobTest
 *
 * The deferred half of object text extraction: which object ids reach the
 * extraction service when a chunk job runs, and when none do.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\BackgroundJob
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\ObjectTextExtractionChunkJob;
use OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A chunk job extracts each object of its chunk once, keeps going past a failure, and does nothing when extraction is off.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
 */
class ObjectTextExtractionChunkJobTest extends TestCase {

	/**
	 * The object ids the extraction service was asked for, in order.
	 *
	 * @var array<int, int>
	 */
	private array $extracted = [];

	/**
	 * The object uuids the extraction service was asked for, in order.
	 *
	 * @var array<int, string>
	 */
	private array $extractedByUuid = [];

	/**
	 * A job whose extraction service records each id and throws for the ids in $failing.
	 *
	 * @param string               $objectManagement The objectManagement app config (JSON).
	 * @param array<int, int>      $failing          Ids for which extraction throws.
	 * @param LoggerInterface|null $logger           The job's logger; null = a NullLogger.
	 *
	 * @return ObjectTextExtractionChunkJob
	 */
	private function job(string $objectManagement = '{}', array $failing = [], ?LoggerInterface $logger = null): ObjectTextExtractionChunkJob {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key === 'objectManagement' ? $objectManagement : $default
		);

		$extractor = $this->createMock(TextExtractionServiceInterface::class);
		$extractor->method('extractObject')->willReturnCallback(
			function (int|string $objectId, bool $forceReExtract = false) use ($failing): void {
				if (is_string($objectId) === true) {
					$this->extractedByUuid[] = $objectId;
					return;
				}

				$this->extracted[] = $objectId;
				if (in_array($objectId, $failing, true) === true) {
					throw new RuntimeException('extraction failed');
				}
			}
		);

		return new ObjectTextExtractionChunkJob(
			time: $this->createMock(ITimeFactory::class),
			actor: new ActorForwardingServices(
				users: new \OCA\OpenRegister\BackgroundJob\Support\ActorUsers(session: $this->createMock(IUserSession::class), manager: $this->createMock(IUserManager::class)),
				organisation: $this->createMock(OrganisationServiceInterface::class),
				logger: $logger ?? new NullLogger()
			),
			config: $config,
			textExtractor: $extractor,
		);
	}//end job()

	/**
	 * Run the job with these entries, as cron would (session-less origin).
	 *
	 * @param ObjectTextExtractionChunkJob     $job     The job.
	 * @param array<int, array<string, mixed>> $entries The chunk.
	 *
	 * @return void
	 */
	private function runJob(ObjectTextExtractionChunkJob $job, array $entries): void {
		$argument = (new DeferredListenerContext(userId: null, orgUuid: null, entries: $entries))->toJobArguments();
		$method = (new \ReflectionClass(objectOrClass: $job))->getMethod('run');
		$method->invoke($job, $argument);
	}//end runJob()

	/**
	 * Every object of the chunk is extracted, in order.
	 *
	 * @return void
	 */
	public function testEveryObjectOfTheChunkIsExtracted(): void {
		$this->runJob(job: $this->job(), entries: [['id' => 3], ['id' => 1], ['id' => 2]]);

		$this->assertSame([3, 1, 2], $this->extracted);
	}//end testEveryObjectOfTheChunkIsExtracted()

	/**
	 * A failing object does not stop the rest of the chunk, and its failure is logged with its id.
	 *
	 * @return void
	 */
	public function testAFailureOnOneObjectDoesNotStopTheChunk(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with(
				$this->anything(),
				$this->callback(static fn (array $context): bool => ($context['object_id'] ?? null) === 2)
			);

		$this->runJob(job: $this->job(failing: [2], logger: $logger), entries: [['id' => 1], ['id' => 2], ['id' => 3]]);

		$this->assertSame([1, 2, 3], $this->extracted);
	}//end testAFailureOnOneObjectDoesNotStopTheChunk()

	/**
	 * Entries that carry a uuid are read by it, so two objects sharing numeric id 42 in different tables are each read.
	 *
	 * @return void
	 */
	public function testEntriesWithAUuidAreReadByTheirUuid(): void {
		$this->runJob(
			job: $this->job(),
			entries: [['id' => 42, 'uuid' => 'uuid-in-table-a'], ['id' => 42, 'uuid' => 'uuid-in-table-b']]
		);

		$this->assertSame(['uuid-in-table-a', 'uuid-in-table-b'], $this->extractedByUuid);
		$this->assertSame([], $this->extracted);
	}//end testEntriesWithAUuidAreReadByTheirUuid()

	/**
	 * An entry queued before the uuid was carried has only its id, and is read by that id as before.
	 *
	 * @return void
	 */
	public function testAnEntryWithOnlyAnIdIsReadByItsId(): void {
		$this->runJob(job: $this->job(), entries: [['id' => 7], ['id' => 8, 'uuid' => 'uuid-8']]);

		$this->assertSame([7], $this->extracted);
		$this->assertSame(['uuid-8'], $this->extractedByUuid);
	}//end testAnEntryWithOnlyAnIdIsReadByItsId()

	/**
	 * An entry without a usable id is skipped.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutAnIdIsSkipped(): void {
		$this->runJob(job: $this->job(), entries: [['id' => 0], ['uuid' => 'x'], ['id' => 5]]);

		$this->assertSame([5], $this->extracted);
	}//end testAnEntryWithoutAnIdIsSkipped()

	/**
	 * objectExtractionMode none: the chunk extracts nothing, as ObjectTextExtractionJob does.
	 *
	 * @return void
	 */
	public function testNothingIsExtractedWhenObjectExtractionIsOff(): void {
		$this->runJob(job: $this->job(objectManagement: '{"objectExtractionMode":"none"}'), entries: [['id' => 1], ['id' => 2]]);

		$this->assertSame([], $this->extracted);
	}//end testNothingIsExtractedWhenObjectExtractionIsOff()
}//end class
