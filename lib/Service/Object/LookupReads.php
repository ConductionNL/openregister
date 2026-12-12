<?php

/**
 * Runs an object read as a lookup, for callers outside Core.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\LookupReadsInterface;
use OCA\OpenRegister\Service\WriteCause;

/**
 * The Kernel port over WriteCause::asLookup(), which holds the ambient cause frames.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-every-audit-entry-names-the-cause-of-the-write-req-rcn-001
 */
final class LookupReads implements LookupReadsInterface {

	/**
	 * Run a read as a lookup.
	 *
	 * @param callable $operation The read.
	 *
	 * @return mixed What the read returns.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause::asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-every-audit-entry-names-the-cause-of-the-write-req-rcn-001
	 */
	public function asLookup(callable $operation): mixed {
		return WriteCause::asLookup($operation);
	}//end asLookup()
}//end class
