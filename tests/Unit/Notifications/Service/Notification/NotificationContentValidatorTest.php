<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The action and message checks of a declared notification, directly
 * (before only the url-href refusal was reached, through the schema mapper).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Service\Notification\NotificationContentValidator;
use PHPUnit\Framework\TestCase;

class NotificationContentValidatorTest extends TestCase
{
    /**
     * The validator under test.
     *
     * @var NotificationContentValidator
     */
    private NotificationContentValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new NotificationContentValidator();
    }

    /**
     * @param array<int, array{code: string, message: string}> $errors The errors a check returned.
     *
     * @return list<string>
     */
    private static function codes(array $errors): array
    {
        return array_column($errors, 'code');
    }

    public function testTwoWellFormedActionsPass(): void
    {
        $actions = [
            ['label' => ['nl' => 'Openen'], 'primary' => true, 'target' => ['kind' => 'object-detail']],
            ['label' => ['en' => 'Claim', 'nl' => ''], 'target' => ['kind' => 'task-verb', 'verb' => 'claim']],
        ];

        self::assertSame([], $this->validator->validateActions($actions, 'assigned'));
        $site = ['label' => ['nl' => 'Site'], 'target' => ['kind' => 'url', 'href' => 'https://example.org/x']];
        self::assertSame([], $this->validator->validateActions([$site], 'n'));
        self::assertSame([], $this->validator->validateActions([], 'n'));
    }

    public function testActionsMustBeAnArray(): void
    {
        $errors = $this->validator->validateActions('open', 'assigned');

        self::assertSame(['notification-action-bad-target'], self::codes($errors));
        self::assertSame('Notification "assigned" actions must be an array.', $errors[0]['message']);
    }

    public function testMoreThanTwoActionsIsRefusedAndEachIsStillChecked(): void
    {
        $ok      = ['label' => ['nl' => 'Ok'], 'target' => ['kind' => 'route']];
        $errors  = $this->validator->validateActions([$ok, $ok, 'x'], 'n');

        self::assertSame(['notification-too-many-actions', 'notification-action-bad-target'], self::codes($errors));
        self::assertStringContainsString('declares 3 actions', $errors[0]['message']);
        self::assertSame('Notification "n" action[2] must be an object.', $errors[1]['message']);
    }

    public function testLabelPrimaryAndTargetFaultsAreAllReported(): void
    {
        $errors = $this->validator->validateActions(
            [['label' => ['nl' => '', 'en' => 3], 'primary' => 'yes', 'target' => ['kind' => 'popup']]],
            'n'
        );

        self::assertSame(
            ['notification-action-bad-label', 'notification-action-bad-target', 'notification-action-bad-target'],
            self::codes($errors)
        );
        self::assertStringContainsString('primary must be a boolean', $errors[1]['message']);
        self::assertStringContainsString('target.kind "popup" is not in [object-detail, route, url, task-verb]', $errors[2]['message']);
    }

    public function testAMissingTargetReadsAsAnEmptyKind(): void
    {
        $errors = $this->validator->validateActions([['label' => ['nl' => 'Ok']]], 'n');

        self::assertStringContainsString('target.kind ""', $errors[0]['message']);
    }

    public function testATaskVerbTargetNeedsALifecycleVerb(): void
    {
        $errors = $this->validator->validateActions([['label' => ['nl' => 'Ok'], 'target' => ['kind' => 'task-verb', 'verb' => 'delete']]], 'n');

        self::assertSame(['notification-action-bad-target'], self::codes($errors));
        self::assertStringContainsString('target.verb "delete" is not a task lifecycle verb', $errors[0]['message']);
    }

    public function testAUrlTargetNeedsAnAbsoluteWebOrMailLink(): void
    {
        foreach (['', '/relative', 'javascript:alert(1)', 'ftp://example.org/f'] as $href) {
            $errors = $this->validator->validateActions([['label' => ['nl' => 'Ok'], 'target' => ['kind' => 'url', 'href' => $href]]], 'n');
            self::assertSame([NotificationContentValidator::BAD_HREF], self::codes($errors), $href);
        }

        $mail = ['label' => ['nl' => 'Ok'], 'target' => ['kind' => 'url', 'href' => 'mailto:info@example.org']];
        self::assertSame([], $this->validator->validateActions([$mail], 'n'));
    }

    public function testAnObjectDetailSectionIsASectionId(): void
    {
        foreach (['pub-tables', 'tables', 'section-2'] as $section) {
            $action = ['label' => ['nl' => 'Ok'], 'target' => ['kind' => 'object-detail', 'section' => $section]];
            self::assertSame([], $this->validator->validateActions([$action], 'n'), $section);
        }

        foreach (['', 'Pub Tables', '-tables', 'tables#x', 'a?b=c', "tables\n", 7, null] as $section) {
            $action = ['label' => ['nl' => 'Ok'], 'target' => ['kind' => 'object-detail', 'section' => $section]];
            $errors = $this->validator->validateActions([$action], 'n');
            self::assertSame(['notification-action-bad-target'], self::codes($errors), var_export($section, true));
            self::assertStringContainsString('target.section must be a section id', $errors[0]['message']);
        }

        $plain = ['label' => ['nl' => 'Ok'], 'target' => ['kind' => 'object-detail']];
        self::assertSame([], $this->validator->validateActions([$plain], 'n'));
    }

    public function testAMessageIsANonEmptyStringOrALocaleMap(): void
    {
        self::assertSame([], $this->validator->validateMessage('Nieuwe taak', 'n'));
        self::assertSame([], $this->validator->validateMessage(['nl' => 'Nieuw', 'en' => 'New', 'defaultLocale' => 'nl'], 'n'));
        self::assertSame(['notification-bad-message'], self::codes($this->validator->validateMessage('', 'n')));
        self::assertSame(['notification-bad-message'], self::codes($this->validator->validateMessage(42, 'n')));
    }

    public function testALocaleMapNeedsALocaleWithText(): void
    {
        $errors = $this->validator->validateMessage(['defaultLocale' => 'nl'], 'n');

        self::assertSame(['notification-bad-message', 'notification-bad-message'], self::codes($errors));
        self::assertStringContainsString('must declare at least one locale', $errors[0]['message']);
        self::assertStringContainsString('defaultLocale "nl" is not declared', $errors[1]['message']);

        $errors = $this->validator->validateMessage(['nl' => '', 'en' => ['x']], 'n');
        self::assertCount(2, $errors);
        self::assertStringContainsString('locale "en"', $errors[1]['message']);
    }

    public function testUndeclaredDefaultLocaleNamesWhatIsWrong(): void
    {
        self::assertNull($this->validator->undeclaredDefaultLocale(['nl' => 'x']));
        self::assertNull($this->validator->undeclaredDefaultLocale(['nl' => 'x', 'defaultLocale' => 'nl']));
        self::assertSame('de', $this->validator->undeclaredDefaultLocale(['nl' => 'x', 'defaultLocale' => 'de']));
        self::assertSame('1', $this->validator->undeclaredDefaultLocale(['nl' => 'x', 'defaultLocale' => true]));
        self::assertSame('array', $this->validator->undeclaredDefaultLocale(['nl' => 'x', 'defaultLocale' => ['nl']]));
    }
}
