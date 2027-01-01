<?php

/**
 * The register lookup and the doelbinding guard of a reader's history.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Db\RegisterMapperInterface;

/**
 * The register lookup and the doelbinding guard ObjectHistoryForReaders runs, as the object GET does.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
 */
final class ObjectHistoryPurpose {

	/**
	 * Bundle the register lookup and the guard.
	 *
	 * @param RegisterMapperInterface $registerMapper Resolves the register for the doelbinding guard.
	 * @param PurposeGuard            $purposeGuard   The doelbinding guard the object GET runs.
	 */
	public function __construct(
		public readonly RegisterMapperInterface $registerMapper,
		public readonly PurposeGuard $purposeGuard,
	) {
	}//end __construct()
}//end class
