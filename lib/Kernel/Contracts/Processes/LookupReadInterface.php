<?php
/**
 * LookupReadInterface: run an object read as a lookup, not as a person opening the object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

/**
 * Marks the reads inside an operation as lookups.
 *
 * A Processes step that reads an object to hand it on (a flow node extending a
 * reference) is not a person opening that object: the read is still audited,
 * but as a lookup, so the object does not land in the person's recently opened
 * list. Core binds this to its write-cause frames; a run that already carries a
 * non-person cause (a scheduled run) keeps it.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
interface LookupReadInterface {

	/**
	 * Run the operation with its reads labelled as a lookup.
	 *
	 * @param callable $operation The read.
	 *
	 * @return mixed What the operation returns.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function asLookup(callable $operation): mixed;
}//end interface
