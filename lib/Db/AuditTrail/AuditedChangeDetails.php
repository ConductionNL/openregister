<?php

/**
 * OpenRegister AuditedChangeDetails
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\AuditTrail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\AuditTrail;

/**
 * Where an audited change came from: cascade context, origin marks and the read rule that granted a read.
 *
 * The optional part of an AuditedChange; an empty instance records none of it.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */
final class AuditedChangeDetails {

	/**
	 * Constructor.
	 *
	 * @param array|null  $cascadeContext Referential-integrity cascade context to fold into `changed`.
	 * @param array       $marks          Named markers of where the change came from (a revert
	 *                                    names the point it restored), folded into `changed`.
	 * @param string|null $ruleDigest     Digest of the read rule that granted a read, or null.
	 * @param string|null $ruleVersion    The schema version that rule belonged to, or null.
	 *
	 * @spec openspec/specs/content-versioning/spec.md
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function __construct(
		public readonly ?array $cascadeContext = null,
		public readonly array $marks = [],
		public readonly ?string $ruleDigest = null,
		public readonly ?string $ruleVersion = null,
	) {
	}//end __construct()
}//end class
