<?php

/**
 * The reference a cascade restore item names, and the write that would put it back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

/**
 * The property and value of a relink, and where the object lives for the relinking write.
 *
 * Every field is null for an object that no longer exists; the value is null for
 * every class but a relink.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class CascadeRelink {
	/**
	 * Constructor.
	 *
	 * @param string|null $property  The reference property, for a relink or a changed reference.
	 * @param mixed       $relinkTo  The value a relink writes into the property.
	 * @param mixed       $register  The object's register, for the relinking write.
	 * @param mixed       $schemaRef The object's schema id, for the relinking write.
	 */
	public function __construct(
		public readonly ?string $property=null,
		public readonly mixed $relinkTo=null,
		public readonly mixed $register=null,
		public readonly mixed $schemaRef=null,
	) {
	}//end __construct()
}//end class
