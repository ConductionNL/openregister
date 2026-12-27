<?php

/**
 * Tail test for SchemaImportController: a typed refusal while persisting an import keeps its status.
 *
 * Persisting the imported schema can be refused with a typed exception
 * (here NotAuthorizedException); that refusal is answered 403 through the
 * shared exception map, not as the generic "failed to persist" 500.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/apphost-settings-plane/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\SchemaImportController;
use OCA\OpenRegister\Controller\Support\SchemaImportControllerServices;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
use OCA\OpenRegister\Service\SchemaImport\SchemaImportService;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(SchemaImportController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaImportControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SchemaImportUpdateServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ImportOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ImportedSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading::class)]
#[UsesClass(NotAuthorizedException::class)]
final class SchemaImportControllerTailTest extends TestCase {

	public function testATypedRefusalWhilePersistingIsAnswered403(): void {
		$params = ['reference' => 'Persoon'];
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		$request->method('getParams')->willReturn($params);

		$service = $this->createMock(SchemaImportService::class);
		$service->method('import')->willReturn(
			new ImportedSchema(['heading' => new ImportedSchemaHeading('Persoon', 'd'), 'definition' => new ImportedSchemaDefinition(['naam' => []], []), 'importSource' => ['dialect' => 'ggm'], 'unknownRequested' => ['x']])
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('createFromArray')->willThrowException(new NotAuthorizedException('Schemas are created by administrators'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$controller = new SchemaImportController(
			'openregister',
			$request,
			new SchemaImportControllerServices(
				importService: $service,
				schemaMapper: $schemas,
				registerMapper: $this->createMock(RegisterMapperInterface::class),
				updates: new \OCA\OpenRegister\Controller\Support\SchemaImportUpdateServices(versioning: $this->createMock(SchemaVersioningService::class))
			),
			$logger
		);

		$response = $controller->import('ggm');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['message' => 'Schemas are created by administrators', 'error' => 'not-authorized'], $response->getData());
	}
}
