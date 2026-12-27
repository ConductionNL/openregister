<?php

/**
 * Starting, previewing and rolling back the runs of the schema-migration routes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Controller\Support\MigrationStart;
use OCA\OpenRegister\Controller\Support\RetentionPlatform;
use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaRunStarter;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Exception\SchemaRunConcurrencyException;
use OCA\OpenRegister\Service\Schema\MigrationRequest;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaObjectReaderInterface;
use OCA\OpenRegister\Service\Schema\SchemaRevalidatorInterface;
use OCP\BackgroundJob\IJobList;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for SchemaRunStarter.
 */
class SchemaRunStarterTest extends TestCase {

	/**
	 * The migration service.
	 *
	 * @var SchemaMigrationServiceInterface&MockObject
	 */
	private SchemaMigrationServiceInterface&MockObject $migrations;

	/**
	 * The revalidation service.
	 *
	 * @var SchemaRevalidatorInterface&MockObject
	 */
	private SchemaRevalidatorInterface&MockObject $revalidations;

	/**
	 * The job list.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList&MockObject $jobs;

	/**
	 * The starter under test, for user "alice".
	 *
	 * @var SchemaRunStarter
	 */
	private SchemaRunStarter $starter;

	/**
	 * Set up the starter over mocked services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->migrations    = $this->createMock(SchemaMigrationServiceInterface::class);
		$this->revalidations = $this->createMock(SchemaRevalidatorInterface::class);
		$this->jobs          = $this->createMock(IJobList::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$domain = new SchemaMigrationDomain(
			revalidationService: $this->revalidations,
			migrationService: $this->migrations,
			objectReader: $this->createMock(SchemaObjectReaderInterface::class)
		);
		$this->starter = new SchemaRunStarter(
			domain: $domain,
			platform: new RetentionPlatform(jobList: $this->jobs, userSession: $session, logger: $this->createMock(LoggerInterface::class))
		);
	}//end setUp()

	/**
	 * A started migration is queued as a job and answered 201, started by the current user with the options.
	 *
	 * @return void
	 */
	public function testAStartedMigrationIsQueuedAndAnswered201(): void {
		$run = new SchemaRun();
		$run->setId(42);
		$this->migrations->expects($this->once())->method('startMigration')
			->with($this->callback(static fn (MigrationRequest $r) => $r->schemaId === 1 && $r->registerId === 2 && $r->options === ['dry' => true]), 'alice')
			->willReturn($run);
		$this->jobs->expects($this->once())->method('add')->with(JobHandles::SCHEMA_RUN, ['run_id' => 42]);

		$answer = $this->starter->migrate(start: new MigrationStart(schemaId: 1, registerId: 2, plan: ['a' => 'b']), options: ['dry' => true]);

		$this->assertSame(201, $answer->getStatus());
	}//end testAStartedMigrationIsQueuedAndAnswered201()

	/**
	 * An invalid plan is a 422 naming the problem, and a running run is a 409; neither is queued.
	 *
	 * @return void
	 */
	public function testRefusedMigrationsAreNotQueued(): void {
		$this->migrations->method('startMigration')->willReturnOnConsecutiveCalls(
			$this->throwException(new InvalidArgumentException('bad step')),
			$this->throwException(new SchemaRunConcurrencyException('busy'))
		);
		$this->jobs->expects($this->never())->method('add');
		$start = new MigrationStart(schemaId: 1, registerId: 2, plan: []);

		$invalid = $this->starter->migrate(start: $start, options: []);
		$this->assertSame(422, $invalid->getStatus());
		$this->assertSame(['error' => 'Invalid migration plan', 'problems' => ['bad step']], $invalid->getData());
		$this->assertSame(409, $this->starter->migrate(start: $start, options: [])->getStatus());
	}//end testRefusedMigrationsAreNotQueued()

	/**
	 * A revalidation that is already running is a 409.
	 *
	 * @return void
	 */
	public function testARunningRevalidationIsA409(): void {
		$this->revalidations->method('startRevalidation')->willThrowException(new SchemaRunConcurrencyException('busy'));

		$answer = $this->starter->revalidate(schemaId: 1, registerId: 2, proposed: null);

		$this->assertSame(409, $answer->getStatus());
		$this->assertSame(['error' => 'busy'], $answer->getData());
	}//end testARunningRevalidationIsA409()

	/**
	 * A preview reads the sample size from the parameter, or the service's default without one.
	 *
	 * @return void
	 */
	public function testThePreviewSampleSize(): void {
		$sizes = [];
		$this->migrations->method('previewSample')->willReturnCallback(
			static function (MigrationRequest $request, int $sampleSize) use (&$sizes): array {
				$sizes[] = $sampleSize;
				return [['id' => 'o-1']];
			}
		);
		$start = new MigrationStart(schemaId: 1, registerId: 2, plan: []);

		$answer = $this->starter->preview(start: $start, sample: '5');
		$this->starter->preview(start: $start, sample: null);

		$this->assertSame(['results' => [['id' => 'o-1']], 'warnings' => []], $answer->getData());
		$this->assertSame([5, SchemaMigrationServiceInterface::DEFAULT_PREVIEW_SAMPLE], $sizes);
	}//end testThePreviewSampleSize()

	/**
	 * A rollback that cannot run is a 422.
	 *
	 * @return void
	 */
	public function testARollbackThatCannotRunIsA422(): void {
		$this->migrations->method('rollback')->with(9, 'alice')->willThrowException(new InvalidArgumentException('not rollbackable'));

		$answer = $this->starter->rollback(run: 9);

		$this->assertSame(422, $answer->getStatus());
		$this->assertSame(['error' => 'not rollbackable'], $answer->getData());
	}//end testARollbackThatCannotRunIsA422()
}//end class
