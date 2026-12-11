<?php

/**
 * Direct tests for Notifications entity serialisers, the opt-out exemption and the referrers recipient validator.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications;

use DateTime;
use OCA\OpenRegister\Notifications\Db\PushSubscription;
use OCA\OpenRegister\Notifications\Db\ScheduledReport;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRuleContext;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationSchemaFacts;
use OCA\OpenRegister\Notifications\Service\Notification\OptOutAuthority;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientEntry;
use OCA\OpenRegister\Notifications\Service\Notification\ReferrersRecipientValidator;
use PHPUnit\Framework\TestCase;

/**
 * PushSubscription::jsonSerialize, ScheduledReport::getFiltersArray/jsonSerialize, OptOutAuthority::isExempt and
 * ReferrersRecipientValidator::errors.
 */
class NotificationsEntitiesAndValidatorDirectTest extends TestCase
{
    /**
     * A push subscription serialises without its keys.
     *
     * @return void
     */
    public function testPushSubscriptionSerialisesWithoutSecrets(): void
    {
        $sub = new PushSubscription();
        $sub->setId(5);
        $sub->setUserId('sanne');
        $sub->setEndpoint('https://push.test/abc');
        $sub->setP256dh('key');
        $sub->setAuth('secret');
        $sub->setUserAgent('Firefox');
        $sub->setCreatedAt(new DateTime('2026-12-06T10:00:00+00:00'));

        self::assertSame(
            [
                'id' => 5,
                'endpoint' => 'https://push.test/abc',
                'userAgent' => 'Firefox',
                'createdAt' => '2026-12-06T10:00:00+00:00',
            ],
            $sub->jsonSerialize()
        );
        self::assertNull((new PushSubscription())->jsonSerialize()['createdAt']);
    }//end testPushSubscriptionSerialisesWithoutSecrets()

    /**
     * Filters decode to an array; empty, missing or non-array JSON gives none.
     *
     * @return void
     */
    public function testScheduledReportFiltersArray(): void
    {
        $report = new ScheduledReport();
        self::assertSame([], $report->getFiltersArray());

        $report->setFilters('');
        self::assertSame([], $report->getFiltersArray());

        $report->setFilters('"text"');
        self::assertSame([], $report->getFiltersArray());

        $report->setFilters('{"status":"open","year":2026}');
        self::assertSame(['status' => 'open', 'year' => 2026], $report->getFiltersArray());
    }//end testScheduledReportFiltersArray()

    /**
     * The serialised report decodes its JSON columns and fills the defaults.
     *
     * @return void
     */
    public function testScheduledReportSerialises(): void
    {
        $report = new ScheduledReport();
        $report->setId(9);
        $report->setOwner('admin');
        $report->setName('Weekoverzicht');
        $report->setRegisterId(1);
        $report->setSchemaId(2);
        $report->setFilters('{"status":"open"}');
        $report->setFormat('csv');
        $report->setScheduleType('weekly');
        $report->setScheduleHour(7);
        $report->setScheduleDayOfWeek(1);
        $report->setRecipients('["a@example.test", 3, "b@example.test"]');
        $report->setOptions('{"columns":["title"]}');
        $report->setEnabled(true);
        $report->setLastRunAt(new DateTime('2026-12-01T07:00:00+00:00'));

        $json = $report->jsonSerialize();

        self::assertSame(9, $json['id']);
        self::assertSame('admin', $json['owner']);
        self::assertSame('Weekoverzicht', $json['name']);
        self::assertSame(1, $json['registerId']);
        self::assertSame(2, $json['schemaId']);
        self::assertSame(['status' => 'open'], $json['filters']);
        self::assertSame('csv', $json['format']);
        self::assertSame('weekly', $json['scheduleType']);
        self::assertSame(7, $json['scheduleHour']);
        self::assertSame(1, $json['scheduleDayOfWeek']);
        self::assertNull($json['scheduleDayOfMonth']);
        self::assertSame('files', $json['deliveryMode']);
        self::assertSame(['a@example.test', 'b@example.test'], $json['recipients']);
        self::assertSame('export', $json['kind']);
        self::assertSame(['columns' => ['title']], $json['options']);
        self::assertTrue($json['enabled']);
        self::assertSame('2026-12-01T07:00:00+00:00', $json['lastRunAt']);
        self::assertNull($json['createdAt']);
        self::assertNull($json['updatedAt']);

        $report->setDeliveryMode('mail');
        $report->setKind('digest');
        self::assertSame('mail', $report->jsonSerialize()['deliveryMode']);
        self::assertSame('digest', $report->jsonSerialize()['kind']);
    }//end testScheduledReportSerialises()

    /**
     * Statutory categories are exempt from the opt-out check, after normalising.
     *
     * @return void
     */
    public function testOptOutExemptCategories(): void
    {
        self::assertTrue(OptOutAuthority::isExempt('besluit'));
        self::assertTrue(OptOutAuthority::isExempt(' Security '));
        self::assertTrue(OptOutAuthority::isExempt('account'));
        self::assertFalse(OptOutAuthority::isExempt('marketing'));
        self::assertFalse(OptOutAuthority::isExempt('reminder'));
        self::assertFalse(OptOutAuthority::isExempt('unknown'));
    }//end testOptOutExemptCategories()

    /**
     * A complete referrers block passes and hands each nested recipient to the nested validator.
     *
     * @return void
     */
    public function testReferrersValidatorAcceptsCompleteBlock(): void
    {
        $seen   = [];
        $nested = static function (RecipientEntry $entry) use (&$seen): array {
            $seen[] = [$entry->index, $entry->recipient];
            return [];
        };

        $errors = (new ReferrersRecipientValidator())->errors(
            $this->entry(
                [
                    'kind' => 'referrers',
                    'register' => 'zaken',
                    'schema' => 'zaak',
                    'property' => 'melding',
                    'of' => 'melder',
                    'recipients' => [['kind' => 'owner']],
                ]
            ),
            $nested
        );

        self::assertSame([], $errors);
        self::assertSame([[0, ['kind' => 'owner']]], $seen);
    }//end testReferrersValidatorAcceptsCompleteBlock()

    /**
     * Missing fields, an undeclared 'of', a nested referrers block and nested errors are all reported.
     *
     * @return void
     */
    public function testReferrersValidatorReportsEveryProblem(): void
    {
        $nested = static fn (RecipientEntry $entry): array => [['code' => 'nested', 'message' => (string)$entry->index]];

        $errors = (new ReferrersRecipientValidator())->errors(
            $this->entry(
                [
                    'kind' => 'referrers',
                    'register' => ' ',
                    'schema' => 'zaak',
                    'of' => 'nope',
                    'recipients' => [['kind' => 'referrers'], ['kind' => 'owner']],
                ]
            ),
            $nested
        );

        self::assertSame(
            [
                'notification-recipient-referrers-missing',
                'notification-recipient-referrers-missing',
                'notification-recipient-referrers-bad-of',
                'notification-recipient-referrers-nested',
                'nested',
            ],
            array_column($errors, 'code')
        );
        self::assertStringContainsString('non-empty register', $errors[0]['message']);
        self::assertStringContainsString('non-empty property', $errors[1]['message']);
        self::assertStringContainsString('of "nope"', $errors[2]['message']);
        self::assertStringContainsString('Notification "assigned" recipient[2]', $errors[0]['message']);
        self::assertStringContainsString('recipients[0]', $errors[3]['message']);
        self::assertSame('1', $errors[4]['message']);
    }//end testReferrersValidatorReportsEveryProblem()

    /**
     * An empty recipients list is refused; a non-scalar 'of' names nothing.
     *
     * @return void
     */
    public function testReferrersValidatorRefusesEmptyRecipients(): void
    {
        $nested = static fn (RecipientEntry $entry): array => [];

        $errors = (new ReferrersRecipientValidator())->errors(
            $this->entry(['register' => 'zaken', 'schema' => 'zaak', 'property' => 'melding', 'of' => ['x'], 'recipients' => []]),
            $nested
        );

        self::assertSame(
            ['notification-recipient-referrers-bad-of', 'notification-recipient-referrers-no-recipients'],
            array_column($errors, 'code')
        );
        self::assertStringContainsString('of "" is not declared', $errors[0]['message']);
    }//end testReferrersValidatorRefusesEmptyRecipients()

    /**
     * A recipient entry on a rule whose schema declares 'melder'.
     *
     * @param array<string, mixed> $recipient The recipient block.
     *
     * @return RecipientEntry
     */
    private function entry(array $recipient): RecipientEntry
    {
        $rule = new NotificationRuleContext(
            name: 'assigned',
            spec: [],
            schema: new NotificationSchemaFacts(['properties' => ['melder' => ['type' => 'string']]])
        );

        return new RecipientEntry(rule: $rule, index: 2, recipient: $recipient);
    }//end entry()
}//end class
