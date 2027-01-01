<?php

/**
 * Unit tests for RelatedRowFilterRequest.
 *
 * @category Tests\Unit\Service\Query
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use Error;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Query\RelatedRowFilterRequest;
use PHPUnit\Framework\TestCase;

/**
 * The request carries the query and, when known, the schema, and cannot be changed.
 */
class RelatedRowFilterRequestTest extends TestCase {

	/**
	 * The query and schema come back as given.
	 *
	 * @return void
	 */
	public function testCarriesTheQueryAndSchema(): void {
		$schema  = new Schema();
		$query   = ['_related' => ['author' => 'uuid-1'], '_limit' => 5];
		$request = new RelatedRowFilterRequest(query: $query, schema: $schema);

		$this->assertSame($query, $request->query);
		$this->assertSame($schema, $request->schema);
	}//end testCarriesTheQueryAndSchema()

	/**
	 * Without a schema the request has none.
	 *
	 * @return void
	 */
	public function testSchemaDefaultsToNull(): void {
		$request = new RelatedRowFilterRequest(query: []);

		$this->assertSame([], $request->query);
		$this->assertNull($request->schema);
	}//end testSchemaDefaultsToNull()

	/**
	 * A readonly carrier refuses a change after construction.
	 *
	 * @return void
	 */
	public function testCannotBeChangedAfterConstruction(): void {
		$request = new RelatedRowFilterRequest(query: ['a' => 1]);

		$this->expectException(Error::class);
		$request->query = ['b' => 2];
	}//end testCannotBeChangedAfterConstruction()
}//end class
