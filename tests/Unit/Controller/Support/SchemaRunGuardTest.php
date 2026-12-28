<?php

/**
 * Tests for the schema run lookups of the schema migration endpoints.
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

use OCA\OpenRegister\Controller\Support\RetentionPlatform;
use OCA\OpenRegister\Controller\Support\SchemaMigrationControllerServices;
use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaMigrationMappers;
use OCA\OpenRegister\Controller\Support\SchemaRunGuard;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelogMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunEntryMapperInterface;
use OCA\OpenRegister\Db\SchemaRunMapperInterface;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaObjectReaderInterface;
use OCA\OpenRegister\Service\Schema\SchemaRevalidatorInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each lookup answers its value, or the refusal the endpoint returns as it is.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
#[CoversClass(SchemaRunGuard::class)]
final class SchemaRunGuardTest extends TestCase {

	/**
	 * The schema lookup.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

	/**
	 * The run lookup.
	 *
	 * @var SchemaRunMapperInterface&MockObject
	 */
	private SchemaRunMapperInterface&MockObject $runs;

	/**
	 * The register resolution.
	 *
	 * @var SchemaObjectReaderInterface&MockObject
	 */
	private SchemaObjectReaderInterface&MockObject $reader;

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The guard under test.
	 *
	 * @var SchemaRunGuard
	 */
	private SchemaRunGuard $guard;

	/**
	 * Build the guard over mocked lookups.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->runs    = $this->createMock(SchemaRunMapperInterface::class);
		$this->reader  = $this->createMock(SchemaObjectReaderInterface::class);
		$this->request = $this->createMock(IRequest::class);
		$services      = new SchemaMigrationControllerServices(
			mappers: new SchemaMigrationMappers(
				schemaMapper: $this->schemas,
				changelogMapper: $this->createMock(SchemaChangelogMapperInterface::class),
				runMapper: $this->runs,
				runEntryMapper: $this->createMock(SchemaRunEntryMapperInterface::class)
			),
			domain: new SchemaMigrationDomain(
				revalidationService: $this->createMock(SchemaRevalidatorInterface::class),
				migrationService: $this->createMock(SchemaMigrationServiceInterface::class),
				objectReader: $this->reader
			),
			platform: new RetentionPlatform(
				jobList: $this->createMock(IJobList::class),
				userSession: $this->createMock(IUserSession::class),
				logger: $this->createMock(LoggerInterface::class)
			)
		);
		$this->guard   = new SchemaRunGuard(services: $services, request: $this->request);
	}//end setUp()

	/**
	 * Assert a refusal with its status and error.
	 *
	 * @param mixed  $actual The lookup's answer.
	 * @param int    $status The expected status.
	 * @param string $error  The expected error.
	 *
	 * @return void
	 */
	private static function assertRefused(mixed $actual, int $status, string $error): void {
		self::assertInstanceOf(JSONResponse::class, $actual);
		self::assertSame($status, $actual->getStatus());
		self::assertSame($error, $actual->getData()['error']);
	}//end assertRefused()

	/**
	 * A missing schema is a 404; an existing one is returned.
	 *
	 * @return void
	 */
	public function testFindSchemaAnswersTheSchemaOrA404(): void {
		$schema = new Schema();
		$this->schemas->method('find')->willReturnCallback(
			static function (int $id) use ($schema): Schema {
				if ($id !== 7) {
					throw new DoesNotExistException('none');
				}

				return $schema;
			}
		);

		self::assertSame($schema, $this->guard->findSchema(id: 7));
		self::assertRefused($this->guard->findSchema(id: 8), 404, 'Schema not found');
	}//end testFindSchemaAnswersTheSchemaOrA404()

	/**
	 * A schema no register contains is a 422; otherwise the register id is returned.
	 *
	 * @return void
	 */
	public function testRegisterIdOfAnswersTheRegisterOrA422(): void {
		$this->reader->method('resolveRegisterId')->willReturnMap([[7, 3], [8, null]]);

		self::assertSame(3, $this->guard->registerIdOf(id: 7));
		self::assertRefused($this->guard->registerIdOf(id: 8), 422, 'No register contains this schema');
	}//end testRegisterIdOfAnswersTheRegisterOrA422()

	/**
	 * The register of a missing schema is its 404, never a register lookup.
	 *
	 * @return void
	 */
	public function testRegisterIdForAMissingSchemaIsA404(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('none'));
		$this->reader->expects($this->never())->method('resolveRegisterId');

		self::assertRefused($this->guard->registerIdFor(id: 7), 404, 'Schema not found');
	}//end testRegisterIdForAMissingSchemaIsA404()

	/**
	 * The register of an existing schema is resolved.
	 *
	 * @return void
	 */
	public function testRegisterIdForAnExistingSchemaResolvesItsRegister(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->reader->method('resolveRegisterId')->with(7)->willReturn(3);

		self::assertSame(3, $this->guard->registerIdFor(id: 7));
	}//end testRegisterIdForAnExistingSchemaResolvesItsRegister()

	/**
	 * A plan is taken when it is an array; anything else is a 422, a missing schema a 404.
	 *
	 * @return void
	 */
	public function testRequestedPlanIsAnArrayOrRefused(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->request->method('getParam')->with('plan')->willReturnOnConsecutiveCalls(['add' => ['title']], 'rename all');

		self::assertSame(['add' => ['title']], $this->guard->requestedPlan(id: 7));
		self::assertRefused($this->guard->requestedPlan(id: 7), 422, 'A "plan" array is required');
	}//end testRequestedPlanIsAnArrayOrRefused()

	/**
	 * The plan of a missing schema is its 404, without reading the request.
	 *
	 * @return void
	 */
	public function testRequestedPlanOfAMissingSchemaIsA404(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('none'));
		$this->request->expects($this->never())->method('getParam');

		self::assertRefused($this->guard->requestedPlan(id: 7), 404, 'Schema not found');
	}//end testRequestedPlanOfAMissingSchemaIsA404()

	/**
	 * A run of the schema is returned; a missing run, or a run of another schema, is a 404.
	 *
	 * @return void
	 */
	public function testRunOfSchemaOnlyAnswersARunOfThatSchema(): void {
		$run = new SchemaRun();
		$run->setSchemaId(7);
		$this->runs->method('find')->willReturnCallback(
			static function (int $id) use ($run): SchemaRun {
				if ($id !== 11) {
					throw new DoesNotExistException('none');
				}

				return $run;
			}
		);

		self::assertSame($run, $this->guard->runOfSchema(id: 7, run: 11));
		self::assertRefused($this->guard->runOfSchema(id: 8, run: 11), 404, 'Run does not belong to this schema');
		self::assertRefused($this->guard->runOfSchema(id: 7, run: 12), 404, 'Run not found');
	}//end testRunOfSchemaOnlyAnswersARunOfThatSchema()
}//end class
