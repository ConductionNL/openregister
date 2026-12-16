<?php

/**
 * RefusalRecorderInterface: Records refused requests and administrative decisions: shared master data, party queries, purposes, hardening, exports.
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
use OCA\OpenRegister\Db\AuditTrail\HardeningChange;
use OCA\OpenRegister\Db\AuditTrail\PurposeRefusal;
use OCA\OpenRegister\Db\AuditTrail\SharedMasterDataRefusal;
use OCA\OpenRegister\Kernel\Contracts\Core\ExportOutcome;

/**
 * Records refused requests and administrative decisions: shared master data, party queries, purposes, hardening, exports.
 *
 * A role of {@see \OCA\OpenRegister\Db\AuditTrailMapperInterface}, which extends it.
 */
interface RefusalRecorderInterface
{

	/**
	 * Create one immutable, hash-chained audit record for a write that was
	 * refused because the resource is shared master data held by another
	 * organisation.
	 *
	 * A gemeenschappelijke regeling shares its code lists, its case types and
	 * its parties across several legal entities, and the read path now hands a
	 * consumer the holder's rows. The moment a consumer can SEE the holder's
	 * code list, "they tried to change it" becomes a question an auditor asks
	 * and a 403 alone cannot answer. This is the answer.
	 *
	 * Object-less by construction, following
	 * {@see recordPartyQueryRefusal()}: there is no object, because the
	 * write never happened. `object` has been nullable since
	 * Version1Date20260423100000 for exactly this shape of row.
	 *
	 * 🔑 THE ACTOR IS PSEUDONYMOUS AND THE CONTEXT IS REDACTED BEFORE IT
	 * ARRIVES. This method persists what it is handed; REQ-SLE-003 is enforced
	 * by {@see \OCA\OpenRegister\Service\TenantLogRedactor} at the call site,
	 * because the same context also goes to the log and the two must not
	 * disagree about what a line may carry.
	 *
	 * @param SharedMasterDataRefusal $refusal The holding and the attempting organisation, the resource type
	 *                                         (`register` or `schema`), and the already-redacted context, the
	 *                                         target and the pseudonymous actor.
	 *
	 * @return AuditTrail The persisted, hash-chained entry.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is the standard Symfony UID pattern, as recordPartyQueryRefusal.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/tenant-isolation-audit/spec.md#requirement-a-log-line-names-the-tenant-pseudonymously-and-never-carries-a-secret-req-sle-003
	 */
	public function recordSharedMasterDataRefusal(SharedMasterDataRefusal $refusal): AuditTrail;

	/**
	 * Create one immutable, hash-chained audit record for a party query that
	 * was refused for exceeding the administered cap.
	 *
	 * A refusal is the interesting event, not the search: proportionality is
	 * the duty a functionaris gegevensbescherming asks about, and "who tried
	 * to pull four hundred people out of the register" is the question the
	 * trail has to answer. The entry carries no result, because there was
	 * none — that is the point of a refusal rather than a truncation.
	 *
	 * The query text is recorded verbatim so the attempt can be read back.
	 * It is a search term an authenticated caller typed, not a record about a
	 * person, and the trail is already the instance's protected surface.
	 *
	 * @param AuditTrail\PartyQueryRefusal $refusal The query that was refused, the administered maximum result count, how many
	 *                                   parties it would have matched, and the schema searched when it named one.
	 *
	 * @return AuditTrail The persisted, hash-chained entry.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is the standard Symfony UID pattern, as recordToolInvocation.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-person-query-over-the-administered-cap-is-refused-req-prm-004
	 */
	public function recordPartyQueryRefusal(AuditTrail\PartyQueryRefusal $refusal): AuditTrail;

	/**
	 * Create one immutable, hash-chained audit record for a read that was
	 * refused because it named no usable purpose.
	 *
	 * The refusal is the interesting event, exactly as it is for a party query
	 * over the cap: "who tried to read the BRP without naming a grondslag" is
	 * a question the functionaris gegevensbescherming asks, and a refusal that
	 * leaves no trace answers it with silence.
	 *
	 * The purpose is quoted back verbatim. It is a short administered code the
	 * caller itself sent, not a record about a person.
	 *
	 * @param PurposeRefusal $refusal Which refusal it was (one of PurposeRefusedException's RULE_ constants),
	 *                                the purpose the caller named, and the register and schema being read.
	 *
	 * @return AuditTrail The persisted, hash-chained entry.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is the standard Symfony UID pattern, as recordPartyQueryRefusal.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function recordPurposeRefusal(PurposeRefusal $refusal): AuditTrail;

	/**
	 * Record one change to a security control, or one refused attempt at a change.
	 *
	 * WHY THE REFUSAL IS AUDITED TOO. A weakening that was refused is the most
	 * interesting row on the page: somebody tried to turn the lockout down, and
	 * the instance said no. An audit trail that only holds the changes that
	 * succeeded cannot tell a security officer that anybody tried.
	 *
	 * No object, no register and no schema: a control is instance-wide, and
	 * attaching it to an arbitrary object would put it on that object's timeline
	 * where it does not belong. Same shape as
	 * {@see recordPartyQueryRefusal()}.
	 *
	 * @param HardeningChange $change   The control, the value before, the value asked for, and the refusal.
	 * @param bool            $accepted Whether the change was made.
	 *
	 * @return AuditTrail The persisted, hash-chained entry.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is the standard Symfony UID pattern.
	 */
	public function recordHardeningChange(HardeningChange $change, bool $accepted): AuditTrail;

	/**
	 * Create one immutable, hash-chained audit record for an export.
	 *
	 * An export is the moment data leaves the instance, so it belongs on the
	 * trail beside the writes. The entry names the actor, the profile, the row
	 * count and the time, which is the set an incident is reconstructed from.
	 *
	 * A REFUSAL is recorded on the same terms and for the same reason: "who
	 * tried to take this register off the instance" is a question a functionaris
	 * gegevensbescherming asks, and a trail that only holds the successes cannot
	 * answer it.
	 *
	 * The entry hangs on a register and a schema rather than on an object,
	 * because an export has no single object. Same shape as
	 * {@see recordPartyQueryRefusal()}.
	 *
	 * @param ExportOutcome $export `completed` or `refused`; the profile, format, value mode, row count and, on a
	 *                              refusal, the reason; the register and schema; and the principal the export ran as
	 *                              when it is not the session user.
	 *
	 * @return AuditTrail The persisted, hash-chained entry.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is the standard Symfony UID pattern, as recordToolInvocation.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function recordExport(ExportOutcome $export): AuditTrail;

}//end interface
