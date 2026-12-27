<?php

/**
 * LifecycleDefinitionLookup — what an object's lifecycle definition is looked up by.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * The definition schema, the object's register, the values a definition must
 * hold and the definition id the object pins.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleDefinitionLookup {

	/**
	 * Constructor.
	 *
	 * @param string                $schema   The definition schema, '' when the edges name none.
	 * @param string                $register The object's register, '' when it has none.
	 * @param array<string, scalar> $wanted   Definition property to the value it must hold.
	 * @param string                $pin      The definition id the object pins, or ''.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $schema,
		public readonly string $register,
		public readonly array $wanted,
		public readonly string $pin,
	) {
	}//end __construct()

	/**
	 * The store filters every lookup starts from: the schema, plus the register when there is one.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function scopeFilters(): array {
		$filters = ['schema' => $this->schema];
		if ($this->register !== '') {
			$filters['register'] = $this->register;
		}

		return $filters;
	}//end scopeFilters()

	/**
	 * The store filters that narrow the read: the scope and every non-empty string wanted value.
	 *
	 * @return array<string, scalar>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function narrowingFilters(): array {
		$filters = $this->scopeFilters();
		foreach ($this->wanted as $property => $value) {
			if (is_string($value) === true && $value !== '') {
				$filters[$property] = $value;
			}
		}

		return $filters;
	}//end narrowingFilters()
}//end class
