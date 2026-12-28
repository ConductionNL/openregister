<?php

/**
 * ObjectSubscription: one filtered object-event subscription, as declared from an app's boot().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

/**
 * The event, the listener, the registers and schemas it cares about, and its dispatcher priority.
 *
 * The typed form of the parameters of ObjectEventSubscription::subscribe().
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class ObjectSubscription {

	/**
	 * Constructor.
	 *
	 * @param string                 $event     Event class name to subscribe to.
	 * @param string                 $listener  IEventListener class to invoke.
	 * @param array<int,string>|null $registers Register slugs/ids, or null for all.
	 * @param array<int,string>|null $schemas   Schema slugs/ids, or null for all.
	 * @param int|null               $priority  Dispatcher priority of the subscription's slot, or null for the default slot.
	 */
	public function __construct(
		public readonly string $event,
		public readonly string $listener,
		public readonly ?array $registers=null,
		public readonly ?array $schemas=null,
		public readonly ?int $priority=null,
	) {
	}//end __construct()
}//end class
