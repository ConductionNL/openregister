<?php

/**
 * NotificationDeclarationCheckListener: adds the check of `x-openregister-notifications` to the schema save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Notifications\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Listener;

use Closure;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\NotificationAnnotationCheck;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Contributes the notification annotation check in its slot of SchemaDeclarationOrder.
 *
 * The check refuses a url action that cannot be linked to, unless the save only
 * warns about one (a configuration import, or a save that keeps the stored block);
 * every other fault is a warning.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class NotificationDeclarationCheckListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Receives the warnings of the check.
	 */
	public function __construct(private readonly LoggerInterface $logger) {
	}//end __construct()

	/**
	 * Contribute the check.
	 *
	 * @param Event $event The collection event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof SchemaDeclarationChecksInterface) === false) {
			return;
		}

		$event->addAt(position: SchemaDeclarationOrder::NOTIFICATIONS, check: self::checkFor(logger: $this->logger, event: $event));
	}//end handle()

	/**
	 * The check for one schema: it warns about unlinkable notification actions when the event asks, else refuses them.
	 *
	 * @param LoggerInterface                  $logger The logger the check reports to.
	 * @param SchemaDeclarationChecksInterface $event  The collection event.
	 *
	 * @return Closure(Schema): void
	 */
	private static function checkFor(LoggerInterface $logger, SchemaDeclarationChecksInterface $event): Closure {
		return static function (Schema $schema) use ($logger, $event): void {
			$check = new NotificationAnnotationCheck(logger: $logger);
			if ($event->warnsOnUnlinkableNotificationActions() === true) {
				$check->warn(schema: $schema);
				return;
			}

			$check->check(schema: $schema);
		};
	}//end checkFor()
}//end class
