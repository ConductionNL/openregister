<?php

/**
 * MappingMapper: delete evicts the cache and removes the row, a mapper without
 * a distributed cache still deletes, and create generates a missing uuid.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\MappingMapper::class)]
#[UsesTrait(\OCA\OpenRegister\Db\HydrateBySettersTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
#[UsesClass(\OCA\OpenRegister\Db\Mapping::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\EntityRbacTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationWriteGuardTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\MapperTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\MappingMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\TenantedTable::class)]
class MappingMapperDeleteTest extends TestCase {

	/**
	 * A query builder whose fluent calls return itself and that counts executions.
	 *
	 * @param int $executions How many statements are expected.
	 *
	 * @return IQueryBuilder
	 */
	private function queryBuilder(int $executions): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['delete', 'where', 'insert', 'setValue', 'andWhere'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('id = :id');
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':param');
		$qb->expects($this->exactly($executions))->method('executeStatement')->willReturn(1);
		$qb->method('getLastInsertId')->willReturn(11);

		return $qb;
	}//end queryBuilder()

	/**
	 * A mapper run without a session user from the CLI, so the write is trusted.
	 *
	 * @param IQueryBuilder $qb    The query builder.
	 * @param ICache|null   $cache The distributed cache, or null when creating one fails.
	 *
	 * @return MappingMapper
	 */
	private function mapper(IQueryBuilder $qb, ?ICache $cache): MappingMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$factory = $this->createMock(ICacheFactory::class);
		if ($cache === null) {
			$factory->method('createDistributed')->willThrowException(new RuntimeException('no cache'));
		} else {
			$factory->method('createDistributed')->willReturn($cache);
		}

		return new MappingMapper(new \OCA\OpenRegister\Db\TenantedTable($db, new MapperTenancy(
				$db,
				$this->createMock(OrganisationMapper::class),
				$this->createMock(IUserSession::class),
				$this->createMock(IGroupManager::class)
			)), new \OCA\OpenRegister\Db\MappingMapperServices($factory, $this->createMock(LoggerInterface::class)));
	}//end mapper()

	/**
	 * Deleting evicts every lookup key and runs the delete statement.
	 *
	 * @return void
	 */
	public function testDeleteEvictsTheCacheAndRemovesTheRow(): void {
		$mapping = new Mapping();
		$mapping->setId(3);
		$mapping->setUuid('6b0d1f3e-0000-4000-8000-000000000003');
		$mapping->setSlug('zaak-to-case');

		$removed = [];
		$cache = $this->createMock(ICache::class);
		$cache->method('remove')->willReturnCallback(
			static function (string $key) use (&$removed): bool {
				$removed[] = $key;
				return true;
			}
		);

		$result = $this->mapper(qb: $this->queryBuilder(executions: 1), cache: $cache)->delete($mapping);

		$this->assertSame($mapping, $result);
		sort($removed);
		$this->assertSame(['3', '6b0d1f3e-0000-4000-8000-000000000003', 'zaak-to-case'], $removed);
	}//end testDeleteEvictsTheCacheAndRemovesTheRow()

	/**
	 * Without a distributed cache the delete still runs.
	 *
	 * @return void
	 */
	public function testDeleteWithoutCacheStillRemovesTheRow(): void {
		$mapping = new Mapping();
		$mapping->setId(4);

		$result = $this->mapper(qb: $this->queryBuilder(executions: 1), cache: null)->delete($mapping);

		$this->assertSame(4, $result->getId());
	}//end testDeleteWithoutCacheStillRemovesTheRow()

	/**
	 * Creating without a uuid generates an RFC 4122 one and defaults the version.
	 *
	 * @return void
	 */
	public function testCreateGeneratesAMissingUuid(): void {
		$mapping = $this->mapper(qb: $this->queryBuilder(executions: 1), cache: null)->createFromArray(['name' => 'Zaak', 'slug' => 'zaak']);

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $mapping->getUuid());
		$this->assertSame('0.0.1', $mapping->getVersion());
		$this->assertSame(11, $mapping->getId());
	}//end testCreateGeneratesAMissingUuid()
}//end class
