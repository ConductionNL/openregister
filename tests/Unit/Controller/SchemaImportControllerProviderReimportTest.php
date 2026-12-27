<?php

/**
 * SchemaImportController::reimport hands a provider-imported schema to the provider reimport.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\SchemaImportController;
use OCA\OpenRegister\Controller\Support\SchemaImportControllerServices;
use OCA\OpenRegister\Controller\Support\SchemaImportUpdateServices;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportAnswer;
use OCA\OpenRegister\Service\SchemaImport\SchemaImportServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A schema with a provider goes through ReimportAnswer with the request parameters; a schema
 * imported through a dialect without a provider keeps the dialect path.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
final class SchemaImportControllerProviderReimportTest extends TestCase {

	/**
	 * The controller over one stored schema with the given importSource.
	 *
	 * @param array<string, mixed> $importSource The importSource block.
	 * @param ReimportAnswer       $reimport     The provider reimport.
	 * @param SchemaImportServiceInterface $service The dialect import service.
	 *
	 * @return SchemaImportController The controller.
	 */
	private function controller(array $importSource, ReimportAnswer $reimport, SchemaImportServiceInterface $service): SchemaImportController {
		$schema = new Schema();
		$schema->setConfiguration(['importSource' => $importSource]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['apply' => true, 'acknowledgeBreaking' => true]);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => $default);

		$services = new SchemaImportControllerServices(
			importService: $service,
			schemaMapper: $schemas,
			registerMapper: $this->createMock(RegisterMapperInterface::class),
			updates: new SchemaImportUpdateServices(providerReimport: $reimport)
		);
		return new SchemaImportController('openregister', $request, $services, $this->createMock(LoggerInterface::class));
	}//end controller()

	/**
	 * A provider-imported schema is answered by the provider reimport, status and body as given.
	 *
	 * @return void
	 */
	public function testAProviderSchemaGoesThroughTheProvider(): void {
		$reimport = $this->createMock(ReimportAnswer::class);
		$reimport->expects($this->once())->method('forSchema')
			->with($this->isInstanceOf(Schema::class), ['apply' => true, 'acknowledgeBreaking' => true])
			->willReturn(['status' => 409, 'body' => ['error' => 'breaking_change']]);
		$service = $this->createMock(SchemaImportServiceInterface::class);
		$service->expects($this->never())->method('previewUpdateFromSource');

		$response = $this->controller(['provider' => 'don', 'reference' => 'api'], $reimport, $service)->reimport(3);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(['error' => 'breaking_change'], $response->getData());
	}//end testAProviderSchemaGoesThroughTheProvider()

	/**
	 * A dialect import without a provider keeps the dialect path.
	 *
	 * @return void
	 */
	public function testADialectSchemaKeepsTheDialectPath(): void {
		$reimport = $this->createMock(ReimportAnswer::class);
		$reimport->expects($this->once())->method('forSchema')->willReturn(null);
		$service = $this->createMock(SchemaImportServiceInterface::class);
		$service->expects($this->once())->method('previewUpdateFromSource')
			->willReturn(['added' => [], 'removed' => [], 'changed' => [], 'keptLocal' => [], 'conflicts' => [], 'merged' => [], 'applied' => true]);

		$response = $this->controller(['dialect' => 'ggm', 'reference' => 'X'], $reimport, $service)->reimport(3);

		$this->assertSame(200, $response->getStatus());
	}//end testADialectSchemaKeepsTheDialectPath()
}//end class
