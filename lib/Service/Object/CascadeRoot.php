<?php

/**
 * The root object a cascade delete started from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * The uuid and schema slug of the root object of one cascade delete, the part
 * of a {@see CascadeDeleteOrigin} that says what the cascade started from.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final readonly class CascadeRoot {

	/**
	 * Constructor.
	 *
	 * @param string      $uuid       The uuid of the root object triggering the cascade.
	 * @param string|null $schemaSlug The schema slug of the root object, for the audit row.
	 */
	public function __construct(
		public string $uuid,
		public ?string $schemaSlug,
	) {
	}//end __construct()
}//end class
