<?php

/**
 * OpenRegister RelationAddressRewriteInterface
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * Point the stored relation rows of an object at the address it now lives at.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
 */
interface RelationAddressRewriteInterface {
	/**
	 * Rewrite the register and schema every relation row stores for an object.
	 *
	 * Both ends: a row hanging off the object gets its source address
	 * rewritten, a row pointing at it its target address. Rows already naming
	 * the new address are left alone.
	 *
	 * @param MovedObject $moved The object's uuid, which a move does not change, and the register and schema it now lives in.
	 *
	 * @return int The number of rows rewritten.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
	 */
	public function rewrite(MovedObject $moved): int;
}//end interface
