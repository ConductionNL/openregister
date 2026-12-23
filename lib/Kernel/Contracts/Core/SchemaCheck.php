<?php
/**
 * SchemaCheck: what an object is validated against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The schema entity to validate against, and the properties recorded as not supplied (name => reason code).
 *
 * The schema is typed `object` so the Kernel names no storage class; the validator refuses anything but a schema.
 *
 * @spec openspec/specs/flow-object-write-node/spec.md
 */
final class SchemaCheck {

	/**
	 * Constructor.
	 *
	 * @param object                $schema      The schema entity.
	 * @param array<string, string> $notSupplied Properties excused from being required, mapped to their reason codes.
	 */
	public function __construct(
		public readonly object $schema,
		public readonly array $notSupplied = [],
	) {
	}//end __construct()
}//end class
