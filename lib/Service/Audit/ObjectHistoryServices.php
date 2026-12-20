<?php

/**
 * The services ObjectHistoryForReaders reads one object's history with.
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

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;

/**
 * The trail reader, the entry redactor, the register lookup and the doelbinding guard of a reader's history.
 *
 * The read-access and read-event-visibility guards are not in here:
 * they stay direct constructor parameters of ObjectHistoryForReaders.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
 */
final class ObjectHistoryServices {

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $auditTrailMapper Reads the object's entries.
	 * @param HistoryEntryRedactor      $redactor         Removes what the reader may not see from each entry.
	 * @param RegisterMapperInterface   $registerMapper   Resolves the register for the doelbinding guard.
	 * @param PurposeGuard              $purposeGuard     The doelbinding guard the object GET runs.
	 */
	public function __construct(
		public readonly AuditTrailMapperInterface $auditTrailMapper,
		public readonly HistoryEntryRedactor $redactor,
		public readonly RegisterMapperInterface $registerMapper,
		public readonly PurposeGuard $purposeGuard,
	) {
	}//end __construct()
}//end class
