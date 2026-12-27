<?php

/**
 * FilesRegistrar: container registrations of the Files component.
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
 * The body and the binding map live in FilesWiring, in this component;
 * this class keeps the entry points its callers use.
 *
 * Binds the Files component's interfaces and builds its services.
 */
final class FilesRegistrar
{
    /**
     * Interface => the class behind it, as FilesWiring declares it.
     *
     * @var array<class-string, class-string>
     */
    public const BINDINGS = FilesWiring::BINDINGS;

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
        FilesWiring::register(context: $context);
    }//end register()
}//end class
