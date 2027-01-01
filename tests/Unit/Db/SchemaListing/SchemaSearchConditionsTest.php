<?php

/**
 * Unit tests for SchemaSearchConditions.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaListing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaListing;

use OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions::class)]
class SchemaSearchConditionsTest extends TestCase {
	/**
	 * Without a condition the search is empty, also when parameters are given.
	 *
	 * @return void
	 */
	public function testNoConditionIsEmptyEvenWithParameters(): void {
		self::assertTrue(condition: (new SchemaSearchConditions())->isEmpty());
		self::assertTrue(condition: (new SchemaSearchConditions(params: ['q' => 1]))->isEmpty());
	}//end testNoConditionIsEmptyEvenWithParameters()

	/**
	 * The conditions and their parameters are kept as given.
	 *
	 * @return void
	 */
	public function testConditionsAndParametersAreKept(): void {
		$search = new SchemaSearchConditions(conditions: ['x LIKE :q'], params: ['q' => '%s%']);

		self::assertFalse(condition: $search->isEmpty());
		self::assertSame(expected: ['x LIKE :q'], actual: $search->conditions);
		self::assertSame(expected: ['q' => '%s%'], actual: $search->params);
	}//end testConditionsAndParametersAreKept()
}//end class
