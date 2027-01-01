<?php

/**
 * Property-level RBAC: what one user may read and write of an object's fields.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\Object\Permission\PropertyReadAccessInterface;
use OCA\OpenRegister\Service\Object\Permission\PropertyRulesInterface;
use OCA\OpenRegister\Service\Object\Permission\PropertyWriteAccessInterface;
use OCA\OpenRegister\Service\Object\Permission\WriteOnlyPropertiesInterface;

/**
 * The contract callers of PropertyRbacHandler type against.
 *
 * Bound in ContractBindings. Every method is described on PropertyRbacHandler.
 *
 * The union of four roles under Service/Object/Permission; a caller may depend on the thinnest
 * role that covers its use.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
interface PropertyRbacHandlerInterface extends
	PropertyReadAccessInterface,
	PropertyWriteAccessInterface,
	PropertyRulesInterface,
	WriteOnlyPropertiesInterface
{
}//end interface
