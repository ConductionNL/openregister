<?php

/**
 * RequiredWhenRefusals: the required-when rules of a schema, judged on one object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use OCA\OpenRegister\Kernel\Contracts\Core\RequiredWhenRefusalsInterface;

/**
 * Reads each property's RequiredWhenDeclaration and names the ones an object breaks.
 *
 * The whole cost for a schema that declares no rule is one scan of its properties. *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-conditionally-required-field-is-enforced-on-every-save
 */
final class RequiredWhenRefusals implements RequiredWhenRefusalsInterface {

	/**
	 * Every property whose conditions all hold while it is empty.
	 *
	 * @param array<string, mixed> $properties The schema's properties, keyed by name.
	 * @param array<string, mixed> $data       The object's values as they will be saved.
	 *
	 * @return array<int, array{property: string, message: string}> The refusals, empty when none.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-conditionally-required-field-is-enforced-on-every-save
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `fromProperty()` and `isEmpty()` are named constructors and checks on a value object.
	 */
	#[\Override]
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
