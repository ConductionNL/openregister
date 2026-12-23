<?php

/**
 * Unit tests for JSON-LD mapping validation on the schemas API (json-ld-output).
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\SchemasController;
use OCA\OpenRegister\Tests\Unit\Controller\Support\SchemasControllerFactory;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use OCA\OpenRegister\Service\Schemas\FacetResultCacheClearer;
use OCA\OpenRegister\Service\Schemas\SchemaCacheHandler;
use OCA\OpenRegister\Service\SchemaService;
use OCA\OpenRegister\Files\Service\UploadService;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SchemasControllerJsonLdMappingTest extends TestCase {
	private IRequest $request;
	private SchemaMapper $schemaMapper;
	private SchemasController $controller;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);

		$userSession = $this->createMock(\OCP\IUserSession::class);
		$user = $this->createMock(\OCP\IUser::class);
		$user->method('getUID')->willReturn('admin');
		$userSession->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(\OCP\IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn(['admin']);
		$groupManager->method('isAdmin')->willReturn(true);

		$container = $this->createMock(\Psr\Container\ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function ($id) use ($userSession, $groupManager) {
				if ($id === \OCP\IUserSession::class) {
					return $userSession;
				}

				if ($id === \OCP\IGroupManager::class) {
					return $groupManager;
				}

				return null;
			}
		);

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('linkToRouteAbsolute')->willReturn('https://nc.test/ctx');

		$this->controller = SchemasControllerFactory::create(
			$this->request,
			$this->createMock(IAppConfig::class),
			$this->schemaMapper,
			// Slot 5: `$registerMapper`, inserted mid-list rather than appended.
			$this->createMock(\OCA\OpenRegister\Db\RegisterMapper::class),
			$this->createMock(MagicMapper::class),
			$this->createMock(UploadService::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(OrganisationService::class),
			$this->createMock(SchemaCacheHandler::class),
			$this->createMock(FacetResultCacheClearer::class),
			$this->createMock(SchemaService::class),
			$this->createMock(LoggerInterface::class),
			$container,
			$this->createMock(SchemaVersioningService::class),
			new JsonLdContextService($urlGenerator)
		);
	}

	public function testCreateRejectsInvalidMapping(): void {
		$this->request->method('getParams')->willReturn(
			[
				'title' => 'Persoon',
				'configuration' => [
					'jsonld' => ['properties' => ['name' => 'just a label']],
				],
			]
		);

		// The mapper must never be reached for an invalid mapping.
		$this->schemaMapper->expects($this->never())->method('createFromArray');

		$response = $this->controller->create();

		$this->assertSame(400, $response->getStatus());
		$this->assertArrayHasKey('errors', $response->getData());
	}

	/**
	 * Invalid mapping is rejected on save: a schema UPDATE whose
	 * jsonld.properties maps `name` to the non-IRI 'just a label' fails with
	 * 400 and a structured error, and nothing is written, so the stored
	 * configuration is unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/json-ld-output/spec.md#scenario-invalid-mapping-is-rejected-on-save
	 */
	public function testUpdateRejectsInvalidMappingAndWritesNothing(): void {
		$stored = new \OCA\OpenRegister\Db\Schema();
		$stored->setId(5);
		$stored->setTitle('Persoon');
		$stored->setConfiguration(['jsonld' => ['properties' => ['name' => 'https://schema.org/name']]]);
		$this->schemaMapper->method('find')->willReturn($stored);
		$this->request->method('getParams')->willReturn(
			[
				'title' => 'Persoon',
				'configuration' => [
					'jsonld' => ['properties' => ['name' => 'just a label']],
				],
			]
		);

		$this->schemaMapper->expects($this->never())->method('update');
		$this->schemaMapper->expects($this->never())->method('updateFromArray');

		$response = $this->controller->update(5);

		$this->assertSame(400, $response->getStatus());
		$this->assertArrayHasKey('errors', $response->getData());
		$this->assertSame(['jsonld' => ['properties' => ['name' => 'https://schema.org/name']]], $stored->getConfiguration());
	}//end testUpdateRejectsInvalidMappingAndWritesNothing()

	public function testCreateAcceptsValidMapping(): void {
		$this->request->method('getParams')->willReturn(
			[
				'title' => 'Persoon',
				'configuration' => [
					'jsonld' => [
						'@vocab' => 'https://schema.org/',
						'properties' => ['name' => 'https://schema.org/name'],
					],
				],
			]
		);

		$schema = new Schema();
		$schema->setId(1);
		$this->schemaMapper->expects($this->once())->method('createFromArray')->willReturn($schema);

		$response = $this->controller->create();

		$this->assertSame(201, $response->getStatus());
	}
	/**
	 * 🔴 ASSERTED FROM THE CALLER, not from the guard. The operand check had
	 * a full implementation and a full set of messages and no call site at
	 * all, and a unit test of the guard alone would have passed the whole
	 * time it was dead. What this pins is that `create()` reaches it.
	 *
	 * @return void
	 */
	public function testCreateRefusesAFilterReadingAPropertyTheSchemaDoesNotDeclare(): void {
		$this->request->method('getParams')->willReturn(
			[
				'title' => 'Zaak',
				'properties' => [
					'municipality' => ['type' => 'string'],
					'caseType' => [
						'$ref' => 'case-type',
						'x-openregister-reference-filter' => [
							['field' => 'municipality', 'op' => 'eq', 'from' => 'gemeente'],
						],
					],
				],
			]
		);

		$far = new Schema();
		$far->setProperties(['municipality' => ['type' => 'string']]);
		$this->schemaMapper->method('find')->willReturn($far);

		// Nothing is written: the author is refused before the schema exists.
		$this->schemaMapper->expects($this->never())->method('createFromArray');

		$response = $this->controller->create();

		$this->assertSame(422, $response->getStatus());
		$this->assertStringContainsString('this schema does not declare it', $response->getData()['error']);
	}

	/**
	 * The control: the same payload with the operand declared saves.
	 *
	 * @return void
	 */
	public function testCreateAcceptsAFilterWhoseOperandsBothExist(): void {
		$this->request->method('getParams')->willReturn(
			[
				'title' => 'Zaak',
				'properties' => [
					'municipality' => ['type' => 'string'],
					'caseType' => [
						'$ref' => 'case-type',
						'x-openregister-reference-filter' => [
							['field' => 'municipality', 'op' => 'eq', 'from' => 'municipality'],
						],
					],
				],
			]
		);

		$far = new Schema();
		$far->setProperties(['municipality' => ['type' => 'string']]);

		$created = new Schema();
		$created->setId(1);
		$this->schemaMapper->method('find')->willReturn($far);
		$this->schemaMapper->expects($this->once())->method('createFromArray')->willReturn($created);

		$this->assertSame(201, $this->controller->create()->getStatus());
	}
}
