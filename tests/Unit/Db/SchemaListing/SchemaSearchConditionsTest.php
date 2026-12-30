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
	public function testNoConditionIsEmptyEvenWithParameters(): void {
		$this->assertTrue((new SchemaSearchConditions())->isEmpty());
		$this->assertTrue((new SchemaSearchConditions(params: ['q' => 1]))->isEmpty());
	}//end testNoConditionIsEmptyEvenWithParameters()

	public function testConditionsAndParametersAreKept(): void {
		$search = new SchemaSearchConditions(conditions: ['x LIKE :q'], params: ['q' => '%s%']);

		$this->assertFalse($search->isEmpty());
		$this->assertSame(['x LIKE :q'], $search->conditions);
		$this->assertSame(['q' => '%s%'], $search->params);
	}//end testConditionsAndParametersAreKept()
}//end class
