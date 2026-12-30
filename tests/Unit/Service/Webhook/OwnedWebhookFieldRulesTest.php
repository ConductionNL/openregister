<?php

/**
 * The field rules of an owned webhook that need no lookup (webhooks-for-owners, D-4).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Webhook;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Service\Webhook\OwnedWebhookFieldRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The event list and configuration checks, and the refusal shape.
 *
 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
 */
#[CoversClass(OwnedWebhookFieldRules::class)]
final class OwnedWebhookFieldRulesTest extends TestCase
{

    /**
     * The rules under test.
     *
     * @var OwnedWebhookFieldRules
     */
    private OwnedWebhookFieldRules $rules;

    /**
     * Build the rules.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->rules = new OwnedWebhookFieldRules();
    }//end setUp()

    /**
     * The object events, as a list or as a JSON string, are accepted.
     *
     * @return void
     */
    public function testTheObjectEventsAreAcceptedAsAListOrAsJson(): void
    {
        $events = [ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class];

        self::assertNull($this->rules->eventsRefusal(events: $events));
        self::assertNull($this->rules->eventsRefusal(events: json_encode([ObjectUpdatedEvent::class])));
    }//end testTheObjectEventsAreAcceptedAsAListOrAsJson()

    /**
     * Event lists an owner may not have.
     *
     * @return array<string, array{mixed, string}>
     */
    public static function badEvents(): array
    {
        return [
            'missing'           => [null, 'must name one or more'],
            'empty list'        => [[], 'must name one or more'],
            'empty json list'   => ['[]', 'must name one or more'],
            'not a list'        => ['created', 'must name one or more'],
            'other event'       => [[ObjectCreatedEvent::class, SchemaCreatedEvent::class], 'may only subscribe'],
            'not a string'      => [[ObjectCreatedEvent::class, 42], 'may only subscribe'],
        ];
    }//end badEvents()

    /**
     * Every bad event list is refused on the `events` field with its reason.
     *
     * @param mixed  $events The `events` field.
     * @param string $reason A part of the expected message.
     *
     * @return void
     */
    #[DataProvider('badEvents')]
    public function testABadEventListIsRefusedOnTheEventsField(mixed $events, string $reason): void
    {
        $refusal = $this->rules->eventsRefusal(events: $events);

        self::assertNotNull($refusal);
        self::assertSame('events', $refusal['field']);
        self::assertStringStartsWith('events: ', $refusal['message']);
        self::assertStringContainsString($reason, $refusal['message']);
    }//end testABadEventListIsRefusedOnTheEventsField()

    /**
     * No configuration, an empty one, or one with the administrator keys off, is accepted.
     *
     * @return void
     */
    public function testAConfigurationWithoutAdministratorKeysIsAccepted(): void
    {
        self::assertNull($this->rules->configurationRefusal(configuration: null));
        self::assertNull($this->rules->configurationRefusal(configuration: ''));
        self::assertNull($this->rules->configurationRefusal(configuration: ['timeout' => 5]));
        self::assertNull(
            $this->rules->configurationRefusal(configuration: ['interceptRequests' => false, 'allowPrivateTargets' => null])
        );
        self::assertNull($this->rules->configurationRefusal(configuration: '{"timeout":5}'));
    }//end testAConfigurationWithoutAdministratorKeysIsAccepted()

    /**
     * Each administrator-only key is refused on its own field, also inside a JSON string.
     *
     * @return void
     */
    public function testAnAdministratorKeyIsRefusedOnItsOwnField(): void
    {
        $intercept = $this->rules->configurationRefusal(configuration: ['interceptRequests' => true]);
        $private   = $this->rules->configurationRefusal(configuration: '{"allowPrivateTargets":1}');

        self::assertSame(
            ['field' => 'configuration.interceptRequests', 'message' => 'configuration.interceptRequests: an owned webhook may not set interceptRequests'],
            $intercept
        );
        self::assertSame('configuration.allowPrivateTargets', $private['field'] ?? null);
    }//end testAnAdministratorKeyIsRefusedOnItsOwnField()

    /**
     * A configuration that is no object is refused.
     *
     * @return void
     */
    public function testAConfigurationThatIsNoObjectIsRefused(): void
    {
        self::assertSame(
            ['field' => 'configuration', 'message' => 'configuration: configuration must be an object'],
            $this->rules->configurationRefusal(configuration: 'not json')
        );
        self::assertSame('configuration', $this->rules->configurationRefusal(configuration: 7)['field'] ?? null);
    }//end testAConfigurationThatIsNoObjectIsRefused()

    /**
     * Only a JSON string that decodes to an array is decoded.
     *
     * @return void
     */
    public function testOnlyAJsonArrayIsDecoded(): void
    {
        self::assertSame(['a' => 1], $this->rules->decoded(value: '{"a":1}'));
        self::assertSame('"plain"', $this->rules->decoded(value: '"plain"'));
        self::assertSame('', $this->rules->decoded(value: ''));
        self::assertSame(3, $this->rules->decoded(value: 3));
    }//end testOnlyAJsonArrayIsDecoded()

    /**
     * A refusal names its field and starts its message with it.
     *
     * @return void
     */
    public function testARefusalNamesItsField(): void
    {
        self::assertSame(
            ['field' => 'owner', 'message' => 'owner: too many'],
            $this->rules->refusal(field: 'owner', message: 'too many')
        );
    }//end testARefusalNamesItsField()
}//end class
