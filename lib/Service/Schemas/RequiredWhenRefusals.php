<?php
/**
 * RequiredWhenRefusals: the refusals of a write under its schema's x-openregister-required-when rules.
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
 * A property whose rule holds while its value is empty is refused, with the rule's own sentence.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) `fromProperty()` and `isEmpty()` are named constructors and checks on a value object.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class RequiredWhenRefusals implements RequiredWhenRefusalsInterface {

	/**
	 * The properties whose rule holds for the data while their value is empty.
	 *
	 * @param array<string, mixed> $properties The schema's properties, by name.
	 * @param array<string, mixed> $data       The values as they will be saved.
	 *
	 * @return list<array{property: string, message: string}> One refusal per such property.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function refusals(array $properties, array $data): array {
		$refusals = [];
		foreach ($properties as $name => $property) {
			$declaration = $this->declarationOf(name: (string)$name, property: $property);
			if ($declaration === null || $declaration->holds(data: $data) === false
				|| RequiredWhenDeclaration::isEmpty(value: ($data[$name] ?? null)) === false
			) {
				continue;
			}

			$refusals[] = ['property' => (string)$name, 'message' => $declaration->describe()];
		}

		return $refusals;
	}//end refusals()

	/**
	 * The property's required-when rule, or null when it is no property map or declares none.
	 *
	 * @param string $name     The property's name.
	 * @param mixed  $property The property's declaration.
	 *
	 * @return RequiredWhenDeclaration|null
	 */
	private function declarationOf(string $name, mixed $property): ?RequiredWhenDeclaration {
		if (is_array($property) === false) {
			return null;
		}

		return RequiredWhenDeclaration::fromProperty(property: $property, path: '/' . $name);
	}//end declarationOf()
}//end class
