<?php

/**
 * Direct tests for MagicDecimalWidener::defaultSizes(): every decimal or numeric column is restated at the
 * default number size, every other column is left out.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

use OCA\OpenRegister\Db\MagicMapper\MagicDdlRunner;
use OCA\OpenRegister\Db\MagicMapper\MagicDecimalWidener;
use OCA\OpenRegister\Db\MagicMapper\MagicNumberColumn;
use OCA\OpenRegister\Db\MagicMapper\MagicNumberColumnSizes;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicDecimalWidener::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicDdlRunner::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicNumberColumnSizes::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class MagicDecimalWidenerDefaultSizesTest extends TestCase {

	/**
	 * A widener whose database is never asked anything.
	 *
	 * @return MagicDecimalWidener
	 */
	private function widener(): MagicDecimalWidener {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('executeStatement');
		$db->expects($this->never())->method('executeQuery');

		return new MagicDecimalWidener(new MagicDdlRunner($db, $this->createMock(LoggerInterface::class)), new MagicNumberColumnSizes($db, 'oc_'));
	}

	/**
	 * Decimal and numeric columns, in any case, come back at the default size keyed by their name.
	 *
	 * @return void
	 */
	public function testDecimalAndNumericColumnsGetTheDefaultSize(): void {
		$sizes = $this->widener()->defaultSizes(
			[
				'amount' => ['type' => 'DECIMAL', 'precision' => 10, 'scale' => 2],
				'ratio'  => ['type' => 'numeric'],
				'title'  => ['type' => 'string'],
			]
		);

		$default = [
			'type'      => 'decimal',
			'precision' => MagicNumberColumn::INTEGER_DIGITS + MagicNumberColumn::DEFAULT_SCALE,
			'scale'     => MagicNumberColumn::DEFAULT_SCALE,
		];
		$this->assertSame(
			[
				'amount' => ['name' => 'amount'] + $default,
				'ratio'  => ['name' => 'ratio'] + $default,
			],
			$sizes
		);
		$this->assertSame(20, $sizes['amount']['precision']);
		$this->assertSame(6, $sizes['amount']['scale']);
	}

	/**
	 * Columns of other types, or without a type, are left out.
	 *
	 * @return void
	 */
	public function testOtherColumnsAreLeftOut(): void {
		$this->assertSame(
			[],
			$this->widener()->defaultSizes(
				[
					'count'   => ['type' => 'integer'],
					'big'     => ['type' => 'bigint'],
					'flt'     => ['type' => 'float'],
					'untyped' => [],
					'decimal' => ['type' => 'decimal(10,2)'],
				]
			)
		);
		$this->assertSame([], $this->widener()->defaultSizes([]));
	}
}//end class
