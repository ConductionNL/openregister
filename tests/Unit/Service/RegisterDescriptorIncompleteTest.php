<?php

/**
 * Pins the `incomplete` state of the descriptor inventory.
 *
 * A register can hold its shipped version and still miss a schema, when an import
 * refused that schema and carried on. The listing says which schemas are missing.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\AppHost\AppContainerLocator;
use OCA\OpenRegister\AppHost\Service\RegisterDocumentLoader;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\AppRegisterImportRunner;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\OpenRegister\Service\CountedRegisterImport;
use OCA\OpenRegister\Service\RegisterDescriptorService;
use OCA\OpenRegister\Service\DescriptorImports;
use OCA\OpenRegister\Service\ShippedDescriptorFiles;
use OCA\OpenRegister\Service\RegisterImporters;
use OCA\OpenRegister\Service\RegisterSchemaCompleteness;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedAuthorizationDecision;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The inventory names the shipped schemas a register does not hold.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */
class RegisterDescriptorIncompleteTest extends TestCase {

	private RegisterDescriptorService $service;

	private $registerMapper;

	private $schemaMapper;

	private string $appRoot = '';

	protected function setUp(): void {
		$this->appRoot = sys_get_temp_dir() . '/or-incomplete-' . bin2hex(random_bytes(6));
		mkdir($this->appRoot . '/lib/Settings/register.d', 0o777, true);

		$appManager = $this->createMock(type: IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['fixtureapp']);
		$appManager->method('getAppPath')->willReturn($this->appRoot);

		$this->registerMapper = $this->createMock(type: RegisterMapper::class);
		$this->schemaMapper   = $this->createMock(type: SchemaMapper::class);
		$configuration        = $this->createMock(type: ConfigurationService::class);
		$catalog              = new SchemaCatalog(
			registers: $this->registerMapper,
			schemas: $this->schemaMapper,
			tables: $this->createMock(type: MagicMapperInterface::class)
		);

		$this->service = new RegisterDescriptorService(
			descriptors: new ShippedDescriptorFiles(appManager: $appManager, logger: $this->createMock(type: LoggerInterface::class)),
			registerMapper: $this->registerMapper,
			imports: new DescriptorImports(
				importers: new RegisterImporters(
					configurationService: $configuration,
					counted: new CountedRegisterImport(catalog: $catalog, decision: new ShippedAuthorizationDecision()),
					importRunner: new AppRegisterImportRunner(
						appManager: $appManager,
						containers: $this->createMock(type: AppContainerLocator::class),
						configurationService: $configuration,
						documents: new RegisterDocumentLoader(appManager: $appManager)
					)
				),
				logger: $this->createMock(type: LoggerInterface::class)
			),
			completeness: new RegisterSchemaCompleteness(catalog: $catalog)
		);
	}

	protected function tearDown(): void {
		foreach ((glob($this->appRoot . '/lib/Settings/register.d/*') ?: []) as $file) {
			unlink($file);
		}

		foreach ((glob($this->appRoot . '/lib/Settings/*.json') ?: []) as $file) {
			unlink($file);
		}

		rmdir($this->appRoot . '/lib/Settings/register.d');
		rmdir($this->appRoot . '/lib/Settings');
		rmdir($this->appRoot . '/lib');
		rmdir($this->appRoot);
	}

	/**
	 * Ship `fixtureapp_register.json`: one register `crm` at 1.0.0 listing the given schemas.
	 *
	 * @param array<int, string> $schemas The schema slugs the register lists and defines.
	 *
	 * @return void
	 */
	private function ship(array $schemas): void {
		$defined = [];
		foreach ($schemas as $slug) {
			$defined[$slug] = ['slug' => $slug, 'title' => ucfirst($slug)];
		}

		file_put_contents(
			$this->appRoot . '/lib/Settings/fixtureapp_register.json',
			json_encode(
				[
					'openapi'    => '3.0.0',
					'info'       => ['title' => 'Fixture', 'version' => '1.0.0'],
					'components' => [
						'registers' => ['crm' => ['slug' => 'crm', 'title' => 'Crm', 'version' => '1.0.0', 'schemas' => $schemas]],
						'schemas'   => $defined,
					],
				]
			)
		);
	}

	/**
	 * Put the register on the instance, holding schemas with the given slugs.
	 *
	 * @param string             $version The installed version.
	 * @param array<int, string> $held    The slugs of the schemas the register holds.
	 *
	 * @return void
	 */
	private function install(string $version, array $held): void {
		$register = new Register();
		$register->setSlug('crm');
		$register->setVersion($version);
		$register->setSchemas(range(1, count($held)));
		$this->registerMapper->method('findAll')->willReturn([$register]);

		$schemas = [];
		foreach ($held as $index => $slug) {
			$schema = new Schema();
			$schema->setSlug($slug);
			$schema->setId($index + 1);
			$schemas[] = $schema;
		}

		$this->schemaMapper->method('findMultiple')->willReturn($schemas);
	}

	public function testARegisterMissingAShippedSchemaIsIncompleteAndNamesIt(): void {
		$this->ship(schemas: ['lead', 'ticket']);
		$this->install(version: '1.0.0', held: ['lead']);

		$rows = $this->service->inventory();

		$this->assertCount(expectedCount: 1, haystack: $rows);
		$this->assertSame(expected: RegisterDescriptorService::STATE_INCOMPLETE, actual: $rows[0]['state']);
		$this->assertSame(expected: ['ticket'], actual: $rows[0]['missingSchemas']);
		$this->assertSame(expected: '1.0.0', actual: $rows[0]['installedVersion']);
	}

	public function testASchemaAFragmentAddsCountsAsShipped(): void {
		$this->ship(schemas: ['lead']);
		file_put_contents(
			$this->appRoot . '/lib/Settings/register.d/15-ticket.json',
			json_encode(['components' => ['schemas' => ['ticket' => ['slug' => 'ticket', 'title' => 'Ticket']]]])
		);
		$this->install(version: '1.0.0', held: ['lead']);

		$rows = $this->service->inventory();

		$this->assertSame(expected: RegisterDescriptorService::STATE_INCOMPLETE, actual: $rows[0]['state']);
		$this->assertSame(expected: ['ticket'], actual: $rows[0]['missingSchemas']);
	}

	public function testARegisterHoldingEveryShippedSchemaKeepsItsState(): void {
		$this->ship(schemas: ['lead', 'ticket']);
		$this->install(version: '1.0.0', held: ['Ticket', 'lead']);

		$rows = $this->service->inventory();

		$this->assertSame(expected: RegisterDescriptorService::STATE_CURRENT, actual: $rows[0]['state']);
		$this->assertArrayNotHasKey(key: 'missingSchemas', array: $rows[0]);
	}

	public function testABehindRegisterThatMissesASchemaIsIncomplete(): void {
		$this->ship(schemas: ['lead', 'ticket']);
		$this->install(version: '0.9.0', held: ['lead']);

		$rows = $this->service->inventory();

		$this->assertSame(expected: RegisterDescriptorService::STATE_INCOMPLETE, actual: $rows[0]['state']);
		$this->assertSame(expected: '0.9.0', actual: $rows[0]['installedVersion']);
	}

	public function testAnAbsentRegisterStaysAbsent(): void {
		$this->ship(schemas: ['lead', 'ticket']);
		$this->registerMapper->method('findAll')->willReturn([]);

		$rows = $this->service->inventory();

		$this->assertSame(expected: RegisterDescriptorService::STATE_ABSENT, actual: $rows[0]['state']);
		$this->assertArrayNotHasKey(key: 'missingSchemas', array: $rows[0]);
	}

	public function testARegisterWithNoSchemasAtAllMissesEveryShippedOne(): void {
		$this->ship(schemas: ['lead', 'ticket']);
		$register = new Register();
		$register->setSlug('crm');
		$register->setVersion('1.0.0');
		$this->registerMapper->method('findAll')->willReturn([$register]);
		$this->schemaMapper->expects($this->never())->method('findMultiple');

		$rows = $this->service->inventory();

		$this->assertSame(expected: ['lead', 'ticket'], actual: $rows[0]['missingSchemas']);
	}

	public function testTwoDescriptorsOfOneRegisterAddTheirShippedSchemasUp(): void {
		$this->ship(schemas: ['lead']);
		file_put_contents(
			$this->appRoot . '/lib/Settings/extra_register.json',
			json_encode(
				[
					'components' => [
						'registers' => ['crm' => ['slug' => 'crm', 'title' => 'Crm', 'version' => '1.0.0', 'schemas' => ['ticket']]],
						'schemas'   => ['ticket' => ['slug' => 'ticket']],
					],
				]
			)
		);
		$this->install(version: '1.0.0', held: ['ticket']);

		$rows = $this->service->inventory();

		$this->assertSame(expected: RegisterDescriptorService::STATE_INCOMPLETE, actual: $rows[0]['state']);
		$this->assertSame(expected: ['lead'], actual: $rows[0]['missingSchemas']);
	}
}
