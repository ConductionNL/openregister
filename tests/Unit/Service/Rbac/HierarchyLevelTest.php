<?php

/**
 * One level of a table hierarchy the access check walks: its table, its parent column and an optional limit.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\HierarchyLevel;
use PHPUnit\Framework\TestCase;

/**
 * Coverage metadata is deliberately absent, as in ActionEvaluatedEventTest.
 */
class HierarchyLevelTest extends TestCase {

	/**
	 * A level keeps its table, its parent column and its limit.
	 *
	 * @return void
	 */
	public function testKeepsEveryValueInItsOwnField(): void {
		$level = new HierarchyLevel(table: 'registers', parentColumn: 'parent_id', limit: 5);

		$this->assertSame(expected: 'registers', actual: $level->table);
		$this->assertSame(expected: 'parent_id', actual: $level->parentColumn);
		$this->assertSame(expected: 5, actual: $level->limit);
	}//end testKeepsEveryValueInItsOwnField()

	/**
	 * A level built without a limit has none.
	 *
	 * @return void
	 */
	public function testLimitDefaultsToNull(): void {
		$level = new HierarchyLevel(table: 'registers', parentColumn: 'parent_id');

		$this->assertNull(actual: $level->limit);
	}//end testLimitDefaultsToNull()
}//end class
