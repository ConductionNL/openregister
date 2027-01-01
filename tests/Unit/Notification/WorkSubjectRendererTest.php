<?php

/**
 * WorkSubjectRenderer: configuration updates, failed handoffs, note mentions, view alerts and unpublished forms.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notification\WorkSubjectRenderer;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Notification\IAction;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Notification\SubjectRenderer::class)]
#[CoversClass(\OCA\OpenRegister\Notification\WorkSubjectRenderer::class)]
final class WorkSubjectRendererTest extends TestCase {

	/**
	 * What the renderer set on the notification.
	 *
	 * @var array<string, string>
	 */
	private array $parsed = [];

	/**
	 * The actions the renderer added, as label => link.
	 *
	 * @var array<string, string>
	 */
	private array $actions = [];

	public function testAConfigurationUpdateNamesBothVersionsAndLinksToTheConfiguration(): void {
		$notification = $this->notification(
			'configuration_update_available',
			['configurationTitle' => 'Zaken', 'newVersion' => '2.1.0', 'currentVersion' => '2.0.3', 'configurationId' => 17]
		);

		$this->assertSame($notification, $this->render($notification));
		$this->assertSame('Configuration update available: Zaken', $this->parsed['setParsedSubject']);
		$this->assertSame('A new version (2.1.0) of configuration "Zaken" is available. Current version: 2.0.3', $this->parsed['setParsedMessage']);
		$this->assertSame('https://nc.example/apps/openregister/img/app.svg', $this->parsed['setIcon']);
		$this->assertSame(['View' => 'https://nc.example/apps/openregister/#/configurations/17'], $this->actions);
	}//end testAConfigurationUpdateNamesBothVersionsAndLinksToTheConfiguration()

	public function testAConfigurationUpdateWithoutDetailsFallsBackAndHasNoAction(): void {
		$this->render($this->notification('configuration_update_available', []));

		$this->assertSame('Configuration update available: Configuration', $this->parsed['setParsedSubject']);
		$this->assertSame(
			'A new version (unknown) of configuration "Configuration" is available. Current version: unknown',
			$this->parsed['setParsedMessage']
		);
		$this->assertSame([], $this->actions);
	}//end testAConfigurationUpdateWithoutDetailsFallsBackAndHasNoAction()

	public function testAFailedHandoffSaysWhyItFailed(): void {
		$this->render($this->notification('handoff_drain_failed', ['handoffId' => 'h-9', 'targetKind' => 'zaak', 'status' => 'failed-permission']));

		$this->assertSame('Queued handoff "h-9" could not be executed', $this->parsed['setParsedSubject']);
		$this->assertStringEndsWith(
			'to "zaak" was attempted when a provider became available, but failed: '
			.'You no longer have permission to create objects in the providing schema.',
			$this->parsed['setParsedMessage']
		);

		$this->render($this->notification('handoff_drain_failed', []));
		$this->assertSame('Queued handoff "handoff" could not be executed', $this->parsed['setParsedSubject']);
		$this->assertStringEndsWith('but failed: The target schema rejected the converted object.', $this->parsed['setParsedMessage']);
	}//end testAFailedHandoffSaysWhyItFailed()

	public function testAMentionNamesTheAuthorOrLeavesThemOut(): void {
		$this->render($this->notification('timeline_mention', ['objectTitle' => 'Zaak 12', 'author' => 'Anna']));
		$this->assertSame('You were named in a note', $this->parsed['setParsedSubject']);
		$this->assertSame(
			'Anna named you in a note on "Zaak 12". You now follow it, so you will hear about what happens next.',
			$this->parsed['setParsedMessage']
		);

		$this->render($this->notification('timeline_mention', ['objectTitle' => 'Zaak 12']));
		$this->assertSame('A note on "Zaak 12" names you. You now follow it, so you will hear about what happens next.', $this->parsed['setParsedMessage']);
	}//end testAMentionNamesTheAuthorOrLeavesThemOut()

	public function testAViewAlertSaysWhichSideOfTheThresholdItCrossed(): void {
		$this->render($this->notification('view_alert_crossed', ['view' => 'Open zaken', 'count' => 3, 'threshold' => 5]));
		$this->assertSame('Open zaken is at 3', $this->parsed['setParsedSubject']);
		$this->assertSame('The view Open zaken counts 3, at or below its threshold of 5.', $this->parsed['setParsedMessage']);

		$this->render($this->notification('view_alert_crossed', ['view' => 'Open zaken', 'count' => 80, 'threshold' => 50, 'operator' => 'gte']));
		$this->assertSame('The view Open zaken counts 80, at or above its threshold of 50.', $this->parsed['setParsedMessage']);
	}//end testAViewAlertSaysWhichSideOfTheThresholdItCrossed()

	public function testAnUnpublishedFormNamesTheSchemaAndTheProblems(): void {
		$this->render($this->notification('form_unpublished', ['formTitle' => 'Melding', 'schema' => 'meldingen', 'count' => 2]));

		$this->assertSame('Your form "Melding" was taken offline', $this->parsed['setParsedSubject']);
		$this->assertSame('A change to "meldingen" left 2 problems in the form. Fix them and publish the form again.', $this->parsed['setParsedMessage']);
	}//end testAnUnpublishedFormNamesTheSchemaAndTheProblems()

	public function testAnotherSubjectIsLeftToAnotherRenderer(): void {
		$this->assertNull($this->render($this->notification('object_created', [])));
		$this->assertSame([], $this->parsed);
	}//end testAnotherSubjectIsLeftToAnotherRenderer()

	private function render(INotification $notification): ?INotification {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://nc.example'.$path);
		$urls->method('linkToRouteAbsolute')->with('openregister.dashboard.page')->willReturn('https://nc.example/apps/openregister/');

		return (new WorkSubjectRenderer($urls))->render($notification, self::english());
	}//end render()

	/**
	 * @param string               $subject    The subject.
	 * @param array<string, mixed> $parameters Its parameters.
	 *
	 * @return INotification
	 */
	private function notification(string $subject, array $parameters): INotification {
		$notification = $this->createMock(INotification::class);
		$notification->method('getSubject')->willReturn($subject);
		$notification->method('getSubjectParameters')->willReturn($parameters);
		foreach (['setParsedSubject', 'setParsedMessage', 'setIcon'] as $setter) {
			$notification->method($setter)->willReturnCallback(
				function (string $value) use ($notification, $setter): INotification {
					$this->parsed[$setter] = $value;
					return $notification;
				}
			);
		}

		$notification->method('createAction')->willReturnCallback(fn (): IAction => $this->action());
		$notification->method('addParsedAction')->willReturnCallback(
			function (IAction $action) use ($notification): INotification {
				$this->actions[$action->getParsedLabel()] = $action->getLink();
				return $notification;
			}
		);

		return $notification;
	}//end notification()

	private function action(): IAction {
		$state = ['label' => '', 'link' => ''];
		$action = $this->createMock(IAction::class);
		$action->method('setParsedLabel')->willReturnCallback(function (string $label) use (&$state, &$action): IAction {
			$state['label'] = $label;
			return $action;
		});
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnCallback(function (string $link, string $type) use (&$state, &$action): IAction {
			$state['link'] = $link;
			return $action;
		});
		$action->method('getParsedLabel')->willReturnCallback(static function () use (&$state): string {
			return $state['label'];
		});
		$action->method('getLink')->willReturnCallback(static function () use (&$state): string {
			return $state['link'];
		});

		return $action;
	}//end action()

	private static function english(): IL10N {
		$mock = (new \PHPUnit\Framework\MockObject\Generator\Generator())->testDouble(IL10N::class, true, [], [], '', false);
		$mock->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);
		return $mock;
	}//end english()
}//end class
