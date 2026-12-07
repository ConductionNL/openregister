<?php

/**
 * An event dispatcher that hands a refused folder bind to the Compliance audit listener.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Listener\FolderAccessDeniedAuditListener;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;

/**
 * Wires FolderManagementHandler to the audit listener as the app does, so a
 * test can keep asserting on the audit mapper's insert.
 */
final class FolderDenialAuditDispatcher implements IEventDispatcher {
	/**
	 * The listener every dispatched event goes to.
	 *
	 * @var FolderAccessDeniedAuditListener
	 */
	private FolderAccessDeniedAuditListener $listener;

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $auditTrailMapper The audit mapper the listener stores through.
	 * @param LoggerInterface           $logger           The logger the listener warns on.
	 */
	public function __construct(AuditTrailMapperInterface $auditTrailMapper, LoggerInterface $logger) {
		$this->listener = new FolderAccessDeniedAuditListener(auditTrailMapper: $auditTrailMapper, logger: $logger);
	}//end __construct()

	public function addListener(string $eventName, callable $listener, int $priority = 0): void {
	}//end addListener()

	public function removeListener(string $eventName, callable $listener): void {
	}//end removeListener()

	public function addServiceListener(string $eventName, string $className, int $priority = 0): void {
	}//end addServiceListener()

	public function hasListeners(string $eventName): bool {
		return true;
	}//end hasListeners()

	public function dispatch(string $eventName, Event $event): void {
		$this->listener->handle(event: $event);
	}//end dispatch()

	public function dispatchTyped(Event $event): void {
		$this->listener->handle(event: $event);
	}//end dispatchTyped()
}//end class
