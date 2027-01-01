<?php

/**
 * DeclaredNotificationActions: the declared action buttons of a notification and its "View" fallback.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notification;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notification\DeclaredNotificationActions;
use OCA\OpenRegister\Notification\NotificationPrepareRun;
use OCA\OpenRegister\Notifications\Service\ObjectDeepLinks;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\IAction;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Notification\DeclaredNotificationActions::class)]
#[UsesClass(\OCA\OpenRegister\Notification\NotificationPrepareRun::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ObjectDeepLinks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Notification\NotificationPrepareRun::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ObjectDeepLinks::class)]
final class DeclaredNotificationActionsTest extends TestCase {

	/**
	 * What each added action was set to: label, parsed label, primary, link and method.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $added = [];

	/**
	 * A run for the given locale whose notification records the actions added to it.
	 *
	 * @param string $languageCode The recipient's locale.
	 *
	 * @return NotificationPrepareRun
	 */
	private function prepareRun(string $languageCode): NotificationPrepareRun {
		$notification = $this->createMock(INotification::class);
		$notification->method('createAction')->willReturnCallback(fn (): IAction => $this->recordingAction());
		$notification->method('addParsedAction')->willReturnSelf();

		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(static fn (string $text): string => 'nl:'.$text);

		return new NotificationPrepareRun(notification: $notification, l: $l, languageCode: $languageCode);
	}//end prepareRun()

	/**
	 * An action whose setters write into $this->added.
	 *
	 * @return IAction
	 */
	private function recordingAction(): IAction {
		$index         = count($this->added);
		$this->added[] = [];
		$action        = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnCallback(function (string $label) use ($action, $index): IAction {
			$this->added[$index]['label'] = $label;
			return $action;
		});
		$action->method('setParsedLabel')->willReturnCallback(function (string $label) use ($action, $index): IAction {
			$this->added[$index]['parsed'] = $label;
			return $action;
		});
		$action->method('setPrimary')->willReturnCallback(function (bool $primary) use ($action, $index): IAction {
			$this->added[$index]['primary'] = $primary;
			return $action;
		});
		$action->method('setLink')->willReturnCallback(function (string $link, string $method) use ($action, $index): IAction {
			$this->added[$index]['link']   = $link;
			$this->added[$index]['method'] = $method;
			return $action;
		});

		return $action;
	}//end recordingAction()

	/**
	 * The actions under test, translating English labels through a catalogue that knows "Approve".
	 *
	 * @return DeclaredNotificationActions
	 */
	private function actions(): DeclaredNotificationActions {
		$catalogue = $this->createMock(IL10N::class);
		$catalogue->method('t')->willReturnCallback(static fn (string $text): string => ($text === 'Approve') ? 'Goedkeuren' : '');
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($catalogue);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://cloud.example'.$path);

		return new DeclaredNotificationActions(factory: $factory, links: new ObjectDeepLinks(urls: $urls));
	}//end actions()

	/**
	 * Declared actions get their label, absolute link and whitelisted method; an empty link is skipped.
	 *
	 * @return void
	 */
	public function testDeclaredActionsAreRendered(): void {
		$run = $this->prepareRun(languageCode: 'nl');

		$actions = $this->actions();
		$actions->add(
			run: $run,
			actions: [
				['label' => ['nl' => 'Bekijken', 'en' => 'View'], 'url' => '/apps/x/1', 'primary' => true],
				['label' => ['en' => 'Approve'], 'url' => 'https://other.example/a', 'method' => 'post'],
				['label' => ['en' => 'Reject'], 'url' => ''],
				['label' => ['de' => 'Löschen'], 'url' => '/apps/x/2', 'method' => 'PATCH'],
				'not an action',
			]
		);
		$actions->addViewFallback(run: $run, objectLink: 'https://cloud.example/object');

		$this->assertSame(3, $run->rendered);
		$this->assertSame(
			[
				['label' => 'action-0', 'parsed' => 'Bekijken', 'primary' => true, 'link' => 'https://cloud.example/apps/x/1', 'method' => IAction::TYPE_WEB],
				['label' => 'action-1', 'parsed' => 'Goedkeuren', 'primary' => false, 'link' => 'https://other.example/a', 'method' => 'POST'],
				['label' => 'action-2', 'parsed' => 'Löschen', 'primary' => false, 'link' => 'https://cloud.example/apps/x/2', 'method' => IAction::TYPE_WEB],
			],
			$this->added
		);
	}//end testDeclaredActionsAreRendered()

	/**
	 * An English label the catalogue does not know, or one with a %, stays English; no label map reads "Open".
	 *
	 * @return void
	 */
	public function testLabelFallbacks(): void {
		$run = $this->prepareRun(languageCode: 'nl');

		$this->actions()->add(
			run: $run,
			actions: [
				['label' => ['en' => 'Reject'], 'url' => '/a'],
				['label' => ['en' => 'Approve 100%'], 'url' => '/b'],
				['label' => 'junk', 'url' => '/c'],
				['label' => [], 'url' => '/d'],
			]
		);

		$this->assertSame(['Reject', 'Approve 100%', 'Open', 'Open'], array_column($this->added, 'parsed'));
	}//end testLabelFallbacks()

	/**
	 * Without a rendered declared action the primary "View" action links to the object; without a link, nothing.
	 *
	 * @return void
	 */
	public function testViewIsTheFallback(): void {
		$run     = $this->prepareRun(languageCode: 'nl');
		$actions = $this->actions();
		$actions->add(run: $run, actions: [['label' => ['en' => 'Reject'], 'url' => '']]);
		$actions->addViewFallback(run: $run, objectLink: 'https://cloud.example/object');

		$this->assertSame(
			[['label' => 'view', 'parsed' => 'nl:View', 'primary' => true, 'link' => 'https://cloud.example/object', 'method' => IAction::TYPE_WEB]],
			$this->added
		);

		$this->added = [];
		$empty       = $this->prepareRun(languageCode: 'nl');
		$this->actions()->add(run: $empty, actions: 'junk');
		$this->actions()->addViewFallback(run: $empty, objectLink: null);
		$this->assertSame([], $this->added);
	}//end testViewIsTheFallback()
}//end class
