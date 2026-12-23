<?php

/**
 * ObjectOperationsInterface: the object operations openregister's own code calls.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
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

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectReadOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectScopingInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectWriteOperationsInterface;

/**
 * The ObjectService methods called inside openregister. Other apps type against
 * Contract\ObjectServiceInterface, which this interface leaves unchanged.
 *
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The signatures are ObjectService's, which carries the same flags
 */
interface ObjectOperationsInterface extends
	ObjectReadOperationsInterface, ObjectWriteOperationsInterface, ObjectScopingInterface
{
}//end interface
