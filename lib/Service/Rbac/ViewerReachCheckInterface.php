<?php

/**
 * ViewerReachCheckInterface: who may read, share and be alerted on a view.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;

/**
 * The caller's reach over a saved view, and the checks the view endpoints and alert listeners run with it.
 *
 * Its methods are declared on ViewerReachInterface; this name stays for the Rbac binding.
 *
 * Bound to ViewerReachResolver in ContractBindings.
 */
interface ViewerReachCheckInterface extends ViewerReachInterface {
}//end interface
