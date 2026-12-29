<?php

/**
 * The register and schema an object lives in.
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
 * Where an object is stored: its register and schema ids.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
 */
final class ObjectAddress {

	/**
	 * Name an address.
	 *
	 * @param int $register The register.
	 * @param int $schema   The schema.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly int $register,
		public readonly int $schema,
	) {
	}//end __construct()
}//end class
