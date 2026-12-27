<?php

/**
 * RequiredWhenRefusals: the `requiredWhen` check of one write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use OCA\OpenRegister\Kernel\Contracts\Core\RequiredWhenRefusalsInterface;

/**
 * Reads each property's `requiredWhen` declaration and lists the ones the
 * write leaves empty while their condition holds. A schema that declares no
 * rule costs one scan of its properties.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class RequiredWhenRefusals implements RequiredWhenRefusalsInterface {

	/**
	 * The refusals for one write.
	 *
	 * @param array<string, mixed> $properties The schema's properties, by name.
	 * @param array<string, mixed> $data       The values as they will be saved.
	 *
	 * @return array<int, array{property: string, message: string}> The refusals, in property order.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `fromProperty()` and `isEmpty()` are named constructors and checks on a value object.
	 */
	#[\Override]
	public function refusalsFor(array $properties, array $data): array {
		$refusals = [];
		foreach ($properties as $name => $property) {
			if (is_array($property) === false) {
				continue;
			}

			$declaration = RequiredWhenDeclaration::fromProperty(property: $property, path: '/' . $name);
			if ($declaration === null || $declaration->holds(data: $data) === false) {
				continue;
			}

			if (RequiredWhenDeclaration::isEmpty(value: ($data[$name] ?? null)) === true) {
				$refusals[] = ['property' => (string)$name, 'message' => $declaration->describe()];
			}
		}

		return $refusals;
	}//end refusalsFor()
}//end class
