<?php

/**
 * An object that moved and the address it moved to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * The uuid of a moved object and its new address.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
 */
final class MovedObject {

	/**
	 * Name the moved object.
	 *
	 * @param string        $uuid The moved object's uuid.
	 * @param ObjectAddress $to   Its new register and schema.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $uuid,
		public readonly ObjectAddress $to,
	) {
	}//end __construct()
}//end class
