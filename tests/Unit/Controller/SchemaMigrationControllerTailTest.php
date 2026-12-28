<?php

/**
 * Tail test for SchemaMigrationController::run(): an outcome filter that is not text filters nothing.
 *
 * The run's report lists every entry when the `outcome` parameter is not a
 * string; the entry query is asked with no outcome.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\SchemaMigrationController;
use OCA\OpenRegister\Controller\Support\RetentionPlatform;
use OCA\OpenRegister\Controller\Support\SchemaMigrationControllerServices;
use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaMigrationConversion;
use OCA\OpenRegister\Controller\Support\SchemaMigrationRun;
use OCA\OpenRegister\Controller\Support\SchemaMigrationServices;
use OCA\OpenRegister\Controller\Support\SchemaMigrationMappers;
use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\SchemaChangelogMapper;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunEntryMapper;
use OCA\OpenRegister\Db\SchemaRunMapper;
use OCA\OpenRegister\Service\Schema\PropertyConversionServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaMigrationService;
use OCA\OpenRegister\Service\Schema\SchemaObjectReader;
use OCA\OpenRegister\Service\Schema\SchemaRevalidationService;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(SchemaMigrationController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RetentionPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaMigrationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaMigrationDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaMigrationMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\OutcomeFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJsonTrait::class)]
final class SchemaMigrationControllerTailTest extends TestCase {

	public function testAnOutcomeThatIsNotTextFiltersNothing(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => (['outcome' => ['failed']][$key] ?? $default));

		$run = new SchemaRun();
		$run->setId(9);
		$run->setSchemaId(3);
		$runs = $this->createMock(SchemaRunMapper::class);
		$runs->method('find')->with(9)->willReturn($run);
		$entries = $this->createMock(SchemaRunEntryMapper::class);
		$entries->expects($this->once())->method('findByRun')
			->with(9, $this->callback(static fn (OutcomeFilter $filter): bool => (new \ReflectionProperty(OutcomeFilter::class, 'outcome'))->getValue($filter) === null))
			->willReturn([]);

		$controller = new SchemaMigrationController(
			$request,
			new SchemaMigrationControllerServices(
				mappers: new SchemaMigrationMappers($this->createMock(SchemaMapperInterface::class), $this->createMock(SchemaChangelogMapper::class), $runs, $entries),
				domain: new SchemaMigrationDomain(
					migration: new SchemaMigrationRun(
						services: new SchemaMigrationServices(
							revalidationService: $this->createMock(SchemaRevalidationService::class),
							migrationService: $this->createMock(SchemaMigrationService::class)
						),
						objectReader: $this->createMock(SchemaObjectReader::class)
					),
					conversion: new SchemaMigrationConversion(
						conversions: $this->createMock(PropertyConversionServiceInterface::class)
					)
				),
				platform: new RetentionPlatform(jobList: $this->createMock(IJobList::class), userSession: $this->createMock(IUserSession::class), logger: new NullLogger())
			)
		);

		$response = $controller->run(3, 9);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(9, $response->getData()['id']);
		$this->assertSame([], $response->getData()['entries']);
	}
}
