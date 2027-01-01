<?php

/**
 * An enum property flagged x-enum-ranked orders by its declared rank, not the alphabet.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\SortRequest;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnionOrder::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnionPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrderParameter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\QueryLimit::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EncryptedOrderRefusal::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SortRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\DateTimeNormalizer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSchemaColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\FieldOrder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchTables::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyFlags::class)]
class RankedEnumOrderingTest extends TestCase {

	/**
	 * Every addOrderBy() call as [expression, direction].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $orderBy = [];

	/**
	 * The ORDER BY terms applySorting() builds for an order on the given platform.
	 *
	 * @param array  $order    The requested order.
	 * @param object $platform The database platform.
	 * @param array  $properties The schema's properties.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function orderTerms(array $order, object $platform, array $properties = ['title' => ['type' => 'string']]): array {
		$this->orderBy = [];

		$logger = $this->createMock(LoggerInterface::class);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($platform);
		$handler = new MagicSearchHandler(
			core: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchCore(
				db: $db,
				logger: $logger,
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: new DateTimeNormalizer($logger)
			),
			access: new \OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess(
				rbacHandler: $this->createMock(MagicRbacHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				relatedRows: $this->createMock(RelatedRowQueryApplier::class)
			)
		);

		$schema = new Schema();
		$schema->setProperties($properties);

		$method = new ReflectionMethod(MagicSearchHandler::class, 'applySorting');
		$method->invoke($handler, $this->queryBuilder(), new SortRequest(order: $order, schema: $schema));

		return $this->orderBy;
	}//end orderTerms()

	/**
	 * A query-builder double that quotes identifiers and records every addOrderBy().
	 *
	 * @return IQueryBuilder
	 */
	private function queryBuilder(): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('getColumnName')->willReturnCallback(
			static fn (string $column, string $alias = ''): string => ($alias === '' ? '' : "\"{$alias}\".") . "\"{$column}\""
		);
		$qb->method('createFunction')->willReturnCallback(
			function (string $call): IQueryFunction {
				$function = $this->createMock(IQueryFunction::class);
				$function->method('__toString')->willReturn($call);
				return $function;
			}
		);
		$qb->method('createNamedParameter')->willReturnCallback(
			static fn ($value): string => "'" . (string) $value . "'"
		);
		$qb->method('addOrderBy')->willReturnCallback(
			function ($sort, $direction = null) use ($qb) {
				$this->orderBy[] = [(string) $sort, (string) $direction];
				return $qb;
			}
		);

		return $qb;
	}//end queryBuilder()

	public function testARankedEnumOrdersByItsDeclaredPosition(): void {
		$properties = ['priority' => ['type' => 'string', 'enum' => ['low', 'normal', 'high', 'urgent'], 'x-enum-ranked' => true]];
		$this->assertSame(
			[
				["CASE \"t\".\"priority\" WHEN 'low' THEN 0 WHEN 'normal' THEN 1 WHEN 'high' THEN 2 WHEN 'urgent' THEN 3 ELSE 4 END", 'DESC'],
				['t._id', 'ASC'],
			],
			$this->orderTerms(['priority' => 'desc'], new PostgreSQLPlatform(), $properties)
		);
	}//end testARankedEnumOrdersByItsDeclaredPosition()

	public function testAnEnumWithoutTheFlagKeepsTextOrder(): void {
		$properties = ['priority' => ['type' => 'string', 'enum' => ['low', 'normal', 'high', 'urgent']]];
		$this->assertSame(
			[
				['LOWER(CAST("t"."priority" AS TEXT))', 'ASC'],
				['t.priority', 'ASC'],
				['t._id', 'ASC'],
			],
			$this->orderTerms(['priority' => 'asc'], new PostgreSQLPlatform(), $properties)
		);
	}//end testAnEnumWithoutTheFlagKeepsTextOrder()

	public function testTheFlagWithoutAnEnumKeepsTextOrder(): void {
		$properties = ['priority' => ['type' => 'string', 'x-enum-ranked' => true]];
		$this->assertSame(
			['LOWER(CAST("t"."priority" AS TEXT))', 'ASC'],
			$this->orderTerms(['priority' => 'asc'], new PostgreSQLPlatform(), $properties)[0]
		);
	}//end testTheFlagWithoutAnEnumKeepsTextOrder()
}//end class
