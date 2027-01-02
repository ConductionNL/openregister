<?php

/**
 * The migration request the schema migration actions build for a preview and for a run.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\SchemaMigrationController;
use OCA\OpenRegister\Controller\Support\RetentionPlatform;
use OCA\OpenRegister\Controller\Support\SchemaMigrationControllerServices;
use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaMigrationMappers;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelogMapper;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunEntryMapper;
use OCA\OpenRegister\Db\SchemaRunMapper;
use OCA\OpenRegister\Service\Schema\MigrationRequest;
use OCA\OpenRegister\Service\Schema\SchemaMigrationService;
use OCA\OpenRegister\Service\Schema\SchemaObjectReader;
use OCA\OpenRegister\Service\Schema\SchemaRevalidationService;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A preview and a run both check the plan before the register, and only a run carries the options.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\SchemaMigrationActions::class)]
#[UsesClass(SchemaMigrationController::class)]
#[UsesClass(RetentionPlatform::class)]
#[UsesClass(SchemaMigrationControllerServices::class)]
#[UsesClass(SchemaMigrationDomain::class)]
#[UsesClass(SchemaMigrationMappers::class)]
#[UsesClass(MigrationRequest::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RequestIntParam::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaMigrationInput::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaRunReads::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaRun::class)]
class SchemaMigrationActionsRequestTest extends TestCase {

	/**
	 * The plan the requests carry.
	 */
	private const PLAN = [['op' => 'rename', 'from' => 'omschrijving', 'to' => 'toelichting']];

	/**
	 * The migration service.
	 *
	 * @var SchemaMigrationService&MockObject
	 */
	private SchemaMigrationService&MockObject $migration;

	/**
	 * The register lookup.
	 *
	 * @var SchemaObjectReader&MockObject
	 */
	private SchemaObjectReader&MockObject $reader;

	/**
	 * The job list.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList&MockObject $jobs;

	/**
	 * Fresh collaborators for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->migration = $this->createMock(SchemaMigrationService::class);
		$this->migration->method('validatePlan')->willReturn([]);
		$this->reader = $this->createMock(SchemaObjectReader::class);
		$this->jobs   = $this->createMock(IJobList::class);
	}//end setUp()

	/**
	 * A controller over the given request parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return SchemaMigrationController
	 */
	private function controller(array $params): SchemaMigrationController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());

		return new SchemaMigrationController(
			$request,
			new SchemaMigrationControllerServices(
				mappers: new SchemaMigrationMappers(
					$schemas,
					$this->createMock(SchemaChangelogMapper::class),
					$this->createMock(SchemaRunMapper::class),
					$this->createMock(SchemaRunEntryMapper::class)
				),
				domain: new SchemaMigrationDomain(
					revalidationService: $this->createMock(SchemaRevalidationService::class),
					migrationService: $this->migration,
					objectReader: $this->reader
				),
				platform: new RetentionPlatform(jobList: $this->jobs, userSession: $this->createMock(IUserSession::class), logger: new NullLogger())
			)
		);
	}//end controller()

	/**
	 * A run starts with the schema, its register, the plan and the options, and is queued.
	 *
	 * @return void
	 */
	public function testARunCarriesThePlanAndTheOptions(): void {
		$this->reader->method('resolveRegisterId')->willReturn(9);
		$run = new SchemaRun();
		$run->setId(41);
		$started = null;
		$this->migration->method('startMigration')->willReturnCallback(
			static function (MigrationRequest $request) use (&$started, $run): SchemaRun {
				$started = $request;
				return $run;
			}
		);
		$this->jobs->expects($this->once())->method('add');

		$response = $this->controller(params: ['plan' => self::PLAN, 'options' => ['stopOnError' => true]])->migrate(3);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame([3, 9, self::PLAN, ['stopOnError' => true]], [$started->schemaId, $started->registerId, $started->plan, $started->options]);
	}//end testARunCarriesThePlanAndTheOptions()

	/**
	 * A run on a schema no register holds is refused before anything starts.
	 *
	 * @return void
	 */
	public function testARunWithoutARegisterIsRefused(): void {
		$this->reader->method('resolveRegisterId')->willReturn(null);
		$this->migration->expects($this->never())->method('startMigration');

		$response = $this->controller(params: ['plan' => self::PLAN])->migrate(3);

		$this->assertSame(422, $response->getStatus());
		$this->assertSame('No register contains this schema', $response->getData()['error']);
	}//end testARunWithoutARegisterIsRefused()

	/**
	 * A preview samples with the plan and no options, even when the request sends some.
	 *
	 * @return void
	 */
	public function testAPreviewCarriesThePlanWithoutOptions(): void {
		$this->reader->method('resolveRegisterId')->willReturn(9);
		$previewed = null;
		$this->migration->method('previewSample')->willReturnCallback(
			static function (MigrationRequest $request) use (&$previewed): array {
				$previewed = $request;
				return [];
			}
		);

		$response = $this->controller(params: ['plan' => self::PLAN, 'options' => ['stopOnError' => true]])->previewMigration(3);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([3, 9, self::PLAN, []], [$previewed->schemaId, $previewed->registerId, $previewed->plan, $previewed->options]);
	}//end testAPreviewCarriesThePlanWithoutOptions()

	/**
	 * A preview without a plan is refused before the register is looked up.
	 *
	 * @return void
	 */
	public function testAPreviewWithoutAPlanIsRefusedFirst(): void {
		$this->reader->expects($this->never())->method('resolveRegisterId');

		$response = $this->controller(params: [])->previewMigration(3);

		$this->assertSame(422, $response->getStatus());
		$this->assertSame('A "plan" array is required', $response->getData()['error']);
	}//end testAPreviewWithoutAPlanIsRefusedFirst()
}//end class
