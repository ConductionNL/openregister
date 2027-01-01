<?php

/**
 * OpenRegister DottedParamTree
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

namespace OCA\OpenRegister\Service\Object;


/**
 * Request parameters with PHP's dot-to-underscore mangling undone: `person_address_street`
 * becomes `person => address => street`.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class DottedParamTree {

	/**
	 * The rebuilt parameters.
	 *
	 * @var array<string, mixed>
	 */
	public array $params = [];

	/**
	 * Set a parameter as-is.
	 *
	 * @param string $key   The parameter name.
	 * @param mixed  $value The value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function set(string $key, mixed $value): void {
		$this->params[$key] = $value;
	}//end set()

	/**
	 * Set a parameter under the nested path its underscores spell; a scalar met on the way is replaced by an array.
	 *
	 * @param string $key   The mangled parameter name.
	 * @param mixed  $value The value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function nest(string $key, mixed $value): void {
		$this->params = self::withPath(node: $this->params, parts: explode('_', $key), value: $value);
	}//end nest()

	/**
	 * The node with the value set at the path; a scalar met on the way is replaced by an array.
	 *
	 * @param array<string, mixed> $node  The node to set the value in.
	 * @param array<int, string>   $parts The remaining path segments, at least one.
	 * @param mixed                $value The value.
	 *
	 * @return array<string, mixed> The node with the value set.
	 */
	private static function withPath(array $node, array $parts, mixed $value): array {
		$head = array_shift($parts);
		if ($parts === []) {
			$node[$head] = $value;
			return $node;
		}

		$child = [];
		if (isset($node[$head]) === true && is_array($node[$head]) === true) {
			$child = $node[$head];
		}

		$node[$head] = self::withPath(node: $child, parts: $parts, value: $value);

		return $node;
	}//end withPath()
}//end class
