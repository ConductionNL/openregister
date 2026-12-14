<?php

/**
 * Direct tests of SharedMasterDataService::holderName.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\SharedMasterDataService;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The holder's name is read for a refusal message, and never breaks the refusal.
 */
class SharedMasterDataServiceHolderNameDirectTest extends TestCase {

	/**
	 * What the query builder was asked, per call.
	 *
	 * @var array<string, mixed>
	 */
	private array $asked = [];

	/**
	 * Whether the result cursor was closed.
	 *
	 * @var bool
	 */
	private bool $closed = false;

	/**
	 * The service over a query whose single value is $value, or which throws.
	 *
	 * @param mixed $value  What fetchOne returns.
	 * @param bool  $throws Whether executeQuery throws.
	 *
	 * @return SharedMasterDataService The service.
	 */
	private function service(mixed $value, bool $throws = false): SharedMasterDataService {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(
			function (string $column, string $param): string {
				$this->asked['eq'] = [$column, $param];
				return $column.' = '.$param;
			}
		);

		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn($value);
		$result->method('closeCursor')->willReturnCallback(
			function (): bool {
				$this->closed = true;
				return true;
			}
		);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('select')->willReturnCallback(
			function (...$columns) use ($qb): IQueryBuilder {
				$this->asked['select'] = $columns;
				return $qb;
			}
		);
		$qb->method('from')->willReturnCallback(
			function (string $table) use ($qb): IQueryBuilder {
				$this->asked['from'] = $table;
				return $qb;
			}
		);
		$qb->method('where')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnCallback(
			function (?int $max) use ($qb): IQueryBuilder {
				$this->asked['max'] = $max;
				return $qb;
			}
		);
		$qb->method('createNamedParameter')->willReturnCallback(
			function (mixed $value, mixed $type = null): string {
				$this->asked['param'] = [$value, $type];
				return ':uuid';
			}
		);
		if ($throws === true) {
			$qb->method('executeQuery')->willThrowException(new RuntimeException('database gone'));
		} else {
			$qb->method('executeQuery')->willReturn($result);
		}

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return new SharedMasterDataService(db: $db);
	}//end service()

	/**
	 * A stored name comes back, read from the organisation with that uuid.
	 *
	 * @return void
	 */
	public function testTheNameOfTheOrganisationWithThatUuid(): void {
		$this->assertSame('Gemeente Zuidwaard', $this->service(value: 'Gemeente Zuidwaard')->holderName(uuid: 'org-a'));

		$this->assertSame(['name'], $this->asked['select']);
		$this->assertSame('openregister_organisations', $this->asked['from']);
		$this->assertSame(['uuid', ':uuid'], $this->asked['eq']);
		$this->assertSame(['org-a', IQueryBuilder::PARAM_STR], $this->asked['param']);
		$this->assertSame(1, $this->asked['max']);
		$this->assertTrue($this->closed, 'The cursor is closed after the read.');
	}//end testTheNameOfTheOrganisationWithThatUuid()

	/**
	 * No row is no name.
	 *
	 * @return void
	 */
	public function testNoRowIsNoName(): void {
		$this->assertNull($this->service(value: false)->holderName(uuid: 'org-missing'));
	}//end testNoRowIsNoName()

	/**
	 * An empty name is no name.
	 *
	 * @return void
	 */
	public function testAnEmptyNameIsNoName(): void {
		$this->assertNull($this->service(value: '')->holderName(uuid: 'org-a'));
	}//end testAnEmptyNameIsNoName()

	/**
	 * A non-string value is no name.
	 *
	 * @return void
	 */
	public function testANonStringValueIsNoName(): void {
		$this->assertNull($this->service(value: 42)->holderName(uuid: 'org-a'));
	}//end testANonStringValueIsNoName()

	/**
	 * A failing read gives no name instead of breaking the refusal it decorates.
	 *
	 * @return void
	 */
	public function testAFailingReadIsNoName(): void {
		$this->assertNull($this->service(value: 'x', throws: true)->holderName(uuid: 'org-a'));
	}//end testAFailingReadIsNoName()
}//end class
