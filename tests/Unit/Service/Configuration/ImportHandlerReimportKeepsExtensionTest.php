<?php

/**
 * A forced re-import of an app's base schema leaves a schema that extends it alone.
 *
 * Runs the real ImportHandler, SchemaImportSteps and ShippedConfigurationGuard
 * over an in-memory schema table and baseline store: the app's install creates
 * the base schema, an administrator adds a schema extending it, a forced
 * re-import writes the base again, and the extension is read back untouched,
 * still naming the base by the same id. Only the storage boundaries are doubled.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md#requirement-re-importing-a-base-schema-does-not-disturb-schemas-that-extend-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Configuration\ImportedSchemaLookup;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\SchemaImportOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\ShippedBaseline\DescriptorParts;
use OCA\OpenRegister\Service\ShippedBaseline\DivergenceComparator;
use OCA\OpenRegister\Service\ShippedBaseline\GuardedDescriptorMerge;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedAuditTrail;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedBaselineStore;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedConfigurationGuard;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedDefinition;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * A forced re-import of an app's base schema leaves a schema that extends it alone.
 *
 * The schema table holds the app's base schema and an administrator's extension
 * of it (allOf naming the base by id, with its own property). The re-import runs
 * the same importSchema the descriptor re-import runs for each shipped schema.
 */
class ImportHandlerReimportKeepsExtensionTest extends TestCase {

	/**
	 * The schema table, by id.
	 *
	 * @var array<int, Schema>
	 */
	private array $rows = [];

	/**
	 * The ids every update wrote to.
	 *
	 * @var list<int>
	 */
	private array $updatedIds = [];

	/**
	 * Recorded baselines by subject.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $baselines = [];

	/**
	 * A schema table over $this->rows.
	 *
	 * @return SchemaMapper
	 */
	private function schemas(): SchemaMapper {
		$mapper = $this->createMock(originalClassName: SchemaMapper::class);
		$mapper->method('findByApplicationAndSlug')->willReturnCallback(
			function (string $slug): ?Schema {
				foreach ($this->rows as $row) {
					if ($row->getSlug() === $slug) {
						return $row;
					}
				}

				return null;
			}
		);
		$mapper->method('find')->willReturnCallback(
			function (int|string $id): Schema {
				return $this->rows[(int) $id] ?? throw new DoesNotExistException('none');
			}
		);
		$mapper->method('update')->willReturnCallback(
			function (Schema $schema): Schema {
				$this->updatedIds[] = (int) $schema->getId();
				return $schema;
			}
		);
		$mapper->method('createFromArray')->willReturnCallback(
			function (array $object): Schema {
				$id     = ($this->rows === [] ? 7 : (max(array_keys($this->rows)) + 1));
				$schema = new Schema();
				(new ReflectionProperty($schema, 'id'))->setValue($schema, $id);
				$this->rows[$id] = $this->write(schema: $schema, object: $object);
				return $this->rows[$id];
			}
		);
		$mapper->method('updateFromArray')->willReturnCallback(
			function (int $id, array $object): Schema {
				$this->updatedIds[] = $id;
				$this->rows[$id] = $this->write(schema: $this->rows[$id], object: $object);
				return $this->rows[$id];
			}
		);
		$mapper->expects($this->never())->method('delete');

		return $mapper;
	}//end schemas()

	/**
	 * Write the columns this test reads onto a schema.
	 *
	 * @param Schema               $schema The schema row.
	 * @param array<string, mixed> $object The definition written.
	 *
	 * @return Schema
	 */
	private function write(Schema $schema, array $object): Schema {
		$schema->setSlug((string) ($object['slug'] ?? $schema->getSlug()));
		$schema->setTitle((string) ($object['title'] ?? $schema->getTitle()));
		$schema->setVersion((string) ($object['version'] ?? $schema->getVersion()));
		if (array_key_exists('properties', $object) === true) {
			$schema->setProperties($object['properties']);
		}

		if (array_key_exists('allOf', $object) === true) {
			$schema->setAllOf($object['allOf']);
		}

		return $schema;
	}//end write()

	/**
	 * The real guard over an in-memory baseline store.
	 *
	 * @return ShippedConfigurationGuard
	 */
	private function guard(): ShippedConfigurationGuard {
		$store = $this->createMock(originalClassName: ShippedBaselineStore::class);
		$store->method('schemaSubject')->willReturnCallback(static fn (string $slug): string => 'schema:' . $slug);
		$store->method('read')->willReturnCallback(fn (string $subject): ?array => ($this->baselines[$subject] ?? null));
		$store->method('record')->willReturnCallback(
			function (string $subject, ShippedDefinition $shipped): bool {
				$this->baselines[$subject] = ['definition' => $shipped->definition, 'app' => $shipped->app, 'appVersion' => $shipped->appVersion, 'recordedAt' => '2026-12-30T00:00:00+00:00'];
				return true;
			}
		);

		$parts = new DescriptorParts();
		$comparator = new DivergenceComparator(parts: $parts);
		$audit = $this->createMock(originalClassName: AuditTrailMapper::class);
		$audit->method('insertAuditTrails')->willReturnArgument(0);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);

		return new ShippedConfigurationGuard(
			baselines: $store,
			merge: new GuardedDescriptorMerge(parts: $parts, comparator: $comparator),
			trail: new ShippedAuditTrail(audit: $audit, session: $session, logger: $this->createMock(originalClassName: LoggerInterface::class)),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end guard()

	/**
	 * The import handler with the real schema steps and guard.
	 *
	 * @return ImportHandler
	 */
	private function handler(): ImportHandler {
		return new ImportHandler(
			catalog: new \OCA\OpenRegister\Db\SchemaCatalog(
				registers: $this->createMock(originalClassName: RegisterMapper::class),
				schemas: $this->schemas(),
				tables: $this->createMock(originalClassName: MagicMapper::class)
			),
			services: new \OCA\OpenRegister\Service\Configuration\ImportHandlerServices(
				records: new \OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords(
					configurations: $this->createMock(originalClassName: ConfigurationMapper::class),
					mappings: $this->createMock(originalClassName: MappingMapper::class),
					appConfig: $this->createMock(originalClassName: IAppConfig::class)
				),
				schemaSteps: new \OCA\OpenRegister\Service\Configuration\SchemaImportSteps(
					shippedGuard: $this->guard()
				),
				objectService: $this->createMock(originalClassName: ObjectService::class),
				appDataPath: '/tmp',
				logger: $this->createMock(originalClassName: LoggerInterface::class)
			)
		);
	}//end handler()

	/**
	 * What the app ships for its base schema, at a version.
	 *
	 * @param string $version   The app version.
	 * @param string $nameTitle The title the app gives the name property.
	 *
	 * @return array<string, mixed>
	 */
	private function shipped(string $version, string $nameTitle): array {
		return [
			'slug'       => 'person',
			'title'      => 'Person',
			'version'    => $version,
			'properties' => [
				'name' => ['type' => 'string', 'title' => $nameTitle],
			],
		];
	}//end shipped()

	/**
	 * Import the base schema the way the descriptor re-import does, forced.
	 *
	 * @param ImportHandler        $handler    The handler.
	 * @param array<string, mixed> $definition The shipped definition.
	 * @param string               $version    The app version.
	 * @param bool                 $force      Whether the version gate is forced.
	 *
	 * @return void
	 */
	private function import(ImportHandler $handler, array $definition, string $version, bool $force): void {
		$handler->importSchema(
			definition: new ImportedSchemaLookup(data: $definition, options: new SchemaImportOptions(appId: 'hrapp', version: $version, force: $force)),
			slugsAndIdsMap: []
		);
	}//end import()

	/**
	 * A forced re-import of the base updates the base in place and leaves the extension alone.
	 *
	 * @return void
	 */
	public function testAForcedReimportOfTheBaseLeavesItsExtensionAlone(): void {
		$handler = $this->handler();
		$this->import(handler: $handler, definition: $this->shipped(version: '1.0.0', nameTitle: 'Name'), version: '1.0.0', force: false);
		$this->assertArrayHasKey(key: 7, array: $this->rows, message: 'the install created the base schema');

		// An administrator extends the base with a schema of their own.
		$extension = new Schema();
		(new ReflectionProperty($extension, 'id'))->setValue($extension, 8);
		$extension->setSlug('employee');
		$extension->setTitle('Employee');
		$extension->setAllOf([7]);
		$extension->setProperties(['department' => ['type' => 'string', 'title' => 'Department']]);
		$this->rows[8] = $extension;
		$this->updatedIds = [];

		$this->import(handler: $handler, definition: $this->shipped(version: '1.0.0', nameTitle: 'Full name'), version: '1.0.0', force: true);

		$this->assertNotContains(needle: 8, haystack: $this->updatedIds, message: 'the extension is not written');
		$this->assertSame(expected: $extension, actual: $this->rows[8], message: 'the extending schema still exists');
		$this->assertSame(
			expected: ['department' => ['type' => 'string', 'title' => 'Department']],
			actual: $this->rows[8]->getProperties(),
			message: 'its own properties are unchanged'
		);
		$this->assertSame(expected: [7], actual: $this->rows[8]->getAllOf(), message: 'it still names the base by id');
		$this->assertCount(expectedCount: 2, haystack: $this->rows, message: 'no second base schema was created');
		$this->assertSame(
			expected: 'Full name',
			actual: $this->rows[7]->getProperties()['name']['title'],
			message: 'the forced re-import landed on the base'
		);
	}//end testAForcedReimportOfTheBaseLeavesItsExtensionAlone()
}//end class
