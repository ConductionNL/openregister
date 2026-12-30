<?php

/**
 * occ openregister:encryption:rotate-key re-wraps every encrypted value under the new key, and again changes nothing (#2709).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\EncryptedColumns;
use OCA\OpenRegister\Command\FieldKeyRewrap;
use OCA\OpenRegister\Command\MagicTableSelection;
use OCA\OpenRegister\Command\RotateFieldEncryptionKeyCommand;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\FieldEncryptionHandler;
use OCA\OpenRegister\Service\FieldEncryptionKeyRing;
use OCA\OpenRegister\Tests\Unit\Service\FieldEncryptionKeyRotationTest;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Rotation over an in-memory magic table.
 */
final class RotateFieldEncryptionKeyCommandTest extends TestCase {

	/**
	 * The table rows by id.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $rows = [];

	/**
	 * The app config store.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	private bool $failWrites = false;

	private function ring(): FieldEncryptionKeyRing {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = ''): string => $this->config[$key] ?? $default);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturnCallback(static fn (int $length): string => substr(str_repeat(bin2hex(random_bytes(8)), 8), 0, $length));

		return new FieldEncryptionKeyRing($appConfig, $random);
	}//end ring()

	private function handler(): FieldEncryptionHandler {
		return new FieldEncryptionHandler(FieldEncryptionKeyRotationTest::crypto($this), new NullLogger(), $this->ring());
	}//end handler()

	private function queryBuilder(): IQueryBuilder {
		$ctx = ['set' => [], 'id' => null];
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(
			function (string $column, mixed $value) use (&$ctx): string {
				if ($column === '_id') {
					$ctx['id'] = $value;
				}

				return 'eq';
			}
		);
		$expr->method('isNotNull')->willReturn('not null');
		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'andWhere', 'update'] as $method) {
			$qb->method($method)->willReturn($qb);
		}

		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnArgument(0);
		$qb->method('set')->willReturnCallback(
			function (string $column, mixed $value) use ($qb, &$ctx) {
				$ctx['set'][$column] = $value;
				return $qb;
			}
		);
		$qb->method('executeQuery')->willReturnCallback(
			function () {
				$remaining = array_values($this->rows);
				$result = $this->createMock(IResult::class);
				$result->method('fetch')->willReturnCallback(static function () use (&$remaining) {
					return ($remaining === []) ? false : array_shift($remaining);
				});
				return $result;
			}
		);
		$qb->method('executeStatement')->willReturnCallback(
			function () use (&$ctx): int {
				if ($this->failWrites === true) {
					throw new \RuntimeException('write refused');
				}

				$this->rows[$ctx['id']] = array_replace($this->rows[$ctx['id']], $ctx['set']);
				return 1;
			}
		);

		return $qb;
	}//end queryBuilder()

	private function command(): RotateFieldEncryptionKeyCommand {
		$schema = new Schema();
		$schema->setId(10);
		$schema->setSlug('persoon');
		$schema->setProperties(['bsn' => ['type' => 'string', 'x-openregister-encrypted' => true], 'name' => ['type' => 'string']]);
		$register = new Register();
		$register->setId(1);
		$register->setSlug('burgers');
		$register->setSchemas([10]);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('findAll')->willReturn([$register]);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findAll')->willReturn([$schema]);
		$magic = $this->createMock(MagicMapper::class);
		$magic->method('tableExistsForRegisterSchema')->willReturn(true);
		$magic->method('getTableNameForRegisterSchema')->willReturn('openregister_table_1_10');
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->queryBuilder());

		return new RotateFieldEncryptionKeyCommand(
			selection: new MagicTableSelection(new SchemaCatalog($registers, $schemas, $magic)),
			rewrap: new FieldKeyRewrap(
				keyRing: $this->ring(),
				columns: new EncryptedColumns(encryption: $this->handler(), db: $db)
			)
		);
	}//end command()

	protected function setUp(): void {
		parent::setUp();
		$this->config = [];
		$handler = $this->handler();
		$this->rows = [
			1 => ['_id' => 1, 'bsn' => $handler->encryptValue(plaintext: '123456789')],
			2 => ['_id' => 2, 'bsn' => $handler->encryptValue(plaintext: '987654321')],
			3 => ['_id' => 3, 'bsn' => null],
		];
	}//end setUp()

	public function testANewKeyReWrapsEveryValue(): void {
		$tester = new CommandTester($this->command());

		self::assertSame(0, $tester->execute(['--new-key' => true]));
		self::assertStringContainsString('rewrapped=2', $tester->getDisplay());

		$active = $this->ring()->activeKeyId();
		self::assertNotSame('', $active);
		foreach ([1 => '123456789', 2 => '987654321'] as $id => $plain) {
			self::assertSame($active, $this->handler()->keyIdOf(envelope: $this->rows[$id]['bsn']));
			self::assertSame($plain, $this->handler()->decryptValue(envelope: $this->rows[$id]['bsn']));
		}
	}//end testANewKeyReWrapsEveryValue()

	/**
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
	 */
	public function testRunningAgainChangesNothing(): void {
		(new CommandTester($this->command()))->execute(['--new-key' => true]);
		$after = $this->rows;

		$tester = new CommandTester($this->command());
		self::assertSame(0, $tester->execute([]));
		self::assertStringContainsString('rewrapped=0', $tester->getDisplay());
		self::assertSame($after, $this->rows);
	}//end testRunningAgainChangesNothing()

	public function testADryRunAddsNoKeyAndWritesNothing(): void {
		$before = $this->rows;
		$tester = new CommandTester($this->command());

		self::assertSame(0, $tester->execute(['--new-key' => true, '--dry-run' => true]));
		self::assertSame('', $this->ring()->activeKeyId());
		self::assertSame($before, $this->rows);
	}//end testADryRunAddsNoKeyAndWritesNothing()

	public function testADryRunCountsTheValuesItWouldReWrapWithoutWriting(): void {
		$this->ring()->rotate();
		$before = $this->rows;
		$tester = new CommandTester($this->command());

		self::assertSame(0, $tester->execute(['--dry-run' => true]));
		self::assertStringContainsString('rewrapped=2', $tester->getDisplay());
		self::assertStringContainsString('(dry run — no writes performed)', $tester->getDisplay());
		self::assertSame($before, $this->rows);
	}//end testADryRunCountsTheValuesItWouldReWrapWithoutWriting()

	public function testAFailedWriteIsReportedAndFailsTheRun(): void {
		$this->failWrites = true;
		$before = $this->rows;
		$tester = new CommandTester($this->command());

		self::assertSame(1, $tester->execute(['--new-key' => true]));
		$display = $tester->getDisplay();
		self::assertStringContainsString('row id=1: could not re-wrap: write refused', $display);
		self::assertStringContainsString('failed=2', $display);
		self::assertStringContainsString('Some values could not be re-wrapped', $display);
		self::assertSame($before, $this->rows);
	}//end testAFailedWriteIsReportedAndFailsTheRun()
}//end class
