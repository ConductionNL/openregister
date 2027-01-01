<?php

/**
 * Unit tests for ImportedSchemaTables.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\ImportedSchemaTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Locks which magic tables ImportedSchemaTables reconciles and what it logs when one fails.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
#[CoversClass(ImportedSchemaTables::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ImportedSchemaTablesTest extends TestCase
{

	/** @var RegisterMapperInterface&MockObject The register lookups. */
	private RegisterMapperInterface&MockObject $registers;

	/** @var MagicMapperInterface&MockObject The table writer. */
	private MagicMapperInterface&MockObject $magic;

	/** @var LoggerInterface&MockObject The logger. */
	private LoggerInterface&MockObject $logger;

	/** @var ImportedSchemaTables The class under test. */
	private ImportedSchemaTables $tables;

	protected function setUp(): void {
		parent::setUp();
		$this->registers = $this->createMock(type: RegisterMapperInterface::class);
		$this->magic = $this->createMock(type: MagicMapperInterface::class);
		$this->logger = $this->createMock(type: LoggerInterface::class);
		$this->tables = new ImportedSchemaTables(registerMapper: $this->registers, magicMapper: $this->magic, logger: $this->logger);
	}//end setUp()

	/**
	 * A schema with an id, as an import result holds it.
	 *
	 * @param int|null $id   The schema id.
	 * @param string   $slug The schema slug.
	 *
	 * @return Schema
	 */
	private function schema(?int $id, string $slug = 'page'): Schema {
		$schema = new Schema();
		if ($id !== null) {
			$schema->setId($id);
		}
		$schema->setSlug($slug);
		return $schema;
	}//end schema()

	/**
	 * A register with an id.
	 *
	 * @param int $id The register id.
	 *
	 * @return Register
	 */
	private function register(int $id): Register {
		$register = new Register();
		$register->setId($id);
		return $register;
	}//end register()

	public function testEveryOwningRegisterGetsTheSchemaTable(): void {
		$schema = $this->schema(id: 41);
		$this->registers->expects($this->once())->method('getAllRegisterIdsWithSchema')->with(41)->willReturn([7, 8]);
		$this->registers->method('find')->willReturnCallback(
			function (int|string $id, bool $_rbac = true, bool $_multitenancy = true): Register {
				$this->assertFalse(condition: $_rbac, message: 'the register is read without RBAC');
				$this->assertFalse(condition: $_multitenancy, message: 'the register is read without multitenancy');
				return $this->register(id: (int)$id);
			}
		);

		$ensured = [];
		$this->magic->method('ensureTableForRegisterSchema')->willReturnCallback(
			function (Register $register, Schema $tableSchema) use (&$ensured, $schema): bool {
				$this->assertSame(expected: $schema, actual: $tableSchema);
				$ensured[] = $register->getId();
				return true;
			}
		);
		$this->logger->expects($this->never())->method('warning');

		$this->tables->reconcile(schemas: [$schema]);

		$this->assertSame(expected: [7, 8], actual: $ensured);
	}//end testEveryOwningRegisterGetsTheSchemaTable()

	/**
	 * The remembered column check goes before the table is ensured.
	 *
	 * @return void
	 */
	public function testARememberedColumnCheckIsForgottenBeforeTheTableIsEnsured(): void {
		$schema = $this->schema(id: 41);
		$this->registers->method('getAllRegisterIdsWithSchema')->willReturn([7]);
		$this->registers->method('find')->willReturn($this->register(id: 7));

		$calls = [];
		$this->magic->method('forgetVerifiedColumns')->willReturnCallback(
			function () use (&$calls): void {
				$calls[] = 'forget';
			}
		);
		$this->magic->method('ensureTableForRegisterSchema')->willReturnCallback(
			function () use (&$calls): bool {
				$calls[] = 'ensure';
				return true;
			}
		);

		$this->tables->reconcile(schemas: [$schema]);

		$this->assertSame(expected: ['forget', 'ensure'], actual: $calls, message: 'the remembered check goes first, so the columns are verified again');
	}//end testARememberedColumnCheckIsForgottenBeforeTheTableIsEnsured()

	public function testEntriesThatAreNotStoredSchemasAreSkipped(): void {
		$this->registers->expects($this->never())->method('getAllRegisterIdsWithSchema');
		$this->magic->expects($this->never())->method('ensureTableForRegisterSchema');

		$this->tables->reconcile(schemas: [$this->schema(id: null), ['id' => 5], 'schema', null]);
	}//end testEntriesThatAreNotStoredSchemasAreSkipped()

	public function testAFailingTableIsLoggedAndTheNextRegisterStillRuns(): void {
		$this->registers->method('getAllRegisterIdsWithSchema')->willReturn([66, 8]);
		$this->registers->method('find')->willReturnCallback(
			function (int|string $id): Register {
				if ((int)$id === 66) {
					throw new RuntimeException('register 66 broken');
				}
				return $this->register(id: (int)$id);
			}
		);
		$this->magic->expects($this->once())->method('ensureTableForRegisterSchema')->willReturn(true);

		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message, array $context = []) use (&$warnings): void {
				$warnings[] = [(string)$message, $context];
			}
		);

		$this->tables->reconcile(schemas: [$this->schema(id: 41, slug: 'page')]);

		$this->assertCount(expectedCount: 1, haystack: $warnings);
		$this->assertSame(expected: '[ImportHandler] Failed to reconcile magic table for imported schema', actual: $warnings[0][0]);
		$this->assertSame(expected: 41, actual: $warnings[0][1]['schema_id']);
		$this->assertSame(expected: 'page', actual: $warnings[0][1]['schema_slug']);
		$this->assertSame(expected: 66, actual: $warnings[0][1]['register_id']);
		$this->assertSame(expected: 'register 66 broken', actual: $warnings[0][1]['error']);
	}//end testAFailingTableIsLoggedAndTheNextRegisterStillRuns()

	public function testAFailingRegisterLookupIsLoggedAndSkipsTheSchema(): void {
		$this->registers->method('getAllRegisterIdsWithSchema')->willReturnCallback(
			function (int $schemaId): array {
				if ($schemaId === 99) {
					throw new RuntimeException('ids lookup failed');
				}
				return [3];
			}
		);
		$this->registers->method('find')->willReturnCallback(fn (int|string $id): Register => $this->register(id: (int)$id));

		$ensured = [];
		$this->magic->method('ensureTableForRegisterSchema')->willReturnCallback(
			function (Register $register, Schema $schema) use (&$ensured): bool {
				$ensured[] = $schema->getId();
				return true;
			}
		);
		$this->logger->expects($this->once())->method('warning')->with(
			'[ImportHandler] Could not resolve registers for imported schema; magic table not reconciled',
			$this->callback(
				callback: fn (array $context): bool => $context['schema_id'] === 99 && $context['error'] === 'ids lookup failed'
			)
		);

		$this->tables->reconcile(schemas: [$this->schema(id: 99), $this->schema(id: 12)]);

		$this->assertSame(expected: [12], actual: $ensured, message: 'the schema after the failed lookup is still reconciled');
	}//end testAFailingRegisterLookupIsLoggedAndSkipsTheSchema()
}//end class
