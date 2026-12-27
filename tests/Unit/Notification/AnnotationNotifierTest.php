<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notification;

use OCA\OpenRegister\Notification\AnnotationNotifier;
use OCA\OpenRegister\Notifications\Service\ObjectDeepLinks;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\IAction;
use OCP\Notification\INotification;
use OCP\Notification\UnknownNotificationException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Covers the rich rendering of annotation/object-lifecycle notifications:
 * localised subject (custom _text wins, else canonical), object-detail action
 * link, and declining subjects this notifier does not own.
 */
class AnnotationNotifierTest extends TestCase {
	private IFactory&MockObject $factory;
	private IURLGenerator&MockObject $urlGenerator;
	private AnnotationNotifier $notifier;

	protected function setUp(): void {
		parent::setUp();
		$this->factory = $this->createMock(IFactory::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->notifier = new AnnotationNotifier($this->factory, new ObjectDeepLinks($this->urlGenerator));
	}

	public function testGetId(): void {
		$this->assertSame('openregister', $this->notifier->getID());
	}

	public function testThrowsForWrongApp(): void {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('other_app');

		$this->expectException(UnknownNotificationException::class);
		$this->notifier->prepare($notification, 'en');
	}

	public function testDeclinesUnownedSubjectWithoutText(): void {
		// configuration_update_available is rendered by Notifier, not here —
		// with no _text and a non-object subject this notifier must decline
		// so the manager passes it on untouched.
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('configuration_update_available');
		$notification->method('getSubjectParameters')->willReturn([]);

		$this->expectException(UnknownNotificationException::class);
		$this->notifier->prepare($notification, 'en');
	}

	public function testRendersCustomTextWhenPresent(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->factory->method('get')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister');

		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->method('setParsedLabel')->willReturnSelf();
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('object_created');
		$notification->method('getSubjectParameters')->willReturn([
			'_text' => 'Nieuwe lead: Acme',
			'registerId' => 'r',
			'schemaId' => 's',
			'objectUuid' => 'uuid-1',
		]);
		$notification->method('createAction')->willReturn($action);
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('addParsedAction')->willReturnSelf();

		// Custom _text is shown verbatim; a deep-link action is added.
		$notification->expects($this->once())->method('setParsedSubject')->with('Nieuwe lead: Acme')->willReturnSelf();
		$notification->expects($this->once())->method('addParsedAction');

		$result = $this->notifier->prepare($notification, 'nl');
		$this->assertSame($notification, $result);
	}

	public function testSetsParsedMessageWhenPresent(): void {
		// A non-empty `_message` becomes the notification body via
		// setParsedMessage(); the title still comes from `_text`.
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->factory->method('get')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister');

		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->method('setParsedLabel')->willReturnSelf();
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('object_created');
		$notification->method('getSubjectParameters')->willReturn([
			'_text' => 'Incoming call from Acme',
			'_message' => 'Open in OpenTalk.',
			'registerId' => 'r',
			'schemaId' => 's',
			'objectUuid' => 'uuid-1',
		]);
		$notification->method('createAction')->willReturn($action);
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('addParsedAction')->willReturnSelf();
		$notification->method('setParsedSubject')->willReturnSelf();

		$notification->expects($this->once())->method('setParsedMessage')->with('Open in OpenTalk.')->willReturnSelf();

		$result = $this->notifier->prepare($notification, 'en');
		$this->assertSame($notification, $result);
	}

	public function testDoesNotSetParsedMessageWhenAbsent(): void {
		// Back-compat: no `_message` → setParsedMessage() is never called.
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->factory->method('get')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister');

		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->method('setParsedLabel')->willReturnSelf();
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('object_created');
		$notification->method('getSubjectParameters')->willReturn([
			'_text' => 'Plain subject',
			'registerId' => 'r',
			'schemaId' => 's',
			'objectUuid' => 'uuid-1',
		]);
		$notification->method('createAction')->willReturn($action);
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('addParsedAction')->willReturnSelf();
		$notification->method('setParsedSubject')->willReturnSelf();

		$notification->expects($this->never())->method('setParsedMessage');

		$result = $this->notifier->prepare($notification, 'en');
		$this->assertSame($notification, $result);
	}

	/**
	 * An IL10N over the app's real backend catalogue for one language, or the
	 * English source when no catalogue is named.
	 *
	 * @param string|null $language The l10n/<language>.json to read, or null for English.
	 *
	 * @return IL10N
	 */
	private function catalogueL10n(?string $language): IL10N {
		$translations = [];
		if ($language !== null) {
			$bundle = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/l10n/' . $language . '.json'), true);
			$translations = $bundle['translations'];
		}

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text, array $args = []) use ($translations): string {
				$value = $translations[$text] ?? $text;
				return vsprintf(is_string($value) === true ? $value : $text, $args);
			}
		);

		return $l10n;
	}//end catalogueL10n()

	/**
	 * Prepare one object_created notification for "Melding overlast" in
	 * "Zaakregistratie" in the given language, and return the parsed subject
	 * and the primary action's label.
	 *
	 * @param string $languageCode The reader's language.
	 *
	 * @return array{subject: string|null, label: string|null}
	 */
	private function preparedMeldingIn(string $languageCode): array {
		$this->urlGenerator->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister/');

		$seen   = ['subject' => null, 'label' => null];
		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->method('setParsedLabel')->willReturnCallback(
			static function (string $label) use (&$seen, $action): IAction {
				$seen['label'] = $label;
				return $action;
			}
		);
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('object_created');
		$notification->method('getSubjectParameters')->willReturn([
			'objectTitle' => 'Melding overlast',
			'registerName' => 'Zaakregistratie',
			'registerId' => 'r',
			'schemaId' => 's',
			'objectUuid' => 'melding-5',
		]);
		$notification->method('createAction')->willReturn($action);
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('setLink')->willReturnSelf();
		$notification->method('addParsedAction')->willReturnSelf();
		$notification->method('setParsedSubject')->willReturnCallback(
			static function (string $subject) use (&$seen, $notification): INotification {
				$seen['subject'] = $subject;
				return $notification;
			}
		);

		$this->notifier->prepare($notification, $languageCode);

		return $seen;
	}//end preparedMeldingIn()

	/**
	 * A Dutch reader gets the subject and the action label from the Dutch
	 * catalogue the app ships, loaded for `nl`.
	 *
	 * @return void
	 * @spec openspec/specs/notificatie-engine/spec.md#scenario-dutch-user-receives-notification-in-dutch
	 */
	public function testADutchReaderGetsTheSubjectAndActionInDutch(): void {
		$this->factory->expects($this->atLeastOnce())->method('get')->with('openregister', 'nl')->willReturn($this->catalogueL10n('nl'));

		$seen = $this->preparedMeldingIn('nl');

		$this->assertSame('Object "Melding overlast" aangemaakt in register "Zaakregistratie"', $seen['subject']);
		$this->assertNotNull($seen['label']);
		$this->assertNotSame('View', $seen['label'], 'the action label is Dutch, not the English source');
		$bundle = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/l10n/nl.json'), true);
		$this->assertSame($bundle['translations']['View'], $seen['label']);
	}//end testADutchReaderGetsTheSubjectAndActionInDutch()

	/**
	 * The same notification for an English reader reads the English source.
	 *
	 * @return void
	 * @spec openspec/specs/notificatie-engine/spec.md#scenario-english-user-receives-notification-in-english
	 */
	public function testAnEnglishReaderGetsTheSubjectAndActionInEnglish(): void {
		$this->factory->expects($this->atLeastOnce())->method('get')->with('openregister', 'en')->willReturn($this->catalogueL10n(null));

		$seen = $this->preparedMeldingIn('en');

		$this->assertSame('Object "Melding overlast" created in register "Zaakregistratie"', $seen['subject']);
		$this->assertSame('View', $seen['label']);
	}//end testAnEnglishReaderGetsTheSubjectAndActionInEnglish()

	public function testRendersCanonicalLocalizedWhenNoText(): void {
		$l10n = $this->createMock(IL10N::class);
		// Echo back the interpolated template so we can assert substitution.
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $args = []): string => vsprintf($text, $args)
		);
		$this->factory->method('get')->with('openregister', 'en')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister');

		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->method('setParsedLabel')->willReturnSelf();
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('object_created');
		$notification->method('getSubjectParameters')->willReturn([
			'objectTitle' => 'Acme',
			'registerName' => 'Leads',
			'registerId' => 'r',
			'schemaId' => 's',
			'objectUuid' => 'uuid-1',
		]);
		$notification->method('createAction')->willReturn($action);
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('addParsedAction')->willReturnSelf();

		$notification->expects($this->once())
			->method('setParsedSubject')
			->with('Object "Acme" created in register "Leads"')
			->willReturnSelf();

		$this->notifier->prepare($notification, 'en');
	}
	/**
	 * A Dutch object_created notification loads the nl catalogue, reads the
	 * Dutch created sentence and carries a primary Bekijken (WEB) to the
	 * object view, with the app icon from imagePath().
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#scenario-annotationnotifier-renders-object-created-with-nl-i18n-and-action-link
	 *
	 * @return void
	 */
	public function testRendersObjectCreatedInDutchWithABekijkenToTheObjectView(): void {
		$this->factory->expects($this->atLeastOnce())->method('get')->with('openregister', 'nl')->willReturn($this->catalogueL10n('nl'));
		$this->urlGenerator->expects($this->once())->method('imagePath')->with('openregister', 'app.svg')->willReturn('/apps/openregister/img/app.svg');
		$this->urlGenerator->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => 'https://example.com' . $url);
		$this->urlGenerator->method('linkToRouteAbsolute')->with('openregister.dashboard.page')->willReturn('https://example.com/apps/openregister/');

		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->expects($this->once())->method('setParsedLabel')->with('Bekijken')->willReturnSelf();
		$action->expects($this->once())->method('setPrimary')->with(true)->willReturnSelf();
		$action->expects($this->once())->method('setLink')
			->with('https://example.com/apps/openregister/objects/r/s/melding-5', IAction::TYPE_WEB)
			->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('object_created');
		$notification->method('getSubjectParameters')->willReturn([
			'objectTitle' => 'Melding overlast',
			'registerName' => 'Zaakregistratie',
			'registerId' => 'r',
			'schemaId' => 's',
			'objectUuid' => 'melding-5',
		]);
		$notification->method('createAction')->willReturn($action);
		$notification->expects($this->once())->method('setIcon')->with('https://example.com/apps/openregister/img/app.svg')->willReturnSelf();
		$notification->method('setLink')->willReturnSelf();
		$notification->expects($this->once())->method('addParsedAction')->with($action)->willReturnSelf();
		$notification->expects($this->once())
			->method('setParsedSubject')
			->with('Object "Melding overlast" aangemaakt in register "Zaakregistratie"')
			->willReturnSelf();

		$this->notifier->prepare($notification, 'nl');
	}//end testRendersObjectCreatedInDutchWithABekijkenToTheObjectView()

	/**
	 * An English object_updated notification reads the updated sentence and carries a primary View to the object.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#scenario-annotationnotifier-renders-object-updated-with-en-i18n
	 *
	 * @return void
	 */
	public function testRendersObjectUpdatedInEnglishWithAViewToTheObject(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $args = []): string => vsprintf($text, $args)
		);
		$this->factory->method('get')->with('openregister', 'en')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')->with('openregister.dashboard.page')->willReturn('https://example.com/apps/openregister/');

		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->expects($this->once())->method('setParsedLabel')->with('View')->willReturnSelf();
		$action->expects($this->once())->method('setPrimary')->with(true)->willReturnSelf();
		$action->expects($this->once())->method('setLink')
			->with('https://example.com/apps/openregister/objects/r/s/uuid-1', IAction::TYPE_WEB)
			->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('object_updated');
		$notification->method('getSubjectParameters')->willReturn([
			'objectTitle' => 'Acme',
			'registerName' => 'Leads',
			'registerId' => 'r',
			'schemaId' => 's',
			'objectUuid' => 'uuid-1',
		]);
		$notification->method('createAction')->willReturn($action);
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('setLink')->willReturnSelf();
		$notification->expects($this->once())->method('addParsedAction')->with($action)->willReturnSelf();
		$notification->expects($this->once())
			->method('setParsedSubject')
			->with('Object "Acme" updated in register "Leads"')
			->willReturnSelf();

		$this->notifier->prepare($notification, 'en');
	}//end testRendersObjectUpdatedInEnglishWithAViewToTheObject()

	/**
	 * Without a register name the canonical subject names the object only,
	 * never the register id.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#requirement-a-canonical-object-notification-does-not-print-a-register-id
	 */
	public function testCanonicalSubjectWithoutRegisterNameNamesTheObjectOnly(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $args = []): string => vsprintf($text, $args)
		);
		$this->factory->method('get')->with('openregister', 'en')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister');

		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->method('setParsedLabel')->willReturnSelf();
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('object_updated');
		$notification->method('getSubjectParameters')->willReturn([
			'objectTitle' => 'Gemeente Demo',
			'registerId' => '20',
			'schemaId' => '28',
			'objectUuid' => 'uuid-1',
		]);
		$notification->method('createAction')->willReturn($action);
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('addParsedAction')->willReturnSelf();

		$notification->expects($this->once())
			->method('setParsedSubject')
			->with('Object "Gemeente Demo" updated')
			->willReturnSelf();

		$this->notifier->prepare($notification, 'en');
	}

	/**
	 * A `deleted` rule without a subject renders the canonical delete subject.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function testRendersTheCanonicalDeleteSubject(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		$this->factory->method('get')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister');

		$action = $this->createMock(originalClassName: IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->method('setParsedLabel')->willReturnSelf();
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnSelf();

		$notification = $this->createMock(originalClassName: INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('object_deleted');
		$notification->method('getSubjectParameters')->willReturn([
			'objectTitle' => 'Lead Acme',
			'registerId' => 'r',
			'schemaId' => 's',
			'objectUuid' => 'uuid-1',
		]);
		$notification->method('createAction')->willReturn($action);
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('addParsedAction')->willReturnSelf();

		$notification->expects($this->once())->method('setParsedSubject')->with('Object "Lead Acme" deleted')->willReturnSelf();

		$this->notifier->prepare(notification: $notification, languageCode: 'en');
	}
}
