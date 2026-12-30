<?php

/**
 * Unit tests for MagicQualityEnvelopeWrite.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicQualityEnvelopeWrite;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The envelope is written as one conditional UPDATE that lands only while the column is empty.
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class MagicQualityEnvelopeWriteTest extends TestCase {
	/**
	 * The statement as built.
	 *
	 * @var list<string>
	 */
	private array $trace = [];

	/**
	 * A write over a recording connection.
	 *
	 * @param string $platform The database provider.
	 * @param int    $rows     The rows the UPDATE changes.
	 *
	 * @return MagicQualityEnvelopeWrite
	 */
	private function write(string $platform, int $rows = 1): MagicQualityEnvelopeWrite {
		$expr = $this->createMock(originalClassName: IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn (string $column, string $value): string => $column.' = '.$value);
		$qb = $this->createMock(originalClassName: IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$params = 0;
		$qb->method('createNamedParameter')->willReturnCallback(
			function ($value) use (&$params): string {
				$params++;
				$this->trace[] = ':p'.$params.'='.$value;
				return ':p'.$params;
			}
		);
		foreach (['update', 'set', 'where', 'andWhere'] as $verb) {
			$qb->method($verb)->willReturnCallback(
				function (...$args) use ($qb, $verb): IQueryBuilder {
					$this->trace[] = $verb.' '.implode(' ', array_filter($args, static fn ($arg): bool => $arg !== null && $arg !== ''));
					return $qb;
				}
			);
		}

		$qb->method('executeStatement')->willReturn($rows);
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$db->method('getDatabaseProvider')->willReturnCallback(
			fn (bool $strict = false): string => ($platform === IDBConnection::PLATFORM_MARIADB && $strict === false) ? IDBConnection::PLATFORM_MYSQL : $platform
		);

		return new MagicQualityEnvelopeWrite(db: $db);
	}//end write()

	/**
	 * Each platform's "the envelope is empty" condition.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function platforms(): array {
		return [
			'postgres' => [IDBConnection::PLATFORM_POSTGRES, "(_quality IS NULL OR _quality::jsonb IN ('null'::jsonb, '[]'::jsonb, '{}'::jsonb))"],
			'mysql' => [IDBConnection::PLATFORM_MYSQL, "(_quality IS NULL OR CAST(_quality AS JSON) IN (CAST('null' AS JSON), CAST('[]' AS JSON), CAST('{}' AS JSON)))"],
			'mariadb' => [IDBConnection::PLATFORM_MARIADB, "(_quality IS NULL OR JSON_COMPACT(_quality) IN ('null', '[]', '{}'))"],
			'sqlite' => [IDBConnection::PLATFORM_SQLITE, "(_quality IS NULL OR json(_quality) IN ('null', '[]', '{}'))"],
		];
	}//end platforms()

	/**
	 * The envelope goes into `_quality` of the one row, only while that column is empty.
	 *
	 * @param string $platform The database provider.
	 * @param string $empty    The expected emptiness condition.
	 *
	 * @return void
	 */
	#[DataProvider('platforms')]
	public function testWritesTheEnvelopeOnlyWhileTheColumnIsEmpty(string $platform, string $empty): void {
		$envelope = ['score' => 0.85, 'status' => 'good', 'scoredAt' => '2026-12-29T12:00:00+00:00'];

		$this->assertTrue(condition: $this->write(platform: $platform)->fillEmpty('openregister_table_1_2', 'u-1', $envelope));
		$this->assertSame(
			expected: [
				'update openregister_table_1_2',
				':p1='.json_encode($envelope),
				'set _quality :p1',
				':p2=u-1',
				'where _uuid = :p2',
				'andWhere '.$empty,
			],
			actual: $this->trace
		);
	}//end testWritesTheEnvelopeOnlyWhileTheColumnIsEmpty()

	/**
	 * A row that was saved in between (no row changed), or an ambiguous UUID, is no write.
	 *
	 * @return void
	 */
	public function testAnUpdateThatChangesNoRowOrMoreThanOneIsNoWrite(): void {
		$this->assertFalse(condition: $this->write(platform: IDBConnection::PLATFORM_SQLITE, rows: 0)->fillEmpty('t', 'u-1', ['score' => 0.5]));
		$this->assertFalse(condition: $this->write(platform: IDBConnection::PLATFORM_SQLITE, rows: 2)->fillEmpty('t', 'u-1', ['score' => 0.5]));
	}//end testAnUpdateThatChangesNoRowOrMoreThanOneIsNoWrite()
}//end class
