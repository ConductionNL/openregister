<?php

/**
 * SchemaMigrationSupportTest — the read, input and action classes behind SchemaMigrationController.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\RetentionPlatform;
use OCA\OpenRegister\Controller\Support\SchemaMigrationActions;
use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaMigrationInput;
use OCA\OpenRegister\Controller\Support\SchemaMigrationMappers;
use OCA\OpenRegister\Controller\Support\SchemaRunReads;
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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Refusals and the 201 of the schema migration support classes.
 */
final class SchemaMigrationSupportTest extends TestCase {

	/**
	 * The request every class reads.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * Schema lookup.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface $schemas;

	/**
	 * Run lookup.
	 *
	 * @var SchemaRunMapperInterface&MockObject
	 */
	private SchemaRunMapperInterface $runs;

	/**
	 * Register lookup of a schema.
	 *
	 * @var SchemaObjectReaderInterface&MockObject
	 */
	private SchemaObjectReaderInterface $reader;

	/**
	 * The migration service.
	 *
	 * @var SchemaMigrationServiceInterface&MockObject
	 */
	private SchemaMigrationServiceInterface $migrations;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request    = $this->createMock(IRequest::class);
		$this->schemas    = $this->createMock(SchemaMapperInterface::class);
		$this->runs       = $this->createMock(SchemaRunMapperInterface::class);
		$this->reader     = $this->createMock(SchemaObjectReaderInterface::class);
		$this->migrations = $this->createMock(SchemaMigrationServiceInterface::class);
	}//end setUp()

	/**
	 * The mappers over the mocks.
	 *
	 * @return SchemaMigrationMappers The mappers.
	 */
	private function mappers(): SchemaMigrationMappers {
		return new SchemaMigrationMappers(
			schemaMapper: $this->schemas,
			changelogMapper: $this->createMock(SchemaChangelogMapperInterface::class),
			runMapper: $this->runs,
			runEntryMapper: $this->createMock(SchemaRunEntryMapperInterface::class)
		);
	}//end mappers()

	/**
	 * The domain over the mocks.
	 *
	 * @return SchemaMigrationDomain The domain.
	 */
	private function domain(): SchemaMigrationDomain {
		return new SchemaMigrationDomain(
			revalidationService: $this->createMock(SchemaRevalidatorInterface::class),
			migrationService: $this->migrations,
			objectReader: $this->reader
		);
	}//end domain()

	/**
	 * The input class over the mocks.
	 *
	 * @return SchemaMigrationInput The input.
	 */
	private function input(): SchemaMigrationInput {
		return new SchemaMigrationInput(domain: $this->domain(), mappers: $this->mappers(), request: $this->request);
	}//end input()

	/**
	 * A run that does not exist answers 404.
	 *
	 * @return void
	 */
	public function testAMissingRunAnswers404(): void {
		$this->runs->method('find')->willThrowException(new DoesNotExistException('gone'));

		$answer = (new SchemaRunReads(mappers: $this->mappers(), request: $this->request))->ofSchema(id: 1, run: 9);

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(404, $answer->getStatus());
		$this->assertSame(['error' => 'Run not found'], $answer->getData());
	}//end testAMissingRunAnswers404()

	/**
	 * A run of another schema answers 404 and is not handed on.
	 *
	 * @return void
	 */
	public function testARunOfAnotherSchemaAnswers404(): void {
		$run = new SchemaRun();
		$run->setSchemaId(2);
		$this->runs->method('find')->willReturn($run);

		$answer = (new SchemaRunReads(mappers: $this->mappers(), request: $this->request))->ofSchema(id: 1, run: 9);

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(['error' => 'Run does not belong to this schema'], $answer->getData());
	}//end testARunOfAnotherSchemaAnswers404()

	/**
	 * A run of the schema is handed on.
	 *
	 * @return void
	 */
	public function testARunOfTheSchemaIsReturned(): void {
		$run = new SchemaRun();
		$run->setSchemaId(1);
		$this->runs->method('find')->willReturn($run);

		$this->assertSame($run, (new SchemaRunReads(mappers: $this->mappers(), request: $this->request))->ofSchema(id: 1, run: 9));
	}//end testARunOfTheSchemaIsReturned()

	/**
	 * A request without a plan, or for an unknown schema, is refused before the service sees it.
	 *
	 * @return void
	 */
	public function testAPlanIsRequiredAndTheSchemaMustExist(): void {
		$this->request->method('getParam')->willReturn(null);
		$this->migrations->expects($this->never())->method('validatePlan');

		$missing = $this->input()->requestedPlan(id: 1);
		$this->assertInstanceOf(JSONResponse::class, $missing);
		$this->assertSame(422, $missing->getStatus());

		$this->schemas->method('find')->willThrowException(new DoesNotExistException('gone'));
		$unknown = $this->input()->requestedPlan(id: 1);
		$this->assertInstanceOf(JSONResponse::class, $unknown);
		$this->assertSame(404, $unknown->getStatus());
	}//end testAPlanIsRequiredAndTheSchemaMustExist()

	/**
	 * A plan the service finds problems in answers 422 with the problems.
	 *
	 * @return void
	 */
	public function testAnInvalidPlanAnswers422WithItsProblems(): void {
		$this->request->method('getParam')->willReturn([['op' => 'x']]);
		$this->migrations->method('validatePlan')->willReturn(['op x is unknown']);

		$answer = $this->input()->validPlan(id: 1);

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(422, $answer->getStatus());
		$this->assertSame(['error' => 'Invalid migration plan', 'problems' => ['op x is unknown']], $answer->getData());
	}//end testAnInvalidPlanAnswers422WithItsProblems()

	/**
	 * A valid plan is handed on as sent.
	 *
	 * @return void
	 */
	public function testAValidPlanIsReturned(): void {
		$this->request->method('getParam')->willReturn([['op' => 'rename']]);
		$this->migrations->method('validatePlan')->willReturn([]);

		$this->assertSame([['op' => 'rename']], $this->input()->validPlan(id: 1));
	}//end testAValidPlanIsReturned()

	/**
	 * A schema in no register answers 422.
	 *
	 * @return void
	 */
	public function testASchemaInNoRegisterAnswers422(): void {
		$this->reader->method('resolveRegisterId')->willReturn(null);

		$answer = $this->input()->registerIdOf(id: 1);

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(422, $answer->getStatus());
	}//end testASchemaInNoRegisterAnswers422()

	/**
	 * The preview sample defaults to the service's size.
	 *
	 * @return void
	 */
	public function testThePreviewSampleDefaultsToTheServicesSize(): void {
		$this->request->method('getParam')->willReturn(null);

		$this->assertSame(SchemaMigrationServiceInterface::DEFAULT_PREVIEW_SAMPLE, $this->input()->sampleSize());
	}//end testThePreviewSampleDefaultsToTheServicesSize()

	/**
	 * A rollback of a run that is not the schema's is refused without calling the service.
	 *
	 * @return void
	 */
	public function testARollbackOfAnotherSchemasRunIsRefused(): void {
		$run = new SchemaRun();
		$run->setSchemaId(2);
		$this->runs->method('find')->willReturn($run);
		$this->migrations->expects($this->never())->method('rollback');
		$reads   = new SchemaRunReads(mappers: $this->mappers(), request: $this->request);
		$actions = new SchemaMigrationActions(
			domain: $this->domain(),
			platform: new RetentionPlatform(
				jobList: $this->createMock(IJobList::class),
				userSession: $this->createMock(IUserSession::class),
				logger: $this->createMock(LoggerInterface::class)
			),
			input: $this->input(),
			reads: $reads
		);

		$answer = $actions->rollback(id: 1, run: 9);

		$this->assertSame(404, $answer->getStatus());
	}//end testARollbackOfAnotherSchemasRunIsRefused()
}//end class
