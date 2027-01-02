<?php

/**
 * MagicDecimalWidenerMySqlTest: widening a decimal column on MySQL restates its nullability and numeric default.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift;
use OCA\OpenRegister\Db\MagicMapper\MagicDdlRunner;
use OCA\OpenRegister\Db\MagicMapper\MagicDecimalWidener;
use OCA\OpenRegister\Db\MagicMapper\MagicNumberColumnSizes;
use OCA\OpenRegister\Db\MagicMapper\MagicTablePlatform;
use OCA\OpenRegister\Db\MagicMapper\TableStructureSync;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicDecimalWidener::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicDdlFailure::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicDdlRunner::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicNumberColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicNumberColumnSizes::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicNumberWidening::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableStructureSync::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class MagicDecimalWidenerMySqlTest extends TestCase {

	/**
	 * Statements run.
	 *
	 * @var list<string>
	 */
	private array $statements = [];

	/**
	 * The widener on a recording MySQL connection.
	 *
	 * @return MagicDecimalWidener
	 */
	private function widener(): MagicDecimalWidener {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql): int {
				$this->statements[] = $sql;
				return 0;
			}
		);

		return new MagicDecimalWidener(new MagicDdlRunner($db, $this->createMock(LoggerInterface::class)), new MagicNumberColumnSizes($db, 'oc_'));
	}//end widener()

	/**
	 * A column whose property is no number is left alone.
	 *
	 * @return void
	 */
	public function testANonDecimalColumnIsNeverWidened(): void {
		$drift = new MagicColumnDrift(['amount' => ['type' => 'decimal', 'precision' => 10, 'scale' => 2]], ['amount' => ['type' => 'string']]);

		$this->assertSame([], $this->widener()->widenings($drift));
	}//end testANonDecimalColumnIsNeverWidened()

	/**
	 * On MySQL the widening restates NOT NULL and a numeric default.
	 *
	 * @return void
	 */
	public function testOnMySqlTheWideningRestatesNotNullAndANumericDefault(): void {
		$current = [
			'amount' => ['type' => 'decimal', 'precision' => 10, 'scale' => 2, 'nullable' => false, 'default' => '0.00'],
			'rate' => ['type' => 'decimal', 'precision' => 10, 'scale' => 2, 'default' => 'none'],
		];
		$required = [
			'amount' => ['type' => 'decimal', 'precision' => 20, 'scale' => 6],
			'rate' => ['type' => 'decimal', 'precision' => 20, 'scale' => 6],
		];
		$sync = new TableStructureSync('openregister_table_1_2', 'oc_openregister_table_1_2', new MagicColumnDrift($current, $required), new MagicTablePlatform(false));

		$this->assertSame(['amount', 'rate'], $this->widener()->widen($sync));
		$this->assertSame(
			[
				'ALTER TABLE `oc_openregister_table_1_2` MODIFY `amount` DECIMAL(20,6) NOT NULL DEFAULT 0.00',
				'ALTER TABLE `oc_openregister_table_1_2` MODIFY `rate` DECIMAL(20,6) NULL',
			],
			$this->statements
		);
	}//end testOnMySqlTheWideningRestatesNotNullAndANumericDefault()
	/**
	 * An integer column becomes bigint when its property now maps to bigint, and only then.
	 *
	 * @return void
	 */
	public function testAnIntegerColumnBecomesBigintWhenItsPropertyNeedsOne(): void {
		$current = [
			'started_at_us' => ['type' => 'integer', 'nullable' => true],
			'duration_ms' => ['type' => 'integer'],
			'counted' => ['type' => 'bigint'],
		];
		$required = [
			'started_at_us' => ['name' => 'started_at_us', 'type' => 'bigint'],
			'duration_ms' => ['name' => 'duration_ms', 'type' => 'integer'],
			'counted' => ['name' => 'counted', 'type' => 'bigint'],
		];
		$sync = new TableStructureSync('openregister_table_1_2', 'oc_openregister_table_1_2', new MagicColumnDrift($current, $required), new MagicTablePlatform(true));

		$this->assertSame(['started_at_us'], $this->widener()->widen($sync));
		$this->assertSame(['ALTER TABLE "oc_openregister_table_1_2" ALTER COLUMN "started_at_us" TYPE BIGINT'], $this->statements);
	}//end testAnIntegerColumnBecomesBigintWhenItsPropertyNeedsOne()

	/**
	 * A bigint column is never narrowed.
	 *
	 * @return void
	 */
	public function testABigintColumnIsNeverNarrowed(): void {
		$drift = new MagicColumnDrift(['n' => ['type' => 'bigint']], ['n' => ['name' => 'n', 'type' => 'integer']]);

		$this->assertSame([], $this->widener()->widenings($drift));
	}//end testABigintColumnIsNeverNarrowed()
}//end class
