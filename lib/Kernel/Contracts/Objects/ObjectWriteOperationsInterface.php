<?php

/**
 * ObjectWriteOperationsInterface: Every write role of the object operations together.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Objects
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

namespace OCA\OpenRegister\Kernel\Contracts\Objects;

/**
 * Every write role of the object operations together.
 *
 * A caller that needs one role types against that role, not against this union.
 */
interface ObjectWriteOperationsInterface extends
	ExecutionContextInterface, ContextSetterInterface, ObjectWriterInterface, ObjectPatchDeleteInterface,
	BulkObjectsInterface, ObjectLockingInterface, ObjectValidationInterface
{
}//end interface
