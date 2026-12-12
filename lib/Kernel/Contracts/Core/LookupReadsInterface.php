<?php

/**
 * Core port: run an object read as a lookup.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * What a caller outside Core asks of the audit cause of a read: mark it a lookup.
 *
 * A read that hands an object on (a flow step, a resolver) is still audited, but it is not a
 * person opening the object, so it must not land in that person's recently opened list.
 * Implemented by Service/Object/LookupReads over WriteCause::asLookup().
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface LookupReadsInterface {

	/**
	 * Run a read as a lookup; a read under a non-person cause (a scheduled run) keeps that cause.
	 *
	 * @param callable $operation The read.
	 *
	 * @return mixed What the read returns.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-every-audit-entry-names-the-cause-of-the-write-req-rcn-001
	 */
	public function asLookup(callable $operation): mixed;
}//end interface
