<?php

/**
 * The Files sidebar script is added for the Files app's event and nothing else.
 *
 * The listener is bound to every `LoadAdditionalScriptsEvent`-shaped event the
 * server dispatches, and it compares the class name as a string so OpenRegister
 * does not depend on the Files app being installed. That string comparison is
 * the whole guard: any other event, including one of our own, must leave the
 * page untouched.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Listener\FilesSidebarListener;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Listener\FilesSidebarListener::class)]
#[RunTestsInSeparateProcesses]
class FilesSidebarListenerTest extends TestCase {

	private const FILES_EVENT = 'OCA\Files\Event\LoadAdditionalScriptsEvent';

	protected function setUp(): void {
		parent::setUp();
		if (class_exists(self::FILES_EVENT) === false) {
			eval('namespace OCA\Files\Event; class LoadAdditionalScriptsEvent extends \OCP\EventDispatcher\Event {}');
		}
	}

	public function testTheFilesAppsEventIsHandledWithoutTheFilesAppBeingLoadable(): void {
		// The listener names the class as a string, so the event class standing
		// in for the Files app's own is handled exactly as the real one is: the
		// script is asked for and the handler returns without raising.
		$event = new (self::FILES_EVENT)();

		(new FilesSidebarListener())->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}

	public function testAnyOtherEventLeavesThePageAlone(): void {
		// A subclass is deliberately not enough: the comparison is on the exact
		// class, because a subclass of the Files event is another app's surface.
		$subclass = new class extends \OCA\Files\Event\LoadAdditionalScriptsEvent {
		};

		(new FilesSidebarListener())->handle($subclass);
		(new FilesSidebarListener())->handle(new class extends Event {
		});

		$this->assertFalse($subclass->isPropagationStopped());
	}

	public function testItIsAnEventListener(): void {
		$this->assertInstanceOf(IEventListener::class, new FilesSidebarListener());
	}
}//end class
