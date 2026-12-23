<?php

/**
 * WatcherRecipients: the watcher kind without a container
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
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

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Service\Notification\WatcherRecipients;
use OCP\IServerContainer;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Without a container, or when the watcher service cannot be had, nobody is told.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class WatcherRecipientsTest extends TestCase {

	/**
	 * No container disables the kind.
	 *
	 * @return void
	 */
	public function testNoContainerResolvesToNobody(): void {
		$watchers = new WatcherRecipients(serverContainer: null, logger: new NullLogger());

		$this->assertSame([], $watchers->resolveWatcherRecipients(object: new ObjectEntity()));
	}//end testNoContainerResolvesToNobody()

	/**
	 * A failing service lookup fails closed.
	 *
	 * @return void
	 */
	public function testFailingLookupFailsClosed(): void {
		$container = $this->createMock(IServerContainer::class);
		$container->method('get')->willThrowException(new \RuntimeException('no service'));
		$watchers = new WatcherRecipients(serverContainer: $container, logger: new NullLogger());

		$this->assertSame([], $watchers->resolveWatcherRecipients(object: new ObjectEntity()));
	}//end testFailingLookupFailsClosed()
}//end class
