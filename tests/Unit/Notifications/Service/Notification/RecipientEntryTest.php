<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One recipient of a declared notification while it is validated, directly:
 * reading its keys and naming it in an error.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Service\Notification\NotificationRuleContext;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationSchemaFacts;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientEntry;
use PHPUnit\Framework\TestCase;

class RecipientEntryTest extends TestCase
{
    private function rule(): NotificationRuleContext
    {
        return new NotificationRuleContext('zaak-toegewezen', ['recipients' => []], new NotificationSchemaFacts([]));
    }

    public function testItKeepsRuleIndexAndRecipient(): void
    {
        $rule  = $this->rule();
        $entry = new RecipientEntry($rule, 2, ['type' => 'user', 'id' => 'ines']);

        self::assertSame($rule, $entry->rule);
        self::assertSame(2, $entry->index);
        self::assertSame(['type' => 'user', 'id' => 'ines'], $entry->recipient);
    }

    public function testValueReadsAKeyOfAnArrayRecipient(): void
    {
        $entry = new RecipientEntry($this->rule(), 0, ['type' => 'group', 'id' => null]);

        self::assertSame('group', $entry->value('type'));
        self::assertNull($entry->value('id'));
        self::assertNull($entry->value('missing'));
    }

    public function testANonArrayRecipientHasNoValues(): void
    {
        self::assertNull((new RecipientEntry($this->rule(), 0, 'ines'))->value('type'));
        self::assertNull((new RecipientEntry($this->rule(), 0, null))->value('type'));
    }

    public function testAnErrorNamesTheRuleAndTheRecipientPosition(): void
    {
        $error = (new RecipientEntry($this->rule(), 3, []))->error('recipient-type', 'has no type.');

        self::assertSame(
            ['code' => 'recipient-type', 'message' => 'Notification "zaak-toegewezen" recipient[3] has no type.'],
            $error
        );
    }
}
