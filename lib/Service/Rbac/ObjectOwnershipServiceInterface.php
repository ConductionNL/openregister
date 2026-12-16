<?php

/**
 * ObjectOwnershipServiceInterface: the part of ObjectOwnershipService that the object ownership controller uses.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The methods of ObjectOwnershipService that callers outside its component use.
 * Callers depend on this interface, not on the class.
 *
 * It is the union of ObjectOwnerGroupInterface (set the owning group of an object) and
 * ObjectOwnerTransferInterface (claim, assign, release and reassign the owner of objects).
 */
interface ObjectOwnershipServiceInterface extends ObjectOwnerGroupInterface, ObjectOwnerTransferInterface {
}//end interface
