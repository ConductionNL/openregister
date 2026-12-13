<?php

/**
 * ReleasedArguments: the separate arguments a released signature took, read from one variadic.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use Error;

/**
 * The separate arguments of a released signature, collected by one `mixed ...$released` parameter.
 *
 * A public method or constructor whose main form takes value objects still accepts the
 * separate arguments its release took, by name or by position, through a trailing variadic.
 * PHP collects named arguments there by name and extra positional ones by index; this reads
 * both back against the release's argument list. An unknown name and a name given twice fail
 * as they did when each was its own parameter; positional arguments past the list are dropped,
 * as PHP drops them for a plain signature.
 */
final class ReleasedArguments {

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $values Every released argument, given or defaulted.
	 */
	private function __construct(
		private readonly array $values,
	) {
	}//end __construct()

	/**
	 * Read what the variadic collected against the release's arguments.
	 *
	 * @param array<int|string,mixed> $given    What the variadic collected.
	 * @param array<string,mixed>     $defaults Each released argument's default, in the release's positional order.
	 *
	 * @return self The released arguments.
	 *
	 * @throws Error When a name is not one of the release's arguments, or an argument is given twice.
	 */
	public static function read(array $given, array $defaults): self {
		$names = array_keys($defaults);
		self::refuseOverwrites(given: $given, names: $names);

		$values = $defaults;
		foreach ($given as $key => $value) {
			$name = self::nameOf(key: $key, names: $names);
			if ($name !== null) {
				$values[$name] = $value;
			}
		}

		return new self(values: $values);
	}//end read()

	/**
	 * Refuse an argument given both by position and by name, as PHP does for a plain signature.
	 *
	 * @param array<int|string,mixed> $given What the variadic collected.
	 * @param array<int,string>       $names The release's arguments in positional order.
	 *
	 * @return void
	 *
	 * @throws Error When an argument is given twice.
	 */
	private static function refuseOverwrites(array $given, array $names): void {
		foreach ($names as $position => $name) {
			if (array_key_exists($position, $given) === true && array_key_exists($name, $given) === true) {
				throw new Error('Named parameter $' . $name . ' overwrites previous argument');
			}
		}
	}//end refuseOverwrites()

	/**
	 * The released argument a key of the variadic stands for.
	 *
	 * @param int|string        $key   A position (counted from the variadic) or a name.
	 * @param array<int,string> $names The release's arguments in positional order.
	 *
	 * @return string|null The argument, or null for a position past the list.
	 *
	 * @throws Error When the name is not one of the release's arguments.
	 */
	private static function nameOf(int|string $key, array $names): ?string {
		if (is_int($key) === true) {
			return ($names[$key] ?? null);
		}

		if (in_array($key, $names, true) === false) {
			throw new Error('Unknown named parameter $' . $key);
		}

		return $key;
	}//end nameOf()

	/**
	 * One released argument.
	 *
	 * @param string $name The argument.
	 *
	 * @return mixed Its value, or its default when not given.
	 */
	public function get(string $name): mixed {
		return $this->values[$name];
	}//end get()

	/**
	 * Every released argument.
	 *
	 * @return array<string,mixed> Name to value, defaults filled in.
	 */
	public function all(): array {
		return $this->values;
	}//end all()
}//end class
