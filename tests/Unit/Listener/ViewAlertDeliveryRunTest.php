<?php

/**
 * ViewAlertDeliveryRun: one view-alert crossing being delivered to its readable recipients.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\ViewAlertDeliveryRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A fresh run has no recipients and no parameters; the listener fills them in as the crossing resolves.
 */
#[CoversClass(ViewAlertDeliveryRun::class)]
final class ViewAlertDeliveryRunTest extends TestCase {

	/**
	 * A run starts with nobody to notify and nothing to say.
	 *
	 * @return void
	 */
	public function testARunStartsWithoutRecipientsOrParameters(): void {
		$run = new ViewAlertDeliveryRun();

		$this->assertSame(expected: [], actual: $run->uids);
		$this->assertSame(expected: [], actual: $run->parameters);
	}//end testARunStartsWithoutRecipientsOrParameters()

	/**
	 * The recipients and the crossing's subject parameters are kept as the listener sets them.
	 *
	 * @return void
	 */
	public function testItKeepsTheRecipientsAndTheCrossingParameters(): void {
		$run             = new ViewAlertDeliveryRun();
		$run->uids       = ['alice', 'bob'];
		$run->parameters = ['view' => 'Open cases', 'viewId' => 'v-1', 'count' => 12, 'operator' => '>', 'threshold' => 10];

		$this->assertSame(expected: ['alice', 'bob'], actual: $run->uids);
		$this->assertSame(expected: 12, actual: $run->parameters['count']);
		$this->assertSame(expected: 'v-1', actual: $run->parameters['viewId']);
	}//end testItKeepsTheRecipientsAndTheCrossingParameters()

	/**
	 * Two runs do not share their state.
	 *
	 * @return void
	 */
	public function testTwoRunsDoNotShareState(): void {
		$first       = new ViewAlertDeliveryRun();
		$first->uids = ['alice'];

		$second = new ViewAlertDeliveryRun();

		$this->assertSame(expected: [], actual: $second->uids);
	}//end testTwoRunsDoNotShareState()
}//end class
