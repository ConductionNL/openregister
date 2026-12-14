<?php

/**
 * Unit tests for the FlowTimerStorage value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use OCA\OpenRegister\Db\FlowTimerEventMapperInterface;
use OCA\OpenRegister\Db\FlowTimerFireMapperInterface;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerStorage;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The mappers and connection the timer service persists through. Every constructor argument is carried unchanged.
 */
#[CoversClass(FlowTimerStorage::class)]
final class FlowTimerStorageValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$timers = $this->createMock(FlowTimerMapperInterface::class);
		$fires = $this->createMock(FlowTimerFireMapperInterface::class);
		$events = $this->createMock(FlowTimerEventMapperInterface::class);
		$db = $this->createMock(IDBConnection::class);

		$value = new FlowTimerStorage(timers: $timers, fires: $fires, events: $events, db: $db);

		$this->assertSame($timers, $value->timers);
		$this->assertSame($fires, $value->fires);
		$this->assertSame($events, $value->events);
		$this->assertSame($db, $value->db);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
