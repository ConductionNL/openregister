<?php

/**
 * OpenRegister CommandOptions
 *
 * Adds a console command's options from a JSON file beside the command, so the
 * option table is data rather than code outside every function.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude Command option tables moved from constants to JSON; no behaviour of its own.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command\Support;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;

/**
 * Reads a command's option table from JSON and adds each option to the command, in order.
 *
 * The file maps each option name to `mode` (a list of `required`, `optional`, `none`,
 * `array` and `negatable`), `description` and, when it has one, `default`.
 *
 * @spec exclude Command option tables moved from constants to JSON; no behaviour of its own.
 */
final class CommandOptions {

	/**
	 * The InputOption mode bit of each mode name the files use.
	 *
	 * @var array<string, int>
	 */
	private const MODES = [
		'required' => InputOption::VALUE_REQUIRED,
		'optional' => InputOption::VALUE_OPTIONAL,
		'none' => InputOption::VALUE_NONE,
		'array' => InputOption::VALUE_IS_ARRAY,
		'negatable' => InputOption::VALUE_NEGATABLE,
	];

	/**
	 * Add every option the file lists to the command, in the file's order.
	 *
	 * @param Command $command The command to add the options to.
	 * @param string  $file    The absolute path of the command's options JSON file.
	 *
	 * @return void
	 */
	public static function addTo(Command $command, string $file): void {
		foreach (self::read(file: $file) as $name => $option) {
			$command->addOption(
				name: $name,
				shortcut: null,
				mode: $option['mode'],
				description: $option['description'],
				default: $option['default']
			);
		}
	}//end addTo()

	/**
	 * The options a file lists, each with its mode as InputOption bits.
	 *
	 * @param string $file The absolute path of the options JSON file.
	 *
	 * @return array<string, array{mode: int, description: string, default: mixed}>
	 */
	public static function read(string $file): array {
		$options = json_decode((string) file_get_contents($file), true, 8, JSON_THROW_ON_ERROR);
		foreach ($options as $name => $option) {
			$options[$name] = [
				'mode' => self::mode(names: $option['mode']),
				'description' => $option['description'],
				'default' => ($option['default'] ?? null),
			];
		}

		return $options;
	}//end read()

	/**
	 * The InputOption bits of a list of mode names.
	 *
	 * @param list<string> $names The mode names.
	 *
	 * @return int
	 */
	private static function mode(array $names): int {
		$mode = 0;
		foreach ($names as $name) {
			$mode |= self::MODES[$name];
		}

		return $mode;
	}//end mode()
}//end class
