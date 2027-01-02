<?php

/**
 * The area registrars Application runs, named in a data file instead of in its code.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category AppInfo
 * @package  OCA\OpenRegister\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppInfo;

use UnexpectedValueException;

/**
 * Runs the registration and boot steps of the areas, read from appinfo/area-registrars.json.
 *
 * Each slot is an ordered list of `class::method` steps. Application runs a slot at the point in its
 * sequence where it used to call those registrars one by one, so the order of registration is the
 * one it had, and no area's registrar is named in Application. A step receives the arguments its
 * method declares by name: `context`, `server` or `appId`.
 *
 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
 */
final class AreaRegistrars {

	/**
	 * The slots that ship with the app.
	 */
	public const SLOTS_FILE = __DIR__ . '/../../appinfo/area-registrars.json';

	/**
	 * Constructor.
	 *
	 * @param array<string, list<array{class: string, method: string}>> $slots Slot name => ordered steps.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly array $slots,
	) {
	}//end __construct()

	/**
	 * Read the slots of a file.
	 *
	 * @param string $path The JSON file.
	 *
	 * @return self
	 *
	 * @throws UnexpectedValueException When the file is missing or is not a map of slots.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public static function fromFile(string $path=self::SLOTS_FILE): self {
		$json = @file_get_contents(filename: $path);
		if ($json === false) {
			throw new UnexpectedValueException(message: 'The area registrar file cannot be read: '.$path);
		}

		$slots = json_decode(json: $json, associative: true);
		if (is_array($slots) === false) {
			throw new UnexpectedValueException(message: 'The area registrar file is not a map of slots: '.$path);
		}

		return new self(slots: $slots);
	}//end fromFile()

	/**
	 * Run the steps of one slot, in order.
	 *
	 * @param string               $slot The slot name.
	 * @param array<string, mixed> $args The arguments a step may take, by parameter name.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the slot or one of its steps does not exist.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public function run(string $slot, array $args): void {
		if (isset($this->slots[$slot]) === false) {
			throw new UnexpectedValueException(message: 'No area registrar slot named '.$slot);
		}

		foreach ($this->slots[$slot] as $step) {
			$callable = [$step['class'], $step['method']];
			if (is_callable(value: $callable) === false) {
				throw new UnexpectedValueException(message: 'The area registrar step '.$step['class'].'::'.$step['method'].' cannot be called');
			}

			$accepted = [];
			foreach ((new \ReflectionMethod(objectOrMethod: $step['class'], method: $step['method']))->getParameters() as $parameter) {
				if (array_key_exists(key: $parameter->getName(), array: $args) === true) {
					$accepted[$parameter->getName()] = $args[$parameter->getName()];
				}
			}

			$callable(...$accepted);
		}//end foreach
	}//end run()
}//end class
