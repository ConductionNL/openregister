<?php

/**
 * An event remembers whether it was raised during a quiet write.
 *
 * A quiet write (for example a bulk import) must not wake listeners, and the
 * event carries that fact itself so a listener that runs later still knows.
 * These assertions pin when the flag is stamped and that it does not change
 * afterwards.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Event\QuietAwareEvent;
use OCA\OpenRegister\Event\QuietEventTrait;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * The quiet flag of an event.
 */
#[CoversTrait(\OCA\OpenRegister\Event\QuietEventTrait::class)]
class QuietEventTraitTest extends TestCase {

	/**
	 * Build an event that stamps its quiet flag when it is created.
	 *
	 * @return Event&QuietAwareEvent The event.
	 */
	private function event(): Event&QuietAwareEvent {
		return new class () extends Event implements QuietAwareEvent {
			use QuietEventTrait;

			/**
			 * Create the event and stamp the flag.
			 */
			public function __construct() {
				parent::__construct();
				$this->stampQuiet();
			}//end __construct()
		};
	}//end event()

	/**
	 * An event raised outside a quiet write is not quiet.
	 *
	 * @return void
	 */
	public function testAnEventRaisedOutsideAQuietWriteIsNotQuiet(): void {
		$this->assertFalse(condition: $this->event()->isQuiet());
	}//end testAnEventRaisedOutsideAQuietWriteIsNotQuiet()

	/**
	 * An event raised during a quiet write is quiet, and a quiet event is silenced.
	 *
	 * @return void
	 */
	public function testAnEventRaisedDuringAQuietWriteIsQuiet(): void {
		$quiet = (new QuietWrites())->during(operation: fn (): Event&QuietAwareEvent => $this->event());

		$this->assertTrue(condition: $quiet->isQuiet());
		$this->assertTrue(condition: (new QuietWrites())->silences(event: $quiet));
	}//end testAnEventRaisedDuringAQuietWriteIsQuiet()

	/**
	 * The flag is fixed when the event is created: it does not follow the write that ends later.
	 *
	 * @return void
	 */
	public function testTheFlagDoesNotChangeAfterTheQuietWriteEnds(): void {
		$quiet = (new QuietWrites())->during(operation: fn (): Event&QuietAwareEvent => $this->event());

		$this->assertFalse(condition: (new QuietWrites())->active());
		$this->assertTrue(condition: $quiet->isQuiet());
		$this->assertTrue(condition: (new QuietWrites())->silences(event: $quiet));
	}//end testTheFlagDoesNotChangeAfterTheQuietWriteEnds()

	/**
	 * A loud event raised before a quiet write stays loud inside it.
	 *
	 * @return void
	 */
	public function testALoudEventStaysLoudInsideALaterQuietWrite(): void {
		$loud = $this->event();

		(new QuietWrites())->during(operation: function () use ($loud): void {
			$this->assertFalse(condition: $loud->isQuiet());
		});
	}//end testALoudEventStaysLoudInsideALaterQuietWrite()
}//end class
