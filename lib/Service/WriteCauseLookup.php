<?php
/**
 * WriteCauseLookup: the lookup read contract over the write-cause frames.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\LookupReadInterface;
use OCA\OpenRegister\Kernel\Context\WriteCause;

/**
 * Lets Processes label a read as a lookup without naming WriteCause.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause holds the request's ambient cause frames.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
final class WriteCauseLookup implements LookupReadInterface {

	/**
	 * Run the operation with its reads labelled as a lookup.
	 *
	 * @param callable $operation The read.
	 *
	 * @return mixed What the operation returns.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function asLookup(callable $operation): mixed {
		return WriteCause::asLookup(operation: $operation);
	}//end asLookup()
}//end class
