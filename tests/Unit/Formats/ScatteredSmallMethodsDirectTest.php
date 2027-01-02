<?php

/**
 * Direct tests for scattered small public methods no test called: ExtendedFieldTypeValidator's two delegations,
 * LastAdministratorGuard::holders, ContextChatRegistrar::registerListeners and ActionEvaluatedEvent::getSchema.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Formats
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Formats;

use OCA\OpenRegister\ContextChat\ContentProviderRegistrationListener;
use OCA\OpenRegister\ContextChat\ContextChatRegistrar;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ActionEvaluatedEvent;
use OCA\OpenRegister\Event\EvaluatedSchemaAction;
use OCA\OpenRegister\Formats\ExtendedFieldTypeValidator;
use OCA\OpenRegister\Formats\FormattedProperty;
use OCA\OpenRegister\Kernel\Contracts\LastAdministratorGuard;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * Five small public methods in four directories.
 */
class ScatteredSmallMethodsDirectTest extends TestCase
{
    /**
     * The calendar-range check answers null for a valid range and names the property in a refusal.
     *
     * @return void
     */
    public function testValidateCalendarRange(): void
    {
        $validator = (new \ReflectionClass(ExtendedFieldTypeValidator::class))->newInstanceWithoutConstructor();
        $property  = new FormattedProperty(name: 'periode', format: 'date');

        self::assertNull($validator->validateCalendarRange(['start' => '2026-12-01', 'end' => '2026-12-06'], $property));
        self::assertSame(
            "Property 'periode': calendar-range 'end' (2026-11-01) must be >= 'start' (2026-12-01)",
            $validator->validateCalendarRange(['start' => '2026-12-01', 'end' => '2026-11-01'], $property)
        );
        self::assertSame(
            "Property 'periode': calendar-range is missing 'end'",
            $validator->validateCalendarRange(['start' => '2026-12-01'], $property)
        );
    }//end testValidateCalendarRange()

    /**
     * The image-url check answers null for a valid URL and names the property in a refusal.
     *
     * @return void
     */
    public function testValidateImageUrl(): void
    {
        $validator = (new \ReflectionClass(ExtendedFieldTypeValidator::class))->newInstanceWithoutConstructor();

        self::assertNull($validator->validateImageUrl('https://example.test/logo.png', 'logo'));
        self::assertSame("Property 'logo': 'not a url' is not a valid URL", $validator->validateImageUrl('not a url', 'logo'));
        self::assertSame(
            "Property 'logo': image-url must be a URL or an object with a 'url'",
            $validator->validateImageUrl(['a', 'b'], 'logo')
        );
    }//end testValidateImageUrl()

    /**
     * Holders are the non-blank group names of a rule, written plainly or as {group: ...}.
     *
     * @return void
     */
    public function testLastAdministratorHolders(): void
    {
        self::assertSame(
            ['admin', 'beheer', 'zaak-team'],
            LastAdministratorGuard::holders(['admin', ['group' => 'beheer'], ' ', ['group' => ''], ['user' => 'x'], 5, 'zaak-team'])
        );
        self::assertSame([], LastAdministratorGuard::holders('admin'));
        self::assertSame([], LastAdministratorGuard::holders(null));
    }//end testLastAdministratorHolders()

    /**
     * The registrar listens for Context Chat's provider registration with OpenRegister's listener.
     *
     * @return void
     */
    public function testContextChatRegistrarRegistersTheListener(): void
    {
        $context = new RecordingRegistrationContext();
        ContextChatRegistrar::registerListeners($context);

        self::assertSame(
            [['event' => 'OCP\\ContextChat\\Events\\ContentProviderRegisterEvent', 'listener' => ContentProviderRegistrationListener::class]],
            $context->listeners
        );
    }//end testContextChatRegistrarRegistersTheListener()

    /**
     * The evaluated-action event hands back the schema it was raised for.
     *
     * @return void
     */
    public function testActionEvaluatedEventSchema(): void
    {
        $schema = new Schema();
        $event  = new ActionEvaluatedEvent(asked: new EvaluatedSchemaAction(schema: $schema, action: 'read', userId: 'sanne'), granted: true);

        self::assertSame($schema, $event->getSchema());
    }//end testActionEvaluatedEventSchema()
}//end class
