<?php

declare(strict_types=1);

/**
 * The active tenant-key read: one most-recent active row, decrypted
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\TenantKeyService;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Security\ICrypto;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Asserts the shape of the read the service sends, not a simulated table:
 * the filter on tenant and status, newest id first, one row, and that the
 * row's ciphertext goes through ICrypto::decrypt().
 */
#[CoversClass(\OCA\OpenRegister\Service\TenantKeyService::class)]
class TenantKeyActiveRowQueryTest extends TestCase {

	/**
	 * Every call the read made, in order, as [method, args].
	 *
	 * @var list<array{0: string, 1: array<int, mixed>}>
	 */
	private array $calls = [];

	/**
	 * A service whose single read returns the given rows in the order given.
	 *
	 * @param list<array<string, mixed>> $rows    The rows the database answers with.
	 * @param ICrypto                    $crypto  The crypto double.
	 *
	 * @return TenantKeyService
	 */
	private function service(array $rows, ICrypto $crypto): TenantKeyService {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn (string $column, mixed $value): string => $column . '=' . $value);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(static fn (mixed $value): string => ':' . $value);
		foreach (['select', 'from', 'where', 'andWhere', 'orderBy', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnCallback(
				function (mixed ...$args) use ($method, $qb): IQueryBuilder {
					$this->calls[] = [$method, $args];
					return $qb;
				}
			);
		}

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(...array_merge($rows, [false]));
		$qb->method('executeQuery')->willReturn($result);
		$qb->expects($this->never())->method('executeStatement');

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return new TenantKeyService(db: $db, crypto: $crypto, logger: $this->createMock(LoggerInterface::class));
	}//end service()

	/**
	 * One active row: the read filters on tenant and status, newest first, one row, and decrypts it.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#scenario-active-key-exists-for-tenant
	 *
	 * @return void
	 */
	public function testTheActiveRowIsReadNewestFirstAndDecrypted(): void {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->expects($this->once())->method('decrypt')->with('cipher-7')->willReturn('plain-key-a');
		$crypto->expects($this->never())->method('encrypt');

		$key = $this->service(rows: [['id' => 7, 'encrypted_key' => 'cipher-7']], crypto: $crypto)->getCurrentTenantKey('org-A');

		$this->assertSame('plain-key-a', $key);
		$this->assertSame(
			[
				['select', ['id', 'encrypted_key']],
				['from', ['openregister_tenant_keys', null]],
				['where', ['tenant_id=:org-A']],
				['andWhere', ['status=:active']],
				['orderBy', ['id', 'DESC']],
				['setMaxResults', [1]],
			],
			$this->calls
		);
	}//end testTheActiveRowIsReadNewestFirstAndDecrypted()

	/**
	 * Two active rows: only the first row of the newest-first read is used, the other is never fetched.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#scenario-multiple-active-rows-exist-defensive
	 *
	 * @return void
	 */
	public function testOfSeveralActiveRowsTheHighestIdIsUsed(): void {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->expects($this->once())->method('decrypt')->with('cipher-9')->willReturn('plain-key-9');

		// The database answers newest first, as the ORDER BY id DESC asks.
		$key = $this->service(rows: [['id' => 9, 'encrypted_key' => 'cipher-9'], ['id' => 4, 'encrypted_key' => 'cipher-4']], crypto: $crypto)
			->getCurrentTenantKey('org-C');

		$this->assertSame('plain-key-9', $key);
		$this->assertContains(['orderBy', ['id', 'DESC']], $this->calls);
		$this->assertContains(['setMaxResults', [1]], $this->calls);
	}//end testOfSeveralActiveRowsTheHighestIdIsUsed()
}//end class
