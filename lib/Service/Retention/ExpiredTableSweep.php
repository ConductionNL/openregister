<?php

/**
 * ExpiredTableSweep: the register and schema one sweep pass handles, their expiry, and whether it only counts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Retention
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Retention;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * One opted-in table of {@see ExpiredObjectSweeper::sweep()}, with the expiry its schema declares.
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */
final readonly class ExpiredTableSweep {
	/**
	 * Constructor.
	 *
	 * @param Register          $register    The register.
	 * @param Schema            $schema      The schema.
	 * @param ExpiryDeclaration $declaration The schema's expiry.
	 * @param bool              $dryRun      Count only, change nothing.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function __construct(
		public Register $register,
		public Schema $schema,
		public ExpiryDeclaration $declaration,
		public bool $dryRun=false,
	) {
	}//end __construct()
}//end class
