<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A write that fails on a missing declared column mends the table once and runs again.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.

use OCA\OpenRegister\Db\MagicMapper\MagicRowWrite;
use OCA\OpenRegister\Db\MagicMapper\MissingColumnHealing;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Locks which failures are a missing column and that the mend runs at most once per write.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
#[CoversClass(MissingColumnHealing::class)]
#[UsesClass(MagicRowWrite::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
final class MissingColumnHealingTest extends TestCase
{

	/**
	 * Failure messages, and whether each names a missing column.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function messages(): array
	{
		return [
			'postgres'      => ['SQLSTATE[42703]: Undefined column: 7 ERROR: column "catalogus" does not exist', true],
			'mysql'         => ['SQLSTATE[42S22]: Column not found: 1054 Unknown column \'catalogus\' in \'field list\'', true],
			'sqlite'        => ['SQLSTATE[HY000]: General error: 1 no such column: catalogus', true],
			'unique clash'  => ['SQLSTATE[23505]: Unique violation: duplicate key value violates unique constraint', false],
			'missing table' => ['SQLSTATE[42P01]: Undefined table: relation "oc_x" does not exist', false],
		];
	}//end messages()

	#[DataProvider('messages')]
	public function testRecognisesAMissingColumn(string $message, bool $expected): void
	{
		$healing = new MissingColumnHealing(mend: static function (): void {
		});

		$this->assertSame(expected: $expected, actual: $healing->isMissingColumn(error: new RuntimeException($message)));
	}//end testRecognisesAMissingColumn()

	public function testRecognisesTheColumnErrorBehindAWrapper(): void
	{
		$healing = new MissingColumnHealing(mend: static function (): void {
		});
		$wrapped = new RuntimeException('save failed', 0, new RuntimeException('SQLSTATE[42703]: Undefined column'));

		$this->assertTrue(condition: $healing->isMissingColumn(error: $wrapped));
	}//end testRecognisesTheColumnErrorBehindAWrapper()

	public function testMendsOnceAndOnlyForAMissingColumn(): void
	{
		$register = new Register();
		$schema   = new Schema();
		$mended   = 0;
		$healing  = new MissingColumnHealing(
			mend: static function (Register $r, Schema $s) use (&$mended, $register, $schema): void {
				self::assertSame(expected: $register, actual: $r);
				self::assertSame(expected: $schema, actual: $s);
				$mended++;
			}
		);
		$write = new MagicRowWrite(objectData: [], register: $register, schema: $schema, tableName: 'oc_x');

		$this->assertFalse(condition: $healing->mends(error: new RuntimeException('unique violation'), write: $write));
		$this->assertSame(expected: 0, actual: $mended);

		$missing = new RuntimeException('SQLSTATE[42703]: Undefined column');
		$this->assertTrue(condition: $healing->mends(error: $missing, write: $write));
		$this->assertSame(expected: 1, actual: $mended);

		$again = $healing->mends(error: $missing, write: $write);
		$this->assertFalse(condition: $again, message: 'a second failure of the same write is thrown, not mended again');
		$this->assertSame(expected: 1, actual: $mended);
	}//end testMendsOnceAndOnlyForAMissingColumn()
}//end class
