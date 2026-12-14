<?php

/**
 * DefinitionWriteRightsInterface: who may write a register or schema definition.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\DefinitionManageRightsInterface;

/**
 * The methods of DefinitionWriteRights that callers use. Both are declared by the Core port
 * Kernel/Contracts/Core/DefinitionManageRightsInterface, which callers outside Core type against.
 */
interface DefinitionWriteRightsInterface extends DefinitionManageRightsInterface {
}//end interface
