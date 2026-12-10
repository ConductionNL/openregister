<?php

/**
 * SchemaCacheHandlerInterface: the old name of Core's schema cache handler port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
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

namespace OCA\OpenRegister\Service\Schemas;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaCacheHandlerInterface as CoreSchemaCacheHandlerInterface;

/**
 * Kept for the callers inside Core that still use this name; every method is declared on the port.
 */
interface SchemaCacheHandlerInterface extends CoreSchemaCacheHandlerInterface {
}//end interface
