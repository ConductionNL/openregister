<?php

/**
 * Tests for the schema migration and revalidation runs of the schema migration endpoints.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Controller\Support\RetentionPlatform;
use OCA\OpenRegister\Controller\Support\SchemaMigrationControllerServices;
use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaMigrationMappers;
use OCA\OpenRegister\Controller\Support\SchemaMigrationRuns;
use OCA\OpenRegister\Controller\Support\SchemaRunGuard;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelogMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Exception\SchemaRunConcurrencyException;
use OCA\OpenRegister\Service\Schema\MigrationRequest;
use OCA\OpenRegister\Service\Schema\RenameReferenceWarnings;
use OCA\OpenRegister\Service\Schema\RevalidationRequest;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaObjectReaderInterface;
use OCA\OpenRegister\Service\Schema\SchemaRevalidatorInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A run that starts is enqueued and answered as created; every refusal keeps its status.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
#[CoversClass(SchemaMigrationRuns::class)]
#[UsesClass(SchemaRunGuard::class)]
final class SchemaMigrationRunsTest extends TestCase {

	/**
	 * The revalidation service.
	 *
	 * @var SchemaRevalidatorInterface&MockObject
	 */
	private SchemaRevalidatorInterface&MockObject $revalidator;

	/**
	 * The migration service.
	 *
	 * @var SchemaMigrationServiceInterface&MockObject
	 */
	private SchemaMigrationServiceInterface&MockObject $migrations;

	/**
	 * The run lookup.
	 *
	 * @var SchemaRunMapperInterface&MockObject
	 */
	private SchemaRunMapperInterface&MockObject $runs;

	/**
	 * The job list.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList&MockObject $jobs;

	/**
	 * The rename warnings.
	 *
	 * @var RenameReferenceWarnings&MockObject
	 */
	private RenameReferenceWarnings&MockObject $warnings;

	/**
	 * The request parameters.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	/**
	 * Build the runs for schema 7 in register 3, called by alice.
	 *
	 * @return SchemaMigrationRuns The runs.
	 */
	private function runs(): SchemaMigrationRuns {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$reader = $this->createMock(SchemaObjectReaderInterface::class);
		$reader->method('resolveRegisterId')->willReturn(3);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(fn (string $name): mixed => ($this->params[$name] ?? null));

		$services = new SchemaMigrationControllerServices(
			mappers: new SchemaMigrationMappers(
				schemaMapper: $schemas,
				changelogMapper: $this->createMock(SchemaChangelogMapperInterface::class),
				runMapper: $this->runs,
				runEntryMapper: $this->createMock(SchemaRunEntryMapperInterface::class)
			),
			domain: new SchemaMigrationDomain(
				revalidationService: $this->revalidator,
				migrationService: $this->migrations,
				objectReader: $reader,
				renameWarnings: $this->warnings
			),
			platform: new RetentionPlatform(jobList: $this->jobs, userSession: $session, logger: $this->createMock(LoggerInterface::class))
		);

		return new SchemaMigrationRuns(services: $services, request: $request);
	}//end runs()

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->revalidator = $this->createMock(SchemaRevalidatorInterface::class);
		$this->migrations  = $this->createMock(SchemaMigrationServiceInterface::class);
		$this->runs        = $this->createMock(SchemaRunMapperInterface::class);
		$this->jobs        = $this->createMock(IJobList::class);
		$this->warnings    = $this->createMock(RenameReferenceWarnings::class);
	}//end setUp()

	/**
	 * A run of schema 7 with id 11.
	 *
	 * @return SchemaRun The run.
	 */
	private static function schemaRun(): SchemaRun {
		$run = new SchemaRun();
		$run->setId(11);
		$run->setSchemaId(7);

		return $run;
	}//end schemaRun()

	/**
	 * A revalidation runs against the proposed definition, is enqueued and answered as created.
	 *
	 * @return void
	 */
	public function testARevalidationIsStartedEnqueuedAndCreated(): void {
		$this->params = ['proposedDefinition' => ['properties' => []]];
		$this->revalidator->expects($this->once())->method('startRevalidation')
			->with(
				$this->callback(
					static fn (RevalidationRequest $r): bool => $r->schemaId === 7 && $r->registerId === 3 && $r->proposedDefinition === ['properties' => []]
				),
				'alice'
			)
			->willReturn(self::schemaRun());
		$this->jobs->expects($this->once())->method('add')->with(JobHandles::SCHEMA_RUN, ['run_id' => 11]);

		self::assertSame(201, $this->runs()->revalidate(id: 7)->getStatus());
	}//end testARevalidationIsStartedEnqueuedAndCreated()

	/**
	 * A proposed definition that is not an array means the current one; a concurrent run is a 409.
	 *
	 * @return void
	 */
	public function testARevalidationWithoutDefinitionOrAlreadyRunning(): void {
		$this->params = ['proposedDefinition' => 'not a definition'];
		$this->revalidator->method('startRevalidation')
			->with($this->callback(static fn (RevalidationRequest $r): bool => $r->proposedDefinition === null))
			->willThrowException(new SchemaRunConcurrencyException('busy'));
		$this->jobs->expects($this->never())->method('add');

		$response = $this->runs()->revalidate(id: 7);

		self::assertSame(409, $response->getStatus());
		self::assertSame(['error' => 'busy'], $response->getData());
	}//end testARevalidationWithoutDefinitionOrAlreadyRunning()

	/**
	 * An invalid plan is refused with its problems before any preview.
	 *
	 * @return void
	 */
	public function testAPreviewOfAnInvalidPlanIsRefused(): void {
		$this->params = ['plan' => ['bogus' => true]];
		$this->migrations->method('validatePlan')->willReturn(['unknown step bogus']);
		$this->migrations->expects($this->never())->method('previewSample');

		$response = $this->runs()->preview(id: 7);

		self::assertSame(422, $response->getStatus());
		self::assertSame(['error' => 'Invalid migration plan', 'problems' => ['unknown step bogus']], $response->getData());
	}//end testAPreviewOfAnInvalidPlanIsRefused()

	/**
	 * A valid plan is previewed on the requested sample, with the rename warnings.
	 *
	 * @return void
	 */
	public function testAPreviewSamplesAndWarns(): void {
		$this->params = ['plan' => ['rename' => ['a' => 'b']], 'sample' => '5'];
		$this->migrations->method('validatePlan')->willReturn([]);
		$this->migrations->expects($this->once())->method('previewSample')
			->with($this->callback(static fn (MigrationRequest $r): bool => $r->registerId === 3 && $r->plan === ['rename' => ['a' => 'b']]), 5)
			->willReturn([['uuid' => 'x']]);
		$this->warnings->method('forPlan')->with(['rename' => ['a' => 'b']])->willReturn([['flow' => 'f']]);

		$response = $this->runs()->preview(id: 7);

		self::assertSame(['results' => [['uuid' => 'x']], 'warnings' => [['flow' => 'f']]], $response->getData());
	}//end testAPreviewSamplesAndWarns()

	/**
	 * A migration runs with the requested options (none when they are not an array), enqueued and created.
	 *
	 * @return void
	 */
	public function testAMigrationIsStartedWithItsOptions(): void {
		$this->params = ['plan' => ['add' => ['title']], 'options' => ['dryRun' => true]];
		$options = [];
		$this->migrations->expects($this->exactly(2))->method('startMigration')
			->with($this->anything(), 'alice')
			->willReturnCallback(
				static function (MigrationRequest $r) use (&$options): SchemaRun {
					$options[] = $r->options;
					return self::schemaRun();
				}
			);
		$this->jobs->expects($this->exactly(2))->method('add');

		self::assertSame(201, $this->runs()->migrate(id: 7)->getStatus());
		$this->params['options'] = 'not options';
		self::assertSame(201, $this->runs()->migrate(id: 7)->getStatus());
		self::assertSame([['dryRun' => true], []], $options);
	}//end testAMigrationIsStartedWithItsOptions()

	/**
	 * A plan the service refuses is a 422 with the reason; a concurrent run is a 409.
	 *
	 * @return void
	 */
	public function testARefusedMigrationKeepsItsStatus(): void {
		$this->params = ['plan' => ['add' => ['title']]];
		$this->migrations->method('startMigration')->willReturnOnConsecutiveCalls(
			$this->throwException(new InvalidArgumentException('no such property')),
			$this->throwException(new SchemaRunConcurrencyException('busy'))
		);

		$refused = $this->runs()->migrate(id: 7);
		self::assertSame(422, $refused->getStatus());
		self::assertSame(['error' => 'Invalid migration plan', 'problems' => ['no such property']], $refused->getData());
		self::assertSame(409, $this->runs()->migrate(id: 7)->getStatus());
	}//end testARefusedMigrationKeepsItsStatus()

	/**
	 * A migration without a plan array is refused before the service is asked.
	 *
	 * @return void
	 */
	public function testAMigrationWithoutAPlanIsRefused(): void {
		$this->migrations->expects($this->never())->method('startMigration');

		self::assertSame(422, $this->runs()->migrate(id: 7)->getStatus());
	}//end testAMigrationWithoutAPlanIsRefused()

	/**
	 * A rollback of the schema's run answers the result; its refusals keep their status.
	 *
	 * @return void
	 */
	public function testARollbackAnswersTheResultOrItsRefusal(): void {
		$this->runs->method('find')->willReturn(self::schemaRun());
		$this->migrations->method('rollback')->with(11, 'alice')->willReturnOnConsecutiveCalls(
			self::schemaRun(),
			$this->throwException(new InvalidArgumentException('not a migration')),
			$this->throwException(new SchemaRunConcurrencyException('busy'))
		);

		self::assertSame(200, $this->runs()->rollback(id: 7, run: 11)->getStatus());
		self::assertSame(['error' => 'not a migration'], $this->runs()->rollback(id: 7, run: 11)->getData());
		self::assertSame(409, $this->runs()->rollback(id: 7, run: 11)->getStatus());
		self::assertSame(404, $this->runs()->rollback(id: 8, run: 11)->getStatus());
	}//end testARollbackAnswersTheResultOrItsRefusal()
}//end class
