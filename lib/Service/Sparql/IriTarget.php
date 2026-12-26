<?php

/**
 * OpenRegister IriTarget
 *
 * What an IRI of this instance names: an object, a node inside one, or a register.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql;

/**
 * The row an IRI resolves to.
 *
 * For an object (`thing`) and a nested node (`skolem`) it names the register,
 * schema and uuid of the row; a nested node adds the JSON pointer into that
 * row (`/adres`, `/contacten/0`). A `register` target names only the register.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-B.3
 */
final class IriTarget {

	public const THING = 'thing';

	public const SKOLEM = 'skolem';

	public const REGISTER = 'register';

	/**
	 * Build a target.
	 *
	 * @param string $kind     One of THING, SKOLEM or REGISTER.
	 * @param string $register The register slug or uuid.
	 * @param string $schema   The schema slug or uuid; empty for a register.
	 * @param string $uuid     The object uuid; empty for a register.
	 * @param string $pointer  The JSON pointer of a nested node; empty otherwise.
	 */
	public function __construct(
		public readonly string $kind,
		public readonly string $register,
		public readonly string $schema='',
		public readonly string $uuid='',
		public readonly string $pointer='',
	) {
	}//end __construct()
}//end class
