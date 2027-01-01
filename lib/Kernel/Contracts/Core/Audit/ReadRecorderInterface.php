<?php

/**
 * ReadRecorderInterface: Records that an object was read, at once or deferred to the end of the request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core\Audit;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Records that an object was read, at once or deferred to the end of the request.
 *
 * A role of {@see \OCA\OpenRegister\Db\AuditTrailMapperInterface}, which extends it.
 */
interface ReadRecorderInterface
{

	/**
	 * Record a read of one object, naming the read rule that granted it when one did.
	 *
	 * @param ObjectEntity $object      The object read.
	 * @param string|null  $ruleDigest  The SHA-256 of the granting rule's canonical JSON, or null.
	 * @param string|null  $ruleVersion The schema version that rule belonged to, or null.
	 *
	 * @return AuditTrail The `read` entry.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function recordRead(ObjectEntity $object, ?string $ruleDigest = null, ?string $ruleVersion = null): AuditTrail;

	/**
	 * Build the `read` row of one object now and write it when the request ends.
	 *
	 * @param ObjectEntity $object      The object read.
	 * @param string|null  $ruleDigest  The SHA-256 of the granting rule's canonical JSON, or null.
	 * @param string|null  $ruleVersion The schema version that rule belonged to, or null.
	 *
	 * @return AuditTrail The `read` entry, not yet written.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
	 */
	public function deferRead(ObjectEntity $object, ?string $ruleDigest = null, ?string $ruleVersion = null): AuditTrail;

	/**
	 * Write the read rows deferRead() holds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
	 */
	public function flushDeferredReads(): void;

}//end interface
