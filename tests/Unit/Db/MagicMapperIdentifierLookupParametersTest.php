<?php

/**
 * A find by identifier compares the id and uuid columns with bound parameters.
 *
 * Nextcloud's expression builder quotes a plain string as a column name and
 * leaves an IParameter as it is. A placeholder cast to a string therefore
 * became `"t"."_id" = ":dcValue1"`, which PostgreSQL refuses with 42703, and
 * every find in a register+schema table failed.
 *
 * The query is built by reflection on the private lookup query, as
 * MagicMapperIdentifierBoundTest does, so no full mapper or database is needed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectLookup;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class MagicMapperIdentifierLookupParametersTest extends TestCase {

	public function testTheIdAndUuidColumnsAreComparedWithParametersNotStrings(): void {
		$compared = [];
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(
			static function (string $column, mixed $value) use (&$compared): string {
				$compared[$column] = $value;
				return $column . ' = ?';
			}
		);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('createFunction')->willReturn($this->createMock(IQueryFunction::class));
		$qb->method('createNamedParameter')->willReturnCallback(
			function (): IParameter {
				$parameter = $this->createMock(IParameter::class);
				$parameter->method('__toString')->willReturn(':dcValue1');
				return $parameter;
			}
		);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$class = new ReflectionClass(MagicMapper::class);
		$mapper = $class->newInstanceWithoutConstructor();
		$class->getProperty('db')->setValue($mapper, $db);
		$lookup = (new MagicObjectLookup(register: new Register(), schema: new Schema()))->lookingFor(identifier: '12', tableName: 'openregister_table_1_2');
		$class->getMethod('identifierLookupQuery')->invokeArgs($mapper, [$lookup]);

		$this->assertSame(['t._id', 't._uuid', 't._slug', 't._uri'], array_keys($compared));
		foreach ($compared as $column => $value) {
			$this->assertInstanceOf(IParameter::class, $value, $column . ' must be compared with a parameter');
		}
	}//end testTheIdAndUuidColumnsAreComparedWithParametersNotStrings()
}//end class
