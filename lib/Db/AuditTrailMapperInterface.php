<?php

/**
 * AuditTrailMapperInterface: the public surface of AuditTrailMapper, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditHistoryInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRowInsertInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditTrailResaveInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ToolCallAuditInterface;

/**
 * Every public method of AuditTrailMapper. Callers depend on this interface, not on the class,
 * or better on the thinnest role below that covers their use.
 *
 * It extends the Core ports through which Core records an action on one object and reads the
 * audit history, and the read and write roles in Kernel\Contracts\Core\Audit, so the mapper
 * bound to this interface answers all of them. Its constants live on those roles and resolve here too.
 */
interface AuditTrailMapperInterface extends
	ObjectAuditRecorderInterface, AuditHistoryInterface, ToolCallAuditInterface, AuditRowInsertInterface,
	RetainedAuditRowInterface, AuditTrailResaveInterface, AuditReaderInterface, AuditWriterInterface
{
}//end interface
