<?php

/**
 * The row a bulk save identified: its metadata, its object data and its position.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObjects
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObjects;

use OCA\OpenRegister\Service\Object\SaveObjects\IdentifiedRow;
use PHPUnit\Framework\TestCase;

/**
 * Coverage metadata is deliberately absent, as in ActionEvaluatedEventTest.
 */
class IdentifiedRowTest extends TestCase {

	/**
	 * A row keeps the metadata, the object data and the index it was built with.
	 *
	 * @return void
	 */
	public function testKeepsEveryValueInItsOwnField(): void {
		$row = new IdentifiedRow(selfData: ['uuid' => 'abc'], object: ['name' => 'Ada'], index: 3);

		$this->assertSame(expected: ['uuid' => 'abc'], actual: $row->selfData);
		$this->assertSame(expected: ['name' => 'Ada'], actual: $row->object);
		$this->assertSame(expected: 3, actual: $row->index);
	}//end testKeepsEveryValueInItsOwnField()
}//end class
