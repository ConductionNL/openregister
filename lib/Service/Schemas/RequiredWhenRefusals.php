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
 * @copyright 2026 Conduction B.V.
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
			$refusal = self::refusalFor(name: (string)$name, subject: ['property' => $property, 'data' => $data]);
			if ($refusal !== null) {
				$refusals[] = $refusal;
			}
		}

		return $refusals;
	}//end refusalsFor()

	/**
	 * The refusal of one property, or null when it is not required by the data or is filled.
	 *
	 * @param string                                          $name    The property name.
	 * @param array{property: mixed, data: array<string, mixed>} $subject The property's schema, and the object data.
	 *
	 * @return array{property: string, message: string}|null The refusal, or null.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `isEmpty()` is a check on a value object.
	 */
	private static function refusalFor(string $name, array $subject): ?array {
		['property' => $property, 'data' => $data] = $subject;
		if (is_array($property) === false) {
			return null;
		}

		$declaration = self::holdingDeclaration(property: $property, name: $name, data: $data);
		if ($declaration === null || RequiredWhenDeclaration::isEmpty(value: ($data[$name] ?? null)) === false) {
			return null;
		}

		return ['property' => $name, 'message' => $declaration->describe()];
	}//end refusalFor()

	/**
	 * The property's required-when declaration when its condition holds for the data, else null.
	 *
	 * @param array<string, mixed> $property The property definition.
	 * @param string               $name     The property name.
	 * @param array<string, mixed> $data     The object's data.
	 *
	 * @return RequiredWhenDeclaration|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `fromProperty()` is the value object's named constructor.
	 */
	private static function holdingDeclaration(array $property, string $name, array $data): RequiredWhenDeclaration|null {
		$declaration = RequiredWhenDeclaration::fromProperty(property: $property, path: '/' . $name);
		if ($declaration === null || $declaration->holds(data: $data) === false) {
			return null;
		}

		return $declaration;
	}//end holdingDeclaration()
}//end class
