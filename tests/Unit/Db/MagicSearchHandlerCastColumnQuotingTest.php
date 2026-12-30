<?php

/**
 * A text-cast column on the QueryBuilder filter path is quoted as a column plus a cast.
 *
 * The expression builder quotes a plain string as one identifier, so handing it
 * `t.status_code::text` produced `"t"."status_code::text"` and PostgreSQL
 * answered `column t.status_code::text does not exist` (objects/counts with a
 * non-numeric filter on an integer column).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchCore;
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
 * Locks the quoting of a cast column handed to the expression builder.
 */
class MagicSearchHandlerCastColumnQuotingTest extends TestCase {

	private MagicSearchHandler $handler;

	protected function setUp(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->handler = new MagicSearchHandler(
			core: new MagicSearchCore(
				db: $this->createMock(originalClassName: IDBConnection::class),
				logger: $logger,
				schemaTypeConverter: new SchemaTypeConverter(),
				dateTimeNormalizer: new DateTimeNormalizer(logger: $logger)
			),
			access: new MagicSearchAccess(
				rbacHandler: $this->createMock(originalClassName: MagicRbacHandler::class),
				organizationHandler: $this->createMock(originalClassName: MagicOrganizationHandler::class),
				relatedRows: $this->createMock(originalClassName: RelatedRowQueryApplier::class)
			)
		);
	}//end setUp()

	/**
	 * A query builder that quotes like Nextcloud's and wraps a function's SQL.
	 *
	 * @return IQueryBuilder
	 */
	private function queryBuilder(): IQueryBuilder {
		$qb = $this->createMock(originalClassName: IQueryBuilder::class);
		$qb->method('getColumnName')->willReturnCallback(
			fn (string $column): string => implode('.', array_map(fn (string $part): string => '"'.$part.'"', explode('.', $column)))
		);
		$qb->method('createFunction')->willReturnCallback(function (string $sql): IQueryFunction {
			$function = $this->createMock(originalClassName: IQueryFunction::class);
			$function->method('__toString')->willReturn($sql);
			return $function;
		});

		return $qb;
	}//end queryBuilder()

	/**
	 * Invoke the private filterColumnRef().
	 *
	 * @param ObjectFieldFilter $field The field.
	 * @param mixed             $value The value.
	 *
	 * @return string|IQueryFunction
	 */
	private function columnRef(ObjectFieldFilter $field, mixed $value): string|IQueryFunction {
		$method = new ReflectionMethod(MagicSearchHandler::class, 'filterColumnRef');
		$method->setAccessible(true);

		return $method->invoke($this->handler, $field, $value);
	}//end columnRef()

	public function testCastColumnOnPostgresIsQuotedBeforeTheCast(): void {
		$field = new ObjectFieldFilter(qb: $this->queryBuilder(), columnName: 'status_code', propertyType: 'integer', isPostgres: true);

		$ref = $this->columnRef(field: $field, value: 'not-a-number');

		$this->assertInstanceOf(expected: IQueryFunction::class, actual: $ref);
		$this->assertSame(expected: '"t"."status_code"::text', actual: (string) $ref);
	}//end testCastColumnOnPostgresIsQuotedBeforeTheCast()

	public function testCastColumnOnMysqlIsQuotedInsideTheCast(): void {
		$field = new ObjectFieldFilter(qb: $this->queryBuilder(), columnName: 'status_code', propertyType: 'integer', isPostgres: false);

		$ref = $this->columnRef(field: $field, value: ['200', 'open']);

		$this->assertInstanceOf(expected: IQueryFunction::class, actual: $ref);
		$this->assertSame(expected: 'CAST("t"."status_code" AS CHAR)', actual: (string) $ref);
	}//end testCastColumnOnMysqlIsQuotedInsideTheCast()

	public function testUncastColumnStaysAPlainColumnName(): void {
		$field = new ObjectFieldFilter(qb: $this->queryBuilder(), columnName: 'status_code', propertyType: 'integer', isPostgres: true);

		$this->assertSame(expected: 't.status_code', actual: $this->columnRef(field: $field, value: 404));
	}//end testUncastColumnStaysAPlainColumnName()
}//end class
