<?php

/**
 * Tests for PersonalViews.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\Service\PersonalViews;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A user's own views are read by owner as plain values, and a restored one is stored private.
 *
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\PersonalViews::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
final class PersonalViewsTest extends TestCase {

	/**
	 * What the query asked: table, owner column, owner value, order.
	 *
	 * @var array<string, mixed>
	 */
	private array $asked = [];

	/**
	 * A database answering the given rows, recording what was asked.
	 *
	 * @param list<array<string, mixed>> $rows The rows.
	 *
	 * @return IDBConnection
	 */
	private function db(array $rows): IDBConnection {
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(...[...$rows, false]);
		$result->expects($this->once())->method('closeCursor');

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(
			function (string $column, mixed $value): string {
				$this->asked['column'] = $column;
				return $column . ' = ' . $value;
			}
		);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnCallback(
			function (string $table) use ($qb): IQueryBuilder {
				$this->asked['table'] = $table;
				return $qb;
			}
		);
		$qb->method('where')->willReturnSelf();
		$qb->method('orderBy')->willReturnCallback(
			function (string $sort, string $order) use ($qb): IQueryBuilder {
				$this->asked['order'] = $sort . ' ' . $order;
				return $qb;
			}
		);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value): string {
				$this->asked['value'] = $value;
				return ':owner';
			}
		);
		$qb->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return $db;
	}//end db()

	/**
	 * The views the user owns are read by the owner column, oldest first, as plain values only.
	 *
	 * @return void
	 */
	public function testOwnedViewsAreReadByOwnerAsValues(): void {
		$rows = [[
			'id' => 1, 'name' => 'Mijn zaken', 'description' => 'Open', 'owner' => 'alice', 'is_public' => true,
			'is_default' => true, 'query' => '{"registers":[3]}', 'presentation' => '{"type":"table"}',
		]];

		$views = (new PersonalViews(db: $this->db(rows: $rows), views: $this->createMock(ViewMapperInterface::class)))->ownedBy(userId: 'alice');

		ksort($this->asked);
		$this->assertSame(['column' => 'owner', 'order' => 'id ASC', 'table' => 'openregister_views', 'value' => 'alice'], $this->asked);
		$this->assertSame(
			[['name' => 'Mijn zaken', 'description' => 'Open', 'isDefault' => true, 'query' => ['registers' => [3]], 'presentation' => ['type' => 'table']]],
			$views
		);
	}//end testOwnedViewsAreReadByOwnerAsValues()

	/**
	 * Without a user nothing is read: an empty owner must never match every row.
	 *
	 * @return void
	 */
	public function testNoUserReadsNothing(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		$this->assertSame([], (new PersonalViews(db: $db, views: $this->createMock(ViewMapperInterface::class)))->ownedBy(userId: ''));
	}//end testNoUserReadsNothing()

	/**
	 * A restored view is inserted private to its new owner, with what the export carried.
	 *
	 * @return void
	 */
	public function testARestoredViewIsStoredPrivateForItsOwner(): void {
		$inserted = null;
		$mapper   = $this->createMock(ViewMapperInterface::class);
		$mapper->expects($this->once())->method('insert')->willReturnCallback(
			static function (View $view) use (&$inserted): View {
				$inserted = $view;
				return $view;
			}
		);

		(new PersonalViews(db: $this->createMock(IDBConnection::class), views: $mapper))->storePrivate(
			owner: 'bob',
			view: ['name' => 'Mijn zaken', 'description' => 7, 'isDefault' => true, 'query' => ['registers' => ['3']], 'presentation' => 'not-an-array']
		);

		$this->assertSame('Mijn zaken', $inserted->getName());
		$this->assertNull($inserted->getDescription());
		$this->assertSame('bob', $inserted->getOwner());
		$this->assertFalse($inserted->getIsPublic());
		$this->assertTrue($inserted->getIsDefault());
		$this->assertSame(['registers' => ['3']], $inserted->getQuery());
		$this->assertNull($inserted->getPresentation());
	}//end testARestoredViewIsStoredPrivateForItsOwner()

	/**
	 * A failing insert is not swallowed: the migration reports its reason.
	 *
	 * @return void
	 */
	public function testAFailingInsertThrows(): void {
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->method('insert')->willThrowException(new RuntimeException('Access denied'));

		$this->expectExceptionMessage('Access denied');

		(new PersonalViews(db: $this->createMock(IDBConnection::class), views: $mapper))->storePrivate(owner: 'bob', view: ['name' => 'V', 'query' => []]);
	}//end testAFailingInsertThrows()
}//end class
