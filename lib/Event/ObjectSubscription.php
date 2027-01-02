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
 * The typed form of the parameters of ObjectEventSubscription::subscribe(). Built from the event and
 * the listener; the filters and the priority are added with withers, each of which returns a copy:
 * `(new ObjectSubscription(ObjectCreatedEvent::class, MyListener::class))->forSchemas(['62'])`.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class ObjectSubscription {

	/**
	 * Register slugs/ids, or null for all.
	 *
	 * @var array<int,string>|null
	 */
	private ?array $registers = null;

	/**
	 * Schema slugs/ids, or null for all.
	 *
	 * @var array<int,string>|null
	 */
	private ?array $schemas = null;

	/**
	 * Dispatcher priority of the subscription's slot, or null for the default slot.
	 *
	 * @var integer|null
	 */
	private ?int $priority = null;

	/**
	 * Constructor.
	 *
	 * @param string $event    Event class name to subscribe to.
	 * @param string $listener IEventListener class to invoke.
	 */
	public function __construct(
		public readonly string $event,
		public readonly string $listener,
	) {
	}//end __construct()

	/**
	 * A copy that fires only for objects in these registers.
	 *
	 * @param array<int,string>|null $registers Register slugs/ids, or null for all.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function forRegisters(?array $registers): self {
		$copy            = clone $this;
		$copy->registers = $registers;
		return $copy;
	}//end forRegisters()

	/**
	 * A copy that fires only for objects of these schemas.
	 *
	 * @param array<int,string>|null $schemas Schema slugs/ids, or null for all.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function forSchemas(?array $schemas): self {
		$copy          = clone $this;
		$copy->schemas = $schemas;
		return $copy;
	}//end forSchemas()

	/**
	 * A copy in the slot of this dispatcher priority.
	 *
	 * @param integer|null $priority Dispatcher priority, or null for the default slot.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function atPriority(?int $priority): self {
		$copy           = clone $this;
		$copy->priority = $priority;
		return $copy;
	}//end atPriority()

	/**
	 * The registers it fires for.
	 *
	 * @return array<int,string>|null Register slugs/ids, or null for all.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function registers(): ?array {
		return $this->registers;
	}//end registers()

	/**
	 * The schemas it fires for.
	 *
	 * @return array<int,string>|null Schema slugs/ids, or null for all.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function schemas(): ?array {
		return $this->schemas;
	}//end schemas()

	/**
	 * The priority of its slot.
	 *
	 * @return integer|null The priority, or null for the default slot.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function priority(): ?int {
		return $this->priority;
	}//end priority()
}//end class
