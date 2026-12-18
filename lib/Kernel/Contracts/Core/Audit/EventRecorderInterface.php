<?php

/**
 * EventRecorderInterface: Records events beside a plain change: an object event, an integrity action, a tool call, a register event.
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
use OCA\OpenRegister\Db\AuditTrail\RegisterAuditEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\ToolInvocation;
use OCA\OpenRegister\Service\Object\IntegrityAuditEntry;

/**
 * Records events beside a plain change: an object event, an integrity action, a tool call, a register event.
 *
 * A role of {@see \OCA\OpenRegister\Db\AuditTrailMapperInterface}, which extends it.
 */
interface EventRecorderInterface
{

	/**
	 * Record a non-CRUD action on one object, with an explicit actor when one is named.
	 *
	 * @param AuditTrail\ObjectAuditEvent $event The object, action, context, and the explicit actor and address.
	 *
	 * @return AuditTrail The created audit trail entry
	 */
	public function recordObjectEvent(AuditTrail\ObjectAuditEvent $event): AuditTrail;

	/**
	 * Record what referential integrity did to one object: build the row, stamp its expiry, insert it.
	 *
	 * The row's expiry follows the retention of `$entry->object` (or#4101); without
	 * one it is retained indefinitely, as {@see applyRetentionExpiry()} says. A
	 * database failure is thrown; the caller decides whether that blocks it.
	 *
	 * @param IntegrityAuditEntry $entry What happened to which object, by whom, and the object itself when found.
	 *
	 * @return AuditTrail The stored row.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function recordIntegrityAction(IntegrityAuditEntry $entry): AuditTrail;

	/**
	 * Create one immutable, hash-chained audit record for an MCP tool
	 * invocation (ADR-063 chain 2/3, EU AI Act art.12/14).
	 *
	 * Reuses the existing `AuditTrail` table and `AuditHashService` hash
	 * chain unchanged — `action` is namespaced `mcp.{verb}` (e.g.
	 * `mcp.search`) so it never collides with the plain `create` / `update`
	 * / `delete` / `read` object-CRUD actions that statistics code buckets
	 * on. Acting identity is resolved from the ambient Nextcloud session,
	 * exactly like {@see createAuditTrail()} — the IMcpToolProvider ABI does
	 * not thread an acting-agent identity into `invokeTool()`, so a
	 * non-human agent principal cannot be distinguished from the session's
	 * human user yet (tracked as a DEFERRED_QUESTION coordinated with
	 * Hermiq's `agent-tool-governance-and-disclosure` change).
	 *
	 * @param ToolInvocation $invocation The tool id, the SHA-256 digest of its canonical arguments (never raw
	 *                                   values), the outcome summary and the register, schema and object it touched.
	 *
	 * @return AuditTrail The persisted, hash-chained entry.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-006 — Every invocation is audited)
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is standard Symfony UID pattern
	 */
	public function recordToolInvocation(ToolInvocation $invocation): AuditTrail;

	/**
	 * Create one immutable, hash-chained audit record for a register-level event.
	 *
	 * For what happens to a register as a whole rather than to one of its objects, such
	 * as a compliance export being requested. The row names the register and no object,
	 * so it stays off every object's timeline, and it is chained and verified like any
	 * other row.
	 *
	 * @param RegisterAuditEvent $event The register id; the action, namespaced as `<area>.<verb>`; the details,
	 *                                  stored as the result summary; and the actor, the session user when unnamed.
	 *
	 * @return AuditTrail The persisted, hash-chained entry.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	public function recordRegisterEvent(RegisterAuditEvent $event): AuditTrail;

}//end interface
