<?php

/**
 * FilesBootstrap: the entry Application calls to register the Files component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files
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

namespace OCA\OpenRegister\Files;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The one name Platform needs to register the Files component's services.
 *
 * Application calls register() once, in the place FilesRegistrar::register() had. The
 * registrations themselves stay in FilesRegistrar, which is then only named inside Files,
 * so its binding map and its imports are no longer part of what other components depend on.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class FilesBootstrap
{
    /**
     * Register the Files component's services.
     *
     * @param IRegistrationContext $context The registration context.
     *
     * @return void
     *
     * @spec exclude Container wiring; no behaviour of its own.
     */
    public static function register(IRegistrationContext $context): void
    {
        FilesRegistrar::register(context: $context);
    }//end register()
}//end class
