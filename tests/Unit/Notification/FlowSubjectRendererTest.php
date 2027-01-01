<?php

/**
 * The notification a flow's owner gets when its schedule is switched off (flow-engine,
 * "A schedule whose identity has gone is disabled and surfaced").
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notification\FlowSubjectRenderer;
use OCA\OpenRegister\Notification\SubjectRenderers;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Notification\NotificationTemplateRegistry;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Notification\IAction;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Notification\FlowSubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\SubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\SubjectRenderers::class)]
#[UsesClass(\OCA\OpenRegister\Notification\SubjectRendererList::class)]
#[UsesClass(\OCA\OpenRegister\Notification\DisplayNames::class)]
#[UsesClass(\OCA\OpenRegister\Notification\ArchivalSubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\ReportSubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\WorkSubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\AccessSubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\DelegationConsentRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\SchemaChangeSubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notification\ObservabilitySubjectRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Notification\NotificationTemplateRegistry::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Notification\TemplateCatalogue::class)]
final class FlowSubjectRendererTest extends TestCase {

	/**
	 * What the renderer set.
	 *
	 * @var array<string, string>
	 */
	private array $parsed = [];

	/**
	 * The link of the action the renderer added, when any.
	 *
	 * @var string|null
	 */
	private ?string $link = null;

	private const REASON = 'Flow flow-9 cannot run: its runAs account anna was removed.';

	public function testTheOwnerIsToldWhichFlowStoppedAndWhy(): void {
		$notification = $this->notification(parameters: ['flowId' => 'flow-9', 'flow' => 'Nightly export', 'reason' => self::REASON]);

		(new FlowSubjectRenderer($this->urls()))->render($notification, self::english());

		$this->assertSame('The schedule of Nightly export was switched off', $this->parsed['setParsedSubject']);
		$this->assertSame(
			'The schedule of flow Nightly export was switched off because its runs cannot be attributed to an account: '.self::REASON,
			$this->parsed['setParsedMessage']
		);
		$this->assertSame('https://nc.example/apps/openregister/#/flows/flow-9', $this->link);
	}//end testTheOwnerIsToldWhichFlowStoppedAndWhy()

	public function testAFlowWithoutANameIsNamedByItsId(): void {
		$notification = $this->notification(parameters: ['flowId' => 'flow-9', 'reason' => 'R']);

		(new FlowSubjectRenderer($this->urls()))->render($notification, self::english());

		$this->assertSame('The schedule of flow-9 was switched off', $this->parsed['setParsedSubject']);
	}//end testAFlowWithoutANameIsNamedByItsId()

	public function testAnotherSubjectIsLeftToAnotherRenderer(): void {
		$notification = $this->notification(parameters: [], subject: 'object_created');
		$this->assertNull((new FlowSubjectRenderer($this->urls()))->render($notification, self::english()));
	}//end testAnotherSubjectIsLeftToAnotherRenderer()

	public function testTheNotifierRendersItInDutch(): void {
		$notification = $this->notification(parameters: ['flowId' => 'flow-9', 'flow' => 'Nachtelijke export', 'reason' => 'R']);

		(new SubjectRenderers(urlGenerator: $this->urls(), userManager: null))->render(notification: $notification, l: self::dutch());

		$this->assertSame('Het schema van Nachtelijke export is uitgezet', $this->parsed['setParsedSubject']);
		$this->assertSame(
			'Het schema van flow Nachtelijke export is uitgezet omdat de runs niet aan een account kunnen worden toegeschreven: R',
			$this->parsed['setParsedMessage']
		);
	}//end testTheNotifierRendersItInDutch()

	public function testTheSubjectIsTheOneTheFlowRunServiceSends(): void {
		$this->assertSame(FlowRunService::SUBJECT_SCHEDULE_DISABLED, FlowSubjectRenderer::SUBJECT_SCHEDULE_DISABLED);
	}//end testTheSubjectIsTheOneTheFlowRunServiceSends()

	public function testTheEventShipsAnEditableTemplate(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
		$registry = new NotificationTemplateRegistry($config);

		$this->assertTrue($registry->knows(event: FlowSubjectRenderer::SUBJECT_SCHEDULE_DISABLED));
		$this->assertNotContains(FlowSubjectRenderer::SUBJECT_SCHEDULE_DISABLED, $registry->gaps());
	}//end testTheEventShipsAnEditableTemplate()

	private function urls(): IURLGenerator {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://nc.example'.$path);
		$urls->method('linkToRouteAbsolute')->willReturn('https://nc.example/apps/openregister/');
		return $urls;
	}//end urls()

	/**
	 * @param array<string, mixed> $parameters Its parameters.
	 * @param string               $subject    The subject.
	 *
	 * @return INotification
	 */
	private function notification(array $parameters, string $subject = 'flow_schedule_disabled'): INotification {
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

		$action = $this->createMock(IAction::class);
		$action->method('setParsedLabel')->willReturnSelf();
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnCallback(
			function (string $link) use ($action): IAction {
				$this->link = $link;
				return $action;
			}
		);
		$notification->method('createAction')->willReturn($action);
		$notification->method('addParsedAction')->willReturnSelf();

		return $notification;
	}//end notification()

	private static function english(): IL10N {
		return self::l10n(catalogue: []);
	}//end english()

	private static function dutch(): IL10N {
		$catalogue = json_decode((string) file_get_contents(__DIR__.'/../../../l10n/nl.json'), true);
		return self::l10n(catalogue: $catalogue['translations']);
	}//end dutch()

	/**
	 * @param array<string, string> $catalogue The translations.
	 *
	 * @return IL10N
	 */
	private static function l10n(array $catalogue): IL10N {
		$mock = (new \PHPUnit\Framework\MockObject\Generator\Generator())->testDouble(IL10N::class, true, [], [], '', false);
		$mock->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf(($catalogue[$text] ?? $text), $parameters)
		);
		return $mock;
	}//end l10n()
}//end class
