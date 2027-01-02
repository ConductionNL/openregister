<?php

/**
 * Picker fixture application
 *
 * A test-only app for the app-picker Newman collection: it asks OpenRegister
 * for its deep links from src/manifest.json and declares no PHP of its own.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category AppInfo
 * @package  OCA\OrPickerFixture\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OrPickerFixture\AppInfo;

use OCA\OpenRegister\AppHost\LeafRegistration;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers OpenRegister's manifest-driven deep-link listener for this app.
 */
class Application extends App implements IBootstrap
{

    public const APP_ID = 'orpickerfixture';

    /**
     * Constructor.
     */
    public function __construct()
    {
        parent::__construct(appName: self::APP_ID);
    }//end __construct()

    /**
     * Register the deep-link listener, so a search hit links into this app.
     *
     * @param IRegistrationContext $context The registration context.
     *
     * @return void
     */
    public function register(IRegistrationContext $context): void
    {
        if (class_exists(LeafRegistration::class) === false) {
            return;
        }

        $leaf = new LeafRegistration(context: $context, appId: self::APP_ID);
        $leaf->registerDeepLinkListener(listenerNs: 'OCA\\OrPickerFixture\\Listener');
    }//end register()

    /**
     * Nothing to boot.
     *
     * @param IBootContext $context The boot context.
     *
     * @return void
     */
    public function boot(IBootContext $context): void
    {
    }//end boot()
}//end class
