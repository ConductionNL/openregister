<?php

/**
 * RegisterDocumentLoaderInterface: reading an app's register document with its register.d fragments.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost\Service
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

namespace OCA\OpenRegister\AppHost\Service;

use OCA\OpenRegister\Kernel\Contracts\Integrations\RegisterDocumentsInterface;

/**
 * RegisterDocumentLoader as the app host's own callers type it.
 * Bound to RegisterDocumentLoader in AppHostWiring, so it resolves to the same shared instance.
 * The one method lives on the Kernel port RegisterDocumentsInterface, which callers
 * outside the app host type instead.
 */
interface RegisterDocumentLoaderInterface extends RegisterDocumentsInterface {
}//end interface
