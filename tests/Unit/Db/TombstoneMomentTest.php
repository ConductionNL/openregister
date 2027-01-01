<?php

/**
 * The moment a source record was tombstoned: its source id and the time.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\TombstoneMoment;
use PHPUnit\Framework\TestCase;

/**
 * Coverage metadata is deliberately absent, as in ActionEvaluatedEventTest.
 */
class TombstoneMomentTest extends TestCase {

	/**
	 * A moment keeps the source id and the exact time it was built with.
	 *
	 * @return void
	 */
	public function testKeepsTheSourceAndTheTime(): void {
		$at = new \DateTime('2026-12-30 10:00:00');
		$moment = new TombstoneMoment(sourceId: 42, tombstonedAt: $at);

		$this->assertSame(expected: 42, actual: $moment->sourceId);
		$this->assertSame(expected: $at, actual: $moment->tombstonedAt);
	}//end testKeepsTheSourceAndTheTime()
}//end class
