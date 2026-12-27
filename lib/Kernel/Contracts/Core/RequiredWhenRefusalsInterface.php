<?php

/**
 * RequiredWhenRefusalsInterface: Core's port for judging the required-when rules of a schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Which `x-openregister-required-when` rules of a schema an object breaks.
 *
 * The rule itself (RequiredWhenDeclaration) lives in Core beside the property
 * validator that also reads it; the save guard (RequiredWhenListener, Processes)
 * asks through this port, so it does not name the declaration. *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-conditionally-required-field-is-enforced-on-every-save
 */
interface RequiredWhenRefusalsInterface {

	/**
	 * Every property whose conditions all hold while it is empty.
	 *
	 * @param array<string, mixed> $properties The schema's properties, keyed by name.
	 * @param array<string, mixed> $data       The object's values as they will be saved.
	 *
	 * @return array<int, array{property: string, message: string}> The refusals, empty when none.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-conditionally-required-field-is-enforced-on-every-save
	 */
	public function refusals(array $properties, array $data): array;
}//end interface
