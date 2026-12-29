<?php

/**
 * SchemaMigrationRuns unit tests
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\RetentionPlatform;
use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaMigrationMappers;
use OCA\OpenRegister\Controller\Support\SchemaMigrationRuns;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelogMapper;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunEntryMapper;
use OCA\OpenRegister\Db\SchemaRunMapper;
use OCA\OpenRegister\Service\Schema\SchemaMigrationService;
use OCA\OpenRegister\Service\Schema\SchemaObjectReader;
use OCA\OpenRegister\Service\Schema\SchemaRevalidationService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\BackgroundJob\IJobList;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(SchemaMigrationRuns::class)]
#[UsesClass(RetentionPlatform::class)]
#[UsesClass(SchemaMigrationDomain::class)]
#[UsesClass(SchemaMigrationMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJsonTrait::class)]
final class SchemaMigrationRunsTest extends TestCase {

	private SchemaMapperInterface&MockObject $schemas;

	private SchemaRunMapper&MockObject $runMapper;

	private SchemaObjectReader&MockObject $reader;

	private SchemaMigrationService&MockObject $migration;

	private SchemaMigrationRuns $runs;

	protected function setUp(): void {
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->runMapper = $this->createMock(SchemaRunMapper::class);
		$this->reader    = $this->createMock(SchemaObjectReader::class);
		$this->migration = $this->createMock(SchemaMigrationService::class);

		$this->runs = new SchemaMigrationRuns(
			mappers: new SchemaMigrationMappers($this->schemas, $this->createMock(SchemaChangelogMapper::class), $this->runMapper, $this->createMock(SchemaRunEntryMapper::class)),
			domain: new SchemaMigrationDomain($this->createMock(SchemaRevalidationService::class), $this->migration, $this->reader, null),
			platform: new RetentionPlatform(jobList: $this->createMock(IJobList::class), userSession: $this->createMock(IUserSession::class), logger: new NullLogger())
		);
	}//end setUp()

	public function testAMissingRunIsRefusedWith404(): void {
		$this->runMapper->method('find')->willThrowException(new DoesNotExistException('gone'));

		$result = $this->runs->runOfSchema(id: 3, run: 9);

		$this->assertSame(404, $result->getStatus());
		$this->assertSame(['error' => 'Run not found'], $result->getData());
	}//end testAMissingRunIsRefusedWith404()

	public function testARunOfAnotherSchemaIsRefusedWith404(): void {
		$run = new SchemaRun();
		$run->setSchemaId(4);
		$this->runMapper->method('find')->willReturn($run);

		$result = $this->runs->runOfSchema(id: 3, run: 9);

		$this->assertSame(404, $result->getStatus());
		$this->assertSame(['error' => 'Run does not belong to this schema'], $result->getData());
	}//end testARunOfAnotherSchemaIsRefusedWith404()

	public function testARunOfTheSchemaIsReturned(): void {
		$run = new SchemaRun();
		$run->setSchemaId(3);
		$this->runMapper->method('find')->willReturn($run);

		$this->assertSame($run, $this->runs->runOfSchema(id: 3, run: 9));
	}//end testARunOfTheSchemaIsReturned()

	public function testRollbackOfAForeignRunNeverReachesTheMigrationService(): void {
		$run = new SchemaRun();
		$run->setSchemaId(4);
		$this->runMapper->method('find')->willReturn($run);
		$this->migration->expects($this->never())->method('rollback');

		$this->assertSame(404, $this->runs->rollback(id: 3, run: 9)->getStatus());
	}//end testRollbackOfAForeignRunNeverReachesTheMigrationService()

	public function testRevalidatingAMissingSchemaIsRefusedWith404(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('gone'));

		$result = $this->runs->revalidate(id: 3, proposed: null);

		$this->assertSame(404, $result->getStatus());
		$this->assertSame(['error' => 'Schema not found'], $result->getData());
	}//end testRevalidatingAMissingSchemaIsRefusedWith404()

	public function testASchemaInNoRegisterIsRefusedWith422(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->reader->method('resolveRegisterId')->willReturn(null);

		$result = $this->runs->revalidate(id: 3, proposed: null);

		$this->assertSame(422, $result->getStatus());
		$this->assertSame(['error' => 'No register contains this schema'], $result->getData());
	}//end testASchemaInNoRegisterIsRefusedWith422()

	public function testAMigrationWithoutAPlanArrayIsRefusedWith422(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->migration->expects($this->never())->method('startMigration');

		$result = $this->runs->migrate(id: 3, plan: 'not a plan', options: []);

		$this->assertSame(422, $result->getStatus());
		$this->assertSame(['error' => 'A "plan" array is required'], $result->getData());
	}//end testAMigrationWithoutAPlanArrayIsRefusedWith422()

	public function testAPreviewOfAnInvalidPlanListsTheProblems(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->migration->method('validatePlan')->willReturn(['rename of a missing property']);

		$result = $this->runs->previewMigration(id: 3, plan: ['rename' => []], sampleSize: 5);

		$this->assertSame(422, $result->getStatus());
		$this->assertSame(['error' => 'Invalid migration plan', 'problems' => ['rename of a missing property']], $result->getData());
	}//end testAPreviewOfAnInvalidPlanListsTheProblems()

	public function testAValidPreviewAnswersTheSampleWithNoWarningsWhenNoneAreConfigured(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->migration->method('validatePlan')->willReturn([]);
		$this->reader->method('resolveRegisterId')->willReturn(7);
		$this->migration->expects($this->once())->method('previewSample')->willReturn([['id' => 1]]);

		$result = $this->runs->previewMigration(id: 3, plan: ['rename' => []], sampleSize: 5);

		$this->assertSame(200, $result->getStatus());
		$this->assertSame(['results' => [['id' => 1]], 'warnings' => []], $result->getData());
	}//end testAValidPreviewAnswersTheSampleWithNoWarningsWhenNoneAreConfigured()
}//end class
