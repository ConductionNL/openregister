<?php

/**
 * CoreListenerSlots: the event listener lines of each Core listener slot.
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
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use InvalidArgumentException;
use UnexpectedValueException;

/**
 * The Core area's slot table: which (event, listener) lines each slot registers, in their order.
 *
 * Only CoreListenerRegistrar reads it. The registrar is the entry the other
 * components call at each slot's position; the table stays inside Core, so a
 * new Core listener changes no file another component depends on. The table
 * itself is core-listener-slots.json beside this class: per slot, why it is
 * there and its (event class, listener class) lines.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class CoreListenerSlots {

	/**
	 * The table, read once per process.
	 *
	 * @var array<string, list<array{0: class-string, 1: class-string}>>|null
	 */
	private static ?array $slots = null;

	/**
	 * The lines of a declared slot.
	 *
	 * @param string $slot A key of core-listener-slots.json.
	 *
	 * @return list<array{0: class-string, 1: class-string}>
	 *
	 * @throws InvalidArgumentException When the slot is not declared.
	 *
	 * @spec exclude Container wiring; each listener carries its own spec.
	 */
	public function linesOf(string $slot): array {
		$slots = self::table();
		if (isset($slots[$slot]) === false) {
			throw new InvalidArgumentException('Unknown Core listener slot "' . $slot . '"');
		}

		return $slots[$slot];
	}//end linesOf()

	/**
	 * Every slot and its lines, from the JSON file beside this class.
	 *
	 * @return array<string, list<array{0: class-string, 1: class-string}>>
	 *
	 * @throws UnexpectedValueException When the file is missing or a slot has no lines.
	 *
	 * @spec exclude Container wiring; each listener carries its own spec.
	 */
	private static function table(): array {
		if (self::$slots === null) {
			$decoded = json_decode((string) file_get_contents(__DIR__ . '/core-listener-slots.json'), true);
			if (is_array($decoded) === false) {
				throw new UnexpectedValueException('core-listener-slots.json is missing or not JSON.');
			}

			self::$slots = array_map(static fn (array $entry): array => $entry['lines'], $decoded);
		}

		return self::$slots;
	}//end table()
}//end class
