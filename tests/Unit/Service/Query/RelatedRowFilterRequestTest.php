<?php

/**
 * RelatedRowFilterRequestTest
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use Error;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Query\RelatedRowFilterRequest;
use PHPUnit\Framework\TestCase;
use TypeError;

/**
 * A related-row filter request carries the request query and the schema its `_ref` blocks are read against.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class RelatedRowFilterRequestTest extends TestCase {

	/**
	 * The request hands back the query and the schema it was built with.
	 *
	 * @return void
	 */
	public function testItKeepsTheQueryAndTheSchema(): void {
		$schema  = new Schema();
		$query   = ['_ref' => ['besluit' => ['status' => 'open']], '_limit' => 20];
		$request = new RelatedRowFilterRequest(query: $query, schema: $schema);

		$this->assertSame($query, $request->query);
		$this->assertSame($schema, $request->schema);
	}//end testItKeepsTheQueryAndTheSchema()

	/**
	 * Without a schema the request reads against none.
	 *
	 * @return void
	 */
	public function testTheSchemaDefaultsToNone(): void {
		$request = new RelatedRowFilterRequest(query: []);

		$this->assertNull($request->schema);
		$this->assertSame([], $request->query);
	}//end testTheSchemaDefaultsToNone()

	/**
	 * Something that is not a schema is refused, so the filters are never read against the wrong thing.
	 *
	 * @return void
	 */
	public function testANonSchemaIsRefused(): void {
		$this->expectException(TypeError::class);
		new RelatedRowFilterRequest(query: [], schema: 'besluit');
	}//end testANonSchemaIsRefused()

	/**
	 * The query cannot be swapped once the request is built.
	 *
	 * @return void
	 */
	public function testTheQueryCannotChangeAfterwards(): void {
		$request = new RelatedRowFilterRequest(query: ['_ref' => []]);

		$this->expectException(Error::class);
		$request->query = [];
	}//end testTheQueryCannotChangeAfterwards()
}//end class
