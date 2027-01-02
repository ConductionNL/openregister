<?php

/**
 * SchemaSearchConditions: the raw search conditions of one SchemaMapper::findAll() read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SchemaListing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaListing;

/**
 * The SQL conditions a listing ORs together, and the named parameters they bind.
 *
 * @spec exclude schema read plumbing of SchemaMapper, not a capability of its own
 */
final class SchemaSearchConditions {
	/**
	 * Constructor
	 *
	 * @param array<int, string>   $conditions The conditions, ORed together; none adds no clause.
	 * @param array<string, mixed> $params     The named parameters the conditions bind.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly array $conditions=[],
		public readonly array $params=[],
	) {
	}//end __construct()

	/**
	 * Whether there is no condition to add.
	 *
	 * @return bool
	 *
	 * @spec exclude schema read plumbing of SchemaMapper, not a capability of its own
	 */
	public function isEmpty(): bool {
		return $this->conditions === [];
	}//end isEmpty()
}//end class
