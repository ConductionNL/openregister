<?php

/**
 * Tail test for AnnotationNotifier: an empty catalogue translation falls back to the English label.
 *
 * A declared action that has only an English label is looked up in the
 * recipient's catalogue; when the catalogue answers an empty string the
 * English label is shown instead of a blank button.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Notification;

use OCA\OpenRegister\Notification\AnnotationNotifier;
use OCA\OpenRegister\Notifications\Service\ObjectDeepLinks;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\IAction;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(AnnotationNotifier::class)]
#[UsesClass(\OCA\OpenRegister\Notification\NotificationPrepareRun::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ObjectDeepLinks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
final class AnnotationNotifierEmptyTranslationTailTest extends TestCase {

	public function testAnEmptyTranslationFallsBackToTheEnglishLabel(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => ($text === 'Approve' ? '' : $text));
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => 'https://cloud.example.org' . $url);

		$parsed = [];
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('object_created');
		$notification->method('getSubjectParameters')->willReturn(['_actions' => [['url' => '/apps/x/approve', 'label' => ['en' => 'Approve']]]]);
		$notification->method('createAction')->willReturnCallback(
			function (): IAction {
				$state = new \ArrayObject(['parsed' => '']);
				$action = $this->createMock(IAction::class);
				$action->method('setLabel')->willReturnSelf();
				$action->method('setPrimary')->willReturnSelf();
				$action->method('setLink')->willReturnSelf();
				$action->method('setParsedLabel')->willReturnCallback(
					static function (string $label) use ($state, &$action): IAction {
						$state['parsed'] = $label;
						return $action;
					}
				);
				$action->method('getParsedLabel')->willReturnCallback(static fn (): string => $state['parsed']);
				return $action;
			}
		);
		$notification->method('addParsedAction')->willReturnCallback(
			static function (IAction $action) use (&$parsed, $notification): INotification {
				$parsed[] = $action->getParsedLabel();
				return $notification;
			}
		);

		(new AnnotationNotifier($factory, new ObjectDeepLinks($urls, null)))->prepare($notification, 'ru');

		$this->assertSame(['Approve'], $parsed);
	}
}
