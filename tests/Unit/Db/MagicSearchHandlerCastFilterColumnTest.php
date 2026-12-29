<?php

/**
 * Regression: a text-cast filter column reaches the query builder as a function, not as a column name.
 *
 * The query builder quotes a plain string as a column name, so a cast such as
 * `t.status_code::text` became `"t"."status_code::text"` and PostgreSQL refused
 * the query with SQLSTATE[42703] (seen on integriq's sync-run counts).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\ObjectFieldFilter;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Tests for MagicSearchHandler::filterColumnRef.
 */
class MagicSearchHandlerCastFilterColumnTest extends TestCase {

	/**
	 * The column reference for a field and value, through the private method.
	 *
	 * @param ObjectFieldFilter $field The field.
	 * @param mixed             $value The value it is compared with.
	 *
	 * @return mixed
	 */
	private function columnRef(ObjectFieldFilter $field, mixed $value): mixed {
		$logger  = $this->createMock(LoggerInterface::class);
		$handler = new MagicSearchHandler(
			db: $this->createMock(IDBConnection::class),
			logger: $logger,
			rbacHandler: $this->createMock(MagicRbacHandler::class),
			organizationHandler: $this->createMock(MagicOrganizationHandler::class),
			schemaTypeConverter: new SchemaTypeConverter(),
			dateTimeNormalizer: new DateTimeNormalizer($logger),
			relatedRows: $this->createMock(RelatedRowQueryApplier::class)
		);

		$method = new ReflectionMethod(MagicSearchHandler::class, 'filterColumnRef');
		return $method->invoke($handler, $field, $value);
	}//end columnRef()

	/**
	 * A query builder whose createFunction answers a function that prints the SQL it was given.
	 *
	 * @return IQueryBuilder
	 */
	private function queryBuilder(): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('createFunction')->willReturnCallback(
			function (string $sql): IQueryFunction {
				$function = $this->createMock(IQueryFunction::class);
				$function->method('__toString')->willReturn($sql);
				return $function;
			}
		);
		return $qb;
	}//end queryBuilder()

	/**
	 * On PostgreSQL, a non-numeric value on an integer column gives the `::text` cast as a function.
	 *
	 * @return void
	 */
	public function testPostgresCastIsAFunction(): void {
		$field = new ObjectFieldFilter(qb: $this->queryBuilder(), columnName: 'status_code', propertyType: 'integer', isPostgres: true);

		$ref = $this->columnRef(field: $field, value: '2xx');

		self::assertInstanceOf(IQueryFunction::class, $ref);
		self::assertSame('t.status_code::text', (string)$ref);
	}//end testPostgresCastIsAFunction()

	/**
	 * On MySQL the `CAST(... AS CHAR)` form is a function too, so its ` AS ` is not read as an alias.
	 *
	 * @return void
	 */
	public function testMysqlCastIsAFunction(): void {
		$field = new ObjectFieldFilter(qb: $this->queryBuilder(), columnName: 'status_code', propertyType: 'integer', isPostgres: false);

		$ref = $this->columnRef(field: $field, value: ['200', 'failed']);

		self::assertInstanceOf(IQueryFunction::class, $ref);
		self::assertSame('CAST(t.status_code AS CHAR)', (string)$ref);
	}//end testMysqlCastIsAFunction()

	/**
	 * Without a cast the plain column name stays a string, for the query builder to quote.
	 *
	 * @return void
	 */
	public function testUncastColumnStaysAString(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('createFunction');

		self::assertSame(
			't.status_code',
			$this->columnRef(field: new ObjectFieldFilter(qb: $qb, columnName: 'status_code', propertyType: 'integer', isPostgres: true), value: 200)
		);
		self::assertSame(
			't.status',
			$this->columnRef(field: new ObjectFieldFilter(qb: $qb, columnName: 'status', propertyType: 'string', isPostgres: true), value: 'failed')
		);
	}//end testUncastColumnStaysAString()
}//end class
