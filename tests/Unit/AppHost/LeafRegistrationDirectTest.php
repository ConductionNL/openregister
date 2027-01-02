<?php

/**
 * Direct tests for the LeafRegistration methods no test called on their own.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\LeafRegistration;
use PHPUnit\Framework\TestCase;

/**
 * What each registration method puts into the leaf app's registration context, under which names.
 */
class LeafRegistrationDirectTest extends TestCase
{
    private const NS = 'OCA\\PetStoreFixture';

    /**
     * The four generic controllers are aliased into a leaf that defines none of them, the store controller last.
     *
     * @return void
     */
    public function testRegisterControllersAliasesTheGenericControllers(): void
    {
        $context = $this->register('registerControllers', self::NS.'\\Controller');

        self::assertSame(
            [
                self::NS.'\\Controller\\DashboardController',
                self::NS.'\\Controller\\PreferencesController',
                self::NS.'\\Controller\\SettingsController',
                self::NS.'\\Controller\\StoreController',
            ],
            $context->services
        );
    }//end testRegisterControllersAliasesTheGenericControllers()

    /**
     * A controller the leaf defines itself is left alone.
     *
     * @return void
     */
    public function testRegisterControllersKeepsTheLeafsOwnControllers(): void
    {
        // A leaf namespace that defines its own Preferences and Settings controllers, independent of test order.
        $leaf = 'OCA\\PetStoreOwnControllersFixture\\Controller';
        foreach (['PreferencesController', 'SettingsController'] as $own) {
            if (class_exists($leaf.'\\'.$own) === false) {
                class_alias(\stdClass::class, $leaf.'\\'.$own);
            }
        }

        $context = $this->register('registerControllers', $leaf);

        self::assertSame([$leaf.'\\DashboardController', $leaf.'\\StoreController'], $context->services);
    }//end testRegisterControllersKeepsTheLeafsOwnControllers()

    /**
     * Health and metrics controllers are aliased for observability.
     *
     * @return void
     */
    public function testRegisterObservabilityControllers(): void
    {
        self::assertSame(
            [self::NS.'\\Controller\\HealthController', self::NS.'\\Controller\\MetricsController'],
            $this->register('registerObservabilityControllers', self::NS.'\\Controller')->services
        );
    }//end testRegisterObservabilityControllers()

    /**
     * The store controller alias trims a trailing namespace separator.
     *
     * @return void
     */
    public function testAliasStoreControllerTrimsTheNamespace(): void
    {
        self::assertSame(
            [self::NS.'\\Controller\\StoreController'],
            $this->register('aliasStoreController', self::NS.'\\Controller\\')->services
        );
    }//end testAliasStoreControllerTrimsTheNamespace()

    /**
     * Services are registered in their contract order, each shared factory under both names.
     *
     * @return void
     */
    public function testRegisterServicesOrderAndSharedFactories(): void
    {
        $context = $this->register('registerServices', self::NS.'\\Service');

        self::assertSame(
            [
                'OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsService',
                self::NS.'\\Service\\SettingsService',
                'OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsServiceInterface',
                'OCA\\OpenRegister\\AppHost\\Service\\GenericActionAuthService',
                self::NS.'\\Service\\ActionAuthService',
                'OCA\\OpenRegister\\AppHost\\Service\\GenericSettingsService',
                'OCA\\OpenRegister\\AppHost\\Service\\RegisterConfigResolver',
                self::NS.'\\Service\\RegisterConfigResolver',
            ],
            $context->services
        );
        self::assertSame(
            $context->factories['OCA\\OpenRegister\\AppHost\\Service\\GenericActionAuthService'],
            $context->factories[self::NS.'\\Service\\ActionAuthService']
        );
        self::assertSame(
            $context->factories['OCA\\OpenRegister\\AppHost\\Service\\RegisterConfigResolver'],
            $context->factories[self::NS.'\\Service\\RegisterConfigResolver']
        );
        self::assertNotSame(
            $context->factories['OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsService'],
            $context->factories['OCA\\OpenRegister\\AppHost\\Service\\GenericSettingsService']
        );
    }//end testRegisterServicesOrderAndSharedFactories()

    /**
     * Both repair steps are registered in the leaf's repair namespace.
     *
     * @return void
     */
    public function testRegisterRepairSteps(): void
    {
        self::assertSame(
            [self::NS.'\\Repair\\InitializeSettings', self::NS.'\\Repair\\InitializeActions'],
            $this->register('registerRepairSteps', self::NS.'\\Repair')->services
        );
    }//end testRegisterRepairSteps()

    /**
     * The admin form and the settings section are registered under the leaf's names.
     *
     * @return void
     */
    public function testRegisterAdminFormAndSettingsSection(): void
    {
        $section = ['id' => 'petstore', 'name' => 'Pet store', 'icon' => 'app.svg', 'priority' => 10, 'adminPriority' => 5];

        self::assertSame([self::NS.'\\Settings\\AdminSettings'], $this->register('registerAdminForm', self::NS.'\\Settings', $section)->services);
        self::assertSame(
            [self::NS.'\\Sections\\SettingsSection'],
            $this->register('registerSettingsSection', self::NS.'\\Sections', $section)->services
        );
    }//end testRegisterAdminFormAndSettingsSection()

    /**
     * The deep-link listener is registered under both names and listens to the deep-link event.
     *
     * @return void
     */
    public function testRegisterDeepLinkListener(): void
    {
        $context = $this->register('registerDeepLinkListener', self::NS.'\\Listener');

        self::assertSame(
            ['OCA\\OpenRegister\\AppHost\\Listener\\GenericDeepLinkRegistrationListener', self::NS.'\\Listener\\DeepLinkRegistrationListener'],
            $context->services
        );
        self::assertSame(
            $context->factories['OCA\\OpenRegister\\AppHost\\Listener\\GenericDeepLinkRegistrationListener'],
            $context->factories[self::NS.'\\Listener\\DeepLinkRegistrationListener']
        );
        self::assertSame(
            [['event' => 'OCA\\OpenRegister\\Event\\DeepLinkRegistrationEvent', 'listener' => self::NS.'\\Listener\\DeepLinkRegistrationListener']],
            $context->listeners
        );
    }//end testRegisterDeepLinkListener()

    /**
     * Call one registration method on a fresh recording context.
     *
     * @param string $method Method name.
     * @param mixed  ...$args Its arguments.
     *
     * @return RecordingRegistrationContext
     */
    private function register(string $method, mixed ...$args): RecordingRegistrationContext
    {
        $context = new RecordingRegistrationContext();
        (new LeafRegistration(context: $context, appId: 'petstore'))->$method(...$args);

        return $context;
    }//end register()
}//end class
