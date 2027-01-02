<?php

/**
 * The facet handler asks the mapper's column set when it was given one, so a
 * facet request runs no information_schema query of its own (and works on
 * SQLite, which has no information_schema).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/faceting-configuration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicFacetLazyParts;
use OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Pins columnExists() on the mapper's column set.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler::class)]
class MagicFacetHandlerTableColumnsTest extends TestCase {
	/**
	 * Ask the handler's private columnExists().
	 *
	 * @param MagicFacetHandler $handler The handler.
	 * @param string            $table   The table name.
	 * @param string            $column  The column name.
	 *
	 * @return bool
	 */
	private function columnExists(MagicFacetHandler $handler, string $table, string $column): bool {
		$method = new ReflectionMethod(MagicFacetHandler::class, 'columnExists');

		return (bool)$method->invoke($handler, $table, $column);
	}//end columnExists()

	/**
	 * With a column set the database is never asked, and the column name is compared lower-cased.
	 *
	 * @return void
	 */
	public function testTheMappersColumnSetAnswersWithoutAskingTheDatabase(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->never())->method('prepare');
		$db->expects($this->never())->method('executeQuery');

		$asked = [];
		$handler = new MagicFacetHandler(
			db: $db,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			lazy: new MagicFacetLazyParts(
				tableColumns: static function (string $table) use (&$asked): array {
					$asked[] = $table;
					return ['portal' => true, '_uuid' => true];
				}
			)
		);

		$this->assertTrue(condition: $this->columnExists(handler: $handler, table: 'openregister_table_28_43', column: 'Portal'));
		$this->assertFalse(condition: $this->columnExists(handler: $handler, table: 'openregister_table_28_43', column: 'title'));
		$this->assertSame(expected: ['openregister_table_28_43', 'openregister_table_28_43'], actual: $asked);
	}//end testTheMappersColumnSetAnswersWithoutAskingTheDatabase()

	/**
	 * A table the column set does not know (empty set) has no columns, so the facet is skipped rather than failing.
	 *
	 * @return void
	 */
	public function testAnUnknownTableHasNoColumns(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->never())->method('prepare');

		$handler = new MagicFacetHandler(
			db: $db,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			lazy: new MagicFacetLazyParts(tableColumns: static fn (string $table): array => [])
		);

		$this->assertFalse(condition: $this->columnExists(handler: $handler, table: 'openregister_table_1_2', column: 'portal'));
	}//end testAnUnknownTableHasNoColumns()

	/**
	 * Without a column set the database is read; when that read fails the handler warns and answers false.
	 *
	 * @return void
	 */
	public function testAFailedColumnReadWarnsAndAnswersFalse(): void {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->once())->method('prepare')->willThrowException(new \RuntimeException('connection lost'));

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				'[MagicFacetHandler] Failed to check column existence',
				$this->callback(
					static fn (array $context): bool => $context['tableName'] === 'openregister_table_3_4'
						&& $context['column'] === 'Portal'
						&& $context['error'] === 'connection lost'
				)
			);

		$handler = new MagicFacetHandler(db: $db, logger: $logger);

		$this->assertFalse(condition: $this->columnExists(handler: $handler, table: 'openregister_table_3_4', column: 'Portal'));
	}//end testAFailedColumnReadWarnsAndAnswersFalse()
}//end class
