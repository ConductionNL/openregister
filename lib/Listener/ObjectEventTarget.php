<?php

/**
 * The register and schema ids an object event is about.
 *
 * Split out of ObjectEventProxyListener, which routes each dispatched event
 * to the subscriptions that want it; this reads which object the event carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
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

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\EventDispatcher\Event;

/**
 * Reads the written object's register and schema ids off a dispatched event.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class ObjectEventTarget {

	/**
	 * Read the written object's register and schema ids off the event.
	 *
	 * The third element says whether the event carries an `ObjectEntity` at
	 * all. Without one (a merge) the caller cannot apply a filter and invokes.
	 * With one, a null id means the object has no register or schema, which a
	 * filtered subscription reads as "not mine" and skips (fail closed).
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array{0: string|null, 1: string|null, 2: bool}
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function identify(Event $event): array {
		$object = $this->writtenObject(event: $event);
		if (($object instanceof ObjectEntity) === false) {
			return [null, null, false];
		}

		return [$this->idOf(value: $object->getRegister()), $this->idOf(value: $object->getSchema()), true];
	}//end identify()

	/**
	 * The object an event carries, whichever accessor it uses.
	 *
	 * ObjectUpdatingEvent carries the written object as getNewObject() and
	 * has no getObject(). Reading only getObject() left every pre-update
	 * event undecidable, so every ObjectUpdatingEvent subscriber ran on
	 * every update in every register, whatever it declared.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return mixed The carried object, or null.
	 */
	private function writtenObject(Event $event): mixed {
		if (method_exists($event, 'getObject') === true) {
			return $event->getObject();
		}

		if (method_exists($event, 'getNewObject') === true) {
			return $event->getNewObject();
		}

		return null;
	}//end writtenObject()

	/**
	 * A register or schema reference as a string id.
	 *
	 * @param mixed $value The reference the object carries.
	 *
	 * @return string|null Null when the object carries none.
	 */
	private function idOf(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end idOf()
}//end class
