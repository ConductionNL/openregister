<?php

/**
 * Unit tests for FileHitQuery: the trimmed term and the schemas a file hit must belong to.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Search\FileHitQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The term is trimmed, a query without term or schema is empty, and only the
 * searched schemas are allowed, whether their ids came as ints or strings.
 *
 */
#[CoversClass(\OCA\OpenRegister\Search\FileHitQuery::class)]
class FileHitQueryTest extends TestCase {

	/**
	 * The term is trimmed.
	 *
	 * @return void
	 */
	public function testTermIsTrimmed(): void {
		$this->assertSame(expected: 'jansen', actual: (new FileHitQuery(term: "  jansen\n", schemaIds: [3]))->term);
	}//end testTermIsTrimmed()

	/**
	 * A blank term or no schema makes the query empty; a term and a schema do not.
	 *
	 * @return void
	 */
	public function testEmptyWithoutTermOrSchema(): void {
		$this->assertTrue(condition: (new FileHitQuery(term: '   ', schemaIds: [3]))->isEmpty());
		$this->assertTrue(condition: (new FileHitQuery(term: 'jansen', schemaIds: []))->isEmpty());
		$this->assertFalse(condition: (new FileHitQuery(term: 'jansen', schemaIds: [3]))->isEmpty());
	}//end testEmptyWithoutTermOrSchema()

	/**
	 * Only the searched schemas are allowed; string ids count as their number.
	 *
	 * @return void
	 */
	public function testAllowsOnlyTheSearchedSchemas(): void {
		$query = new FileHitQuery(term: 'jansen', schemaIds: ['3', 5]);

		$this->assertTrue(condition: $query->allows(schemaId: 3));
		$this->assertTrue(condition: $query->allows(schemaId: 5));
		$this->assertFalse(condition: $query->allows(schemaId: 4));
	}//end testAllowsOnlyTheSearchedSchemas()
}//end class
