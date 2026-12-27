<?php
/**
 * RequiredWhenRefusals: Core's answer to RequiredWhenRefusalsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use OCA\OpenRegister\Kernel\Contracts\Core\RequiredWhenRefusalsInterface;

/**
 * Reads each property's required-when declaration and refuses an empty value whose condition holds.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class RequiredWhenRefusals implements RequiredWhenRefusalsInterface {

	/**
	 * The properties whose condition holds for the data while their value is empty.
	 *
	 * @param array<string, mixed> $properties The schema's properties, keyed by name.
	 * @param array<string, mixed> $data       The values as they will be saved.
	 *
	 * @return array<int, array{property: string, message: string}> One refusal per such property.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `fromProperty()` and `isEmpty()` are named constructors and checks on a value object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function refusals(array $properties, array $data): array {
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
	}//end refusals()
}//end class
