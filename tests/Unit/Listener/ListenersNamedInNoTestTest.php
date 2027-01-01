<?php

/**
 * Two listeners and a listener binding table that no test named: the
 * referenced-calculation refresh on an object update, the Files sidebar
 * script loader and the platform listener bindings
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Processes\ObjectWritePushInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterFlowWriteThroughInterface;
use OCA\OpenRegister\Listener\FilesSidebarListener;
use OCA\OpenRegister\Listener\NotifyPushListener;
use OCA\OpenRegister\Listener\NotifyPushBatch;
use OCA\OpenRegister\Listener\NotifyPushBatchInterface;
use OCA\OpenRegister\Listener\PlatformListenerBindings;
use OCA\OpenRegister\Kernel\Contracts\Core\PresencePushInterface;
use OCA\OpenRegister\Listener\ReferencedCalculationListener;
use OCA\OpenRegister\Listener\RegisterFlowWriteThroughListener;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use OCA\OpenRegister\Service\Calculation\ReferencedCalculationRefresherInterface;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Each listener tested on its own rather than only through the event
 * dispatcher wiring.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class ListenersNamedInNoTestTest extends TestCase {

	/**
	 * An object update refreshes the calculations that reference it, with
	 * the new and the old version.
	 *
	 * @return void
	 */
	public function testAnUpdateRefreshesReferencedCalculations(): void {
		$new       = new ObjectEntity();
		$old       = new ObjectEntity();
		$refresher = $this->createMock(ReferencedCalculationRefresherInterface::class);
		$refresher->expects($this->once())->method('refresh')->with($new, $old)->willReturn(2);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		(new ReferencedCalculationListener($refresher, $logger))->handle(new ObjectUpdatedEvent($new, $old));
	}//end testAnUpdateRefreshesReferencedCalculations()

	/**
	 * Any other event, a creation included, refreshes nothing and logs
	 * nothing.
	 *
	 * @return void
	 */
	public function testOtherEventsRefreshNothing(): void {
		$refresher = $this->createMock(ReferencedCalculationRefresherInterface::class);
		$refresher->expects($this->never())->method('refresh');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$listener = new ReferencedCalculationListener($refresher, $logger);

		$listener->handle(new ObjectCreatedEvent(new ObjectEntity()));
		$listener->handle(new Event());
	}//end testOtherEventsRefreshNothing()

	/**
	 * A failed refresh is logged as a warning naming the cause and does not
	 * fail the save that raised the event.
	 *
	 * @return void
	 */
	public function testAFailedRefreshIsLoggedNotThrown(): void {
		$refresher = $this->createMock(ReferencedCalculationRefresherInterface::class);
		$refresher->method('refresh')->willThrowException(new RuntimeException('schema gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[ReferencedCalculationListener] refresh failed: schema gone');

		(new ReferencedCalculationListener($refresher, $logger))->handle(new ObjectUpdatedEvent(new ObjectEntity()));
	}//end testAFailedRefreshIsLoggedNotThrown()

	/**
	 * The Files sidebar loader ignores every event but the Files app's
	 * script event, without failing.
	 *
	 * @return void
	 */
	public function testTheSidebarLoaderIgnoresOtherEvents(): void {
		(new FilesSidebarListener())->handle(new Event());

		$this->addToAssertionCount(1);
	}//end testTheSidebarLoaderIgnoresOtherEvents()

	/**
	 * The object-write push contract is bound to the notify-push listener (Platform)
	 * and the register-flow write-through contract to its listener (Processes),
	 * each implementing its contract.
	 *
	 * @return void
	 */
	public function testThePushContractIsBoundToTheNotifyPushListener(): void {
		$this->assertSame(
			[
				ObjectWritePushInterface::class => NotifyPushListener::class,
				PresencePushInterface::class => NotifyPushListener::class,
				NotifyPushBatchInterface::class => NotifyPushBatch::class,
			],
			PlatformListenerBindings::BINDINGS
		);
		$this->assertSame(
			expected: RegisterFlowWriteThroughListener::class,
			actual: ProcessesServiceBindings::BINDINGS[RegisterFlowWriteThroughInterface::class]
		);
		$this->assertTrue(is_subclass_of(NotifyPushListener::class, ObjectWritePushInterface::class));
		$this->assertTrue(is_subclass_of(RegisterFlowWriteThroughListener::class, RegisterFlowWriteThroughInterface::class));
	}//end testThePushContractIsBoundToTheNotifyPushListener()
}//end class
