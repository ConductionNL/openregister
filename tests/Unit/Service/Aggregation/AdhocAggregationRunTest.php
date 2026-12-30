<?php

/**
 * Unit tests for AdhocAggregationRun, the inputs of one ad-hoc aggregation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Service\Aggregation\AdhocAggregationRun;
use PHPUnit\Framework\TestCase;

/**
 * The run carries its register and schema from the table it is given.
 */
class AdhocAggregationRunTest extends TestCase {

	/**
	 * The register and schema of the run are the table's own, and the table is kept whole.
	 *
	 * @return void
	 */
	public function testRegisterAndSchemaComeFromTheTable(): void {
		$register = new Register();
		$schema   = new Schema();
		$table    = new RegisterSchema(register: $register, schema: $schema);
		$query    = AggregationQuery::create(metric: 'count');

		$run = new AdhocAggregationRun(table: $table, query: $query, resolvedQuery: $query);

		$this->assertSame(expected: $table, actual: $run->table);
		$this->assertSame(expected: $register, actual: $run->register);
		$this->assertSame(expected: $schema, actual: $run->schema);
	}//end testRegisterAndSchemaComeFromTheTable()

	/**
	 * The caller's query and the resolved query stay apart, and the read gate applies by default.
	 *
	 * @return void
	 */
	public function testQueriesStayApartAndBypassIsOffByDefault(): void {
		$table    = new RegisterSchema(register: new Register(), schema: new Schema());
		$query    = AggregationQuery::create(metric: 'count');
		$resolved = AggregationQuery::create(metric: 'sum', field: 'amount');

		$run = new AdhocAggregationRun(table: $table, query: $query, resolvedQuery: $resolved);

		$this->assertSame(expected: $query, actual: $run->query);
		$this->assertSame(expected: $resolved, actual: $run->resolvedQuery);
		$this->assertFalse(condition: $run->bypassRbac);

		$system = new AdhocAggregationRun(table: $table, query: $query, resolvedQuery: $resolved, bypassRbac: true);
		$this->assertTrue(condition: $system->bypassRbac);
	}//end testQueriesStayApartAndBypassIsOffByDefault()
}//end class
