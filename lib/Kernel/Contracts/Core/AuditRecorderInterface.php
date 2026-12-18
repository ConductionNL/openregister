<?php
/**
 * AuditRecorderInterface: where Core records a change to the audit trail and reads a page of it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The write half of the audit trail as Core uses it: an object change, a slug backfill, and a page
 * of the trail as plain arrays. It names no audit row, so a caller below the audit trail needs no
 * Compliance class.
 *
 * Writing plain AuditEntry values, one or many, is AuditEntryWriterInterface; one action on one
 * object is ObjectAuditRecorderInterface. This port does not repeat them.
 *
 * The port is the union of three roles: recording an event, reading the trail, and stamping the
 * rows an import causes with its job id. Callers depend on this port or on the thinnest role
 * that covers their use.
 */
interface AuditRecorderInterface extends
	AuditEventRecorderInterface, AuditTrailPagesInterface, ImportJobAuditStampInterface
{
}//end interface
