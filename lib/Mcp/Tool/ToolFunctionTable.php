<?php

/**
 * OpenRegister tool function table
 *
 * Expands the compact function rows of an LLphant tool into OpenAI
 * function calling definitions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tool
 * @package  OCA\OpenRegister\Mcp\Tool
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Tool;

use ReflectionClass;

/**
 * Finds a tool's `[name, subject, action, description, [parameter => [type,
 * description]], required]` rows and turns them into function definitions.
 */
final class ToolFunctionTable {

	/**
	 * The function rows of a tool, from the nearest class in its hierarchy that has some.
	 *
	 * Walks the tool's class and then its parents, stopping before the base class.
	 * A class that declares its own FUNCTIONS constant answers with it; any other
	 * class answers with its entry in tool-functions.json, keyed by fully qualified
	 * class name.
	 *
	 * @param class-string $tool The tool class.
	 * @param class-string $base The base class, whose own FUNCTIONS constant is not a declaration.
	 *
	 * @return array<int, array<int, mixed>> The rows, or none when no class in the hierarchy declares any.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public static function rowsOf(string $tool, string $base): array {
		foreach ([$tool, ...array_values(class_parents($tool))] as $class) {
			$rows = self::rowsDeclaredBy(class: $class, base: $base);
			if ($rows !== null) {
				return $rows;
			}
		}

		return [];
	}//end rowsOf()

	/**
	 * The rows one class declares itself: its own FUNCTIONS constant, else its file entry.
	 *
	 * The file beside this class is read once per process. One row per function:
	 * [name, subject, action, description, {parameter: [type, description]}, required].
	 *
	 * @param class-string $class The class to ask.
	 * @param class-string $base  The base class, whose own FUNCTIONS constant is not a declaration.
	 *
	 * @return array<int, array<int, mixed>>|null The rows, or null when the class declares none.
	 */
	private static function rowsDeclaredBy(string $class, string $base): ?array {
		static $file = null;
		$constant = (new ReflectionClass($class))->getReflectionConstant('FUNCTIONS');
		if ($constant !== false && $constant->getDeclaringClass()->getName() === $class && $class !== $base) {
			return $constant->getValue();
		}

		$file ??= json_decode((string) file_get_contents(__DIR__ . '/tool-functions.json'), true, 6, JSON_THROW_ON_ERROR);

		return ($file[$class] ?? null);
	}//end rowsDeclaredBy()

	/**
	 * Expand every row into a function definition.
	 *
	 * @param array<int, array<int, mixed>> $rows The compact rows
	 *
	 * @return array<int, array<string, mixed>> The function definitions
	 */
	public static function expand(array $rows): array {
		return array_map(callback: [self::class, 'definition'], array: $rows);
	}//end expand()

	/**
	 * One function definition.
	 *
	 * @param array<int, mixed> $row The compact row
	 *
	 * @return array<string, mixed> The function definition
	 */
	public static function definition(array $row): array {
		return [
			'name' => $row[0],
			'subject' => $row[1],
			'action' => $row[2],
			'description' => $row[3],
			'parameters' => [
				'type' => 'object',
				'properties' => self::properties(parameters: $row[4]),
				'required' => $row[5],
			],
		];
	}//end definition()

	/**
	 * The JSON-schema properties of a row's `[name => [type, description]]` parameters.
	 *
	 * @param array<string, array<int, string>> $parameters The compact parameters
	 *
	 * @return array<string, array{type: string, description: string}>
	 */
	private static function properties(array $parameters): array {
		$properties = [];
		foreach ($parameters as $parameter => $spec) {
			$properties[$parameter] = ['type' => $spec[0], 'description' => $spec[1]];
		}

		return $properties;
	}//end properties()
}//end class
