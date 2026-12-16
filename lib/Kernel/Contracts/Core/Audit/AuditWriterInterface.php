<?php

/**
 * AuditWriterInterface: Every write role of the audit trail mapper together.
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

/**
 * Every write role of the audit trail mapper together.
 *
 * A caller that needs one role types against that role, not against this union.
 */
interface AuditWriterInterface extends
	ChangeWriterInterface, ContextEntryWriterInterface, ReadRecorderInterface, RowStoreInterface,
	EventRecorderInterface, SlugBackfillAuditInterface, RefusalRecorderInterface
{
}//end interface
