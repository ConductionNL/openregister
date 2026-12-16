<?php

/**
 * RenderSelection
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Contract
 * @package   OCA\OpenRegister\Kernel\Contracts
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * What a render call asks to see of an object: the relations to extend, the filter it must match, the fields to keep and the properties to drop.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class RenderSelection {
	/**
	 * Constructor.
	 *
	 * @param array|string|null $extend Properties to extend the object with
	 * @param array|null        $filter Filters the rendered object must match
	 * @param array|null        $fields Fields to include in the output
	 * @param array|null        $unset  Properties to remove from the output
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function __construct(
		public readonly array|string|null $extend,
		public readonly ?array $filter,
		public readonly ?array $fields,
		public readonly ?array $unset,
	) {
	}//end __construct()

	/**
	 * The selection a search query asks for: its `_filter`, `_fields` and `_unset`, each as a list, with this extend.
	 *
	 * A comma-separated option becomes a list of trimmed, non-empty names.
	 *
	 * @param array             $query  The search query.
	 * @param array|string|null $extend The relations to extend.
	 *
	 * @return self
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public static function fromQuery(array $query, array|string|null $extend): self {
		return new self(
			extend: $extend,
			filter: self::listOf(value: ($query['_filter'] ?? null)),
			fields: self::listOf(value: ($query['_fields'] ?? null)),
			unset: self::listOf(value: ($query['_unset'] ?? null))
		);
	}//end fromQuery()

	/**
	 * A comma-separated option as a list of trimmed, non-empty names; any other value as it is.
	 *
	 * @param array|string|null $value The option.
	 *
	 * @return array|null The list.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	private static function listOf(array|string|null $value): ?array {
		if (is_string($value) === true) {
			return array_filter(array_map('trim', explode(',', $value)));
		}

		return $value;
	}//end listOf()
}//end class
