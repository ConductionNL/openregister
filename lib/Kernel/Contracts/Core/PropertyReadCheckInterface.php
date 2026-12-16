<?php

/**
 * Core port: whether the current user may read one property of an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\SchemaProperty;

/**
 * The single property read check a caller outside Core asks of the property rules (an export).
 *
 * Implemented by Service/PropertyRbacHandler with its own method.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
 */
interface PropertyReadCheckInterface {

	/**
	 * Whether the current user may read the property.
	 *
	 * @param SchemaProperty        $property The schema and the property name to check.
	 * @param PropertyAccessRequest $request  The object data (for conditional matching).
	 *
	 * @return bool True if the user can read the property.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
	 */
	public function canReadProperty(SchemaProperty $property, PropertyAccessRequest $request): bool;
}//end interface
