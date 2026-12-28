<?php

/**
 * Unit tests for ImportedSchemaTables.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\ImportedSchemaTables;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each imported schema's magic table is reconciled in every register that
 * lists it, and no failure escapes.
 */
class ImportedSchemaTablesTest extends TestCase {

	private RegisterMapperInterface&MockObject $registerMapper;

	private MagicMapperInterface&MockObject $magicMapper;

	private LoggerInterface&MockObject $logger;

	private ImportedSchemaTables $tables;

	/**
	 * Build the reconciler with mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->registerMapper = $this->createMock(RegisterMapperInterface::class);
		$this->magicMapper = $this->createMock(MagicMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->tables = new ImportedSchemaTables(
			mappers: ['registers' => $this->registerMapper, 'tables' => $this->magicMapper],
			logger: $this->logger
		);
	}//end setUp()

	/**
	 * A schema entity with an id and a slug.
	 *
	 * @param int|null $id   The schema id.
	 * @param string   $slug The schema slug.
	 *
	 * @return Schema
	 */
	private static function schema(?int $id, string $slug='page'): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		return $schema;
	}//end schema()

	/**
	 * A register entity with an id.
	 *
	 * @param int $id The register id.
	 *
	 * @return Register
	 */
	private static function register(int $id): Register {
		$register = new Register();
		$register->setId($id);
		return $register;
	}//end register()

	/**
	 * The table is ensured once in every register that lists the schema.
	 *
	 * @return void
	 */
	public function testEnsuresTheTableInEveryOwningRegister(): void {
		$schema = self::schema(id: 41);
		$this->registerMapper->expects($this->once())->method('getAllRegisterIdsWithSchema')->with(41)->willReturn([7, 8]);
		$this->registerMapper->expects($this->exactly(2))->method('find')
			->willReturnCallback(static fn (int $id): Register => self::register(id: $id));

		$ensured = [];
		$this->magicMapper->expects($this->exactly(2))->method('ensureTableForRegisterSchema')
			->willReturnCallback(
				static function (Register $register, Schema $given) use (&$ensured, $schema): bool {
					self::assertSame($schema, $given);
					$ensured[] = $register->getId();
					return true;
				}
			);
		$this->logger->expects($this->never())->method('warning');

		$this->tables->reconcile(schemas: [$schema]);

		self::assertSame([7, 8], $ensured);
	}//end testEnsuresTheTableInEveryOwningRegister()

	/**
	 * Registers are looked up with RBAC and multitenancy bypassed.
	 *
	 * @return void
	 */
	public function testLooksUpTheRegisterWithoutRbacOrMultitenancy(): void {
		$this->registerMapper->method('getAllRegisterIdsWithSchema')->willReturn(['9']);
		$this->registerMapper->expects($this->once())->method('find')
			->with(9, false, false)
			->willReturn(self::register(id: 9));

		$this->tables->reconcile(schemas: [self::schema(id: 41)]);
	}//end testLooksUpTheRegisterWithoutRbacOrMultitenancy()

	/**
	 * Entries that are not a schema with an id are skipped without any lookup.
	 *
	 * @return void
	 */
	public function testSkipsEntriesThatAreNotPersistedSchemas(): void {
		$this->registerMapper->expects($this->never())->method('getAllRegisterIdsWithSchema');
		$this->magicMapper->expects($this->never())->method('ensureTableForRegisterSchema');

		$this->tables->reconcile(schemas: ['page', ['id' => 3], self::schema(id: null), null]);
	}//end testSkipsEntriesThatAreNotPersistedSchemas()

	/**
	 * A register that fails is logged with its context, and the next register still runs.
	 *
	 * @return void
	 */
	public function testAFailingRegisterIsLoggedAndTheNextOneStillRuns(): void {
		$this->registerMapper->method('getAllRegisterIdsWithSchema')->willReturn(['66', 8]);
		$this->registerMapper->method('find')->willReturnCallback(
			static function (int $id): Register {
				if ($id === 66) {
					throw new \RuntimeException('register 66 broken');
				}

				return self::register(id: $id);
			}
		);
		$this->magicMapper->expects($this->once())->method('ensureTableForRegisterSchema')->willReturn(true);

		$this->logger->expects($this->once())->method('warning')->with(
			'[ImportHandler] Failed to reconcile magic table for imported schema',
			$this->callback(
				static function (array $context): bool {
					unset($context['line']);
					self::assertSame(
						[
							'file' => 'ImportedSchemaTables.php',
							'schema_id' => 41,
							'schema_slug' => 'page',
							'register_id' => '66',
							'error' => 'register 66 broken',
						],
						['file' => basename((string)$context['file'])] + $context
					);
					return true;
				}
			)
		);

		$this->tables->reconcile(schemas: [self::schema(id: 41)]);
	}//end testAFailingRegisterIsLoggedAndTheNextOneStillRuns()

	/**
	 * A failing register lookup is logged and skips that schema, and the next schema still runs.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsLoggedAndTheNextSchemaStillRuns(): void {
		$this->registerMapper->method('getAllRegisterIdsWithSchema')->willReturnCallback(
			static function (int $schemaId): array {
				if ($schemaId === 99) {
					throw new \RuntimeException('ids lookup failed');
				}

				return [7];
			}
		);
		$this->registerMapper->method('find')->willReturn(self::register(id: 7));
		$this->magicMapper->expects($this->once())->method('ensureTableForRegisterSchema')->willReturn(true);

		$this->logger->expects($this->once())->method('warning')->with(
			'[ImportHandler] Could not resolve registers for imported schema; magic table not reconciled',
			$this->callback(
				static function (array $context): bool {
					self::assertSame(99, $context['schema_id']);
					self::assertSame('ids lookup failed', $context['error']);
					self::assertSame('ImportedSchemaTables.php', basename((string)$context['file']));
					return true;
				}
			)
		);

		$this->tables->reconcile(schemas: [self::schema(id: 99), self::schema(id: 42)]);
	}//end testAFailingLookupIsLoggedAndTheNextSchemaStillRuns()
}//end class
