<?php

/**
 * OpenRegister ObjectEventFilterRun
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * One declared filter (registers or schemas) being compared against the
 * written object's register or schema id.
 *
 * Built by {@see ObjectEventProxyListener} per filter it checks; it never
 * leaves that class (ADR-011 Rule 3, modelled on CascadeRun).
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class ObjectEventFilterRun {

	/**
	 * The written object's register or schema id, null when it carries none.
	 *
	 * @var string|null
	 */
	public ?string $id = null;

	/**
	 * True when this is the schema filter, false for the register filter.
	 *
	 * @var boolean
	 */
	public bool $isSchema = false;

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
	public static function targetOf(Event $event): array {
		$object = self::writtenObject(event: $event);
		if (($object instanceof ObjectEntity) === false) {
			return [null, null, false];
		}

		return [self::idOf(value: $object->getRegister()), self::idOf(value: $object->getSchema()), true];
	}//end targetOf()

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
	private static function writtenObject(Event $event): mixed {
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
	private static function idOf(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end idOf()
}//end class
