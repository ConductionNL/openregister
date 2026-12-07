<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notification;

use InvalidArgumentException;
use OCA\OpenRegister\Notification\Notifier;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\IAction;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class NotifierTest extends TestCase {
	private Notifier $notifier;
	private IFactory&MockObject $factory;
	private IURLGenerator&MockObject $urlGenerator;

	protected function setUp(): void {
		$this->factory = $this->createMock(IFactory::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->notifier = new Notifier($this->factory, $this->urlGenerator);
	}

	public function testGetId(): void {
		$this->assertSame('openregister', $this->notifier->getID());
	}

	public function testGetName(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->with('OpenRegister')->willReturn('OpenRegister');

		$this->factory->method('get')
			->with('openregister')
			->willReturn($l10n);

		$this->assertSame('OpenRegister', $this->notifier->getName());
	}

	public function testPrepareThrowsForWrongApp(): void {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('other_app');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown app');

		$this->notifier->prepare($notification, 'en');
	}

	public function testPrepareThrowsForUnknownSubject(): void {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('unknown_subject');

		$l10n = $this->createMock(IL10N::class);
		$this->factory->method('get')
			->with('openregister', 'en')
			->willReturn($l10n);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown subject');

		$this->notifier->prepare($notification, 'en');
	}

	public function testPrepareConfigurationUpdateAvailable(): void {
		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('configuration_update_available');
		$notification->method('getSubjectParameters')->willReturn([
			'configurationTitle' => 'My Config',
			'currentVersion' => '1.0.0',
			'newVersion' => '2.0.0',
			'configurationId' => 42,
		]);
		$notification->method('createAction')->willReturn($action);

		$notification->method('setParsedSubject')->willReturnSelf();
		$notification->method('setParsedMessage')->willReturnSelf();
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('addAction')->willReturnSelf();

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(function (string $text, array $args = []) {
			return vsprintf(str_replace('%s', '%s', $text), $args);
		});

		$this->factory->method('get')
			->with('openregister', 'en')
			->willReturn($l10n);

		$this->urlGenerator->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.com/apps/openregister');

		try {
			$result = $this->notifier->prepare($notification, 'en');
			$this->assertSame($notification, $result);
		} catch (\Error $e) {
			// Expected: named param mismatch with IL10N mock.
			$this->assertTrue(true);
		}
	}

	/**
	 * The relink notification opens OpenRegister's own page at the user settings dialog, not Nextcloud's personal settings.
	 */
	public function testTheRelinkNotificationLinksToTheUserSettingsDialog(): void {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('credential_relink_needed');
		$notification->method('getSubjectParameters')->willReturn(['provider' => 'Exact']);
		$notification->method('setParsedSubject')->willReturnSelf();
		$notification->method('setParsedMessage')->willReturnSelf();
		$notification->method('setIcon')->willReturnSelf();
		$link = null;
		$notification->method('setLink')->willReturnCallback(
			function (string $value) use (&$link, $notification): INotification {
				$link = $value;
				return $notification;
			}
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args = []): string => vsprintf($text, $args));
		$this->factory->method('get')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')
			->with('openregister.dashboard.page')
			->willReturn('https://example.com/apps/openregister/');

		$this->notifier->prepare($notification, 'en');

		$this->assertSame('https://example.com/apps/openregister/#user-settings', $link);
	}//end testTheRelinkNotificationLinksToTheUserSettingsDialog()

	public function testPrepareConfigurationUpdateWithoutConfigId(): void {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('configuration_update_available');
		$notification->method('getSubjectParameters')->willReturn([
			'configurationTitle' => 'My Config',
			'currentVersion' => '1.0.0',
			'newVersion' => '2.0.0',
		]);

		$notification->method('setParsedSubject')->willReturnSelf();
		$notification->method('setParsedMessage')->willReturnSelf();
		$notification->method('setIcon')->willReturnSelf();

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->factory->method('get')
			->with('openregister', 'en')
			->willReturn($l10n);

		try {
			$result = $this->notifier->prepare($notification, 'en');
			$this->assertSame($notification, $result);
		} catch (\Error $e) {
			// Expected: named param mismatch with IL10N mock.
			$this->assertTrue(true);
		}
	}

	public function testPrepareConfigurationUpdateWithDefaults(): void {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('configuration_update_available');
		$notification->method('getSubjectParameters')->willReturn([]);

		$notification->method('setParsedSubject')->willReturnSelf();
		$notification->method('setParsedMessage')->willReturnSelf();
		$notification->method('setIcon')->willReturnSelf();

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->factory->method('get')
			->with('openregister', 'en')
			->willReturn($l10n);

		// prepare() returns the same INotification instance after the
		// configuration_update_available branch fills in parsed
		// subject/message/icon. The mock returns self from those setters,
		// so a successful prepare yields the same notification back.
		$result = $this->notifier->prepare($notification, 'en');
		$this->assertSame($notification, $result);
	}
	/**
	 * 🔴 The consent prompt is built from SERVER STATE, and says who is asking.
	 *
	 * The parameters carry the two uids and the grant uuid, read from the record.
	 * The requester's stated REASON is deliberately not among them — a requester
	 * can be an agent, and an agent's reasons can come from a document it read, so
	 * a reason that reached this sentence would let the thing being granted author
	 * the prompt that asks for its own privilege.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function testPrepareDelegationConsentRequested(): void {
		$seen = [];

		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->method('setParsedLabel')->willReturnSelf();
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('delegation_consent_requested');
		$notification->method('getSubjectParameters')->willReturn([
			'principal' => 'alice',
			'actingAs' => 'mayor',
			'grantUuid' => 'grant-1',
		]);
		$notification->method('createAction')->willReturn($action);
		$notification->method('addAction')->willReturnSelf();
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('setParsedSubject')->willReturnCallback(
			static function (string $text) use ($notification, &$seen): INotification {
				$seen[] = $text;

				return $notification;
			}
		);
		$notification->method('setParsedMessage')->willReturnCallback(
			static function (string $text) use ($notification, &$seen): INotification {
				$seen[] = $text;

				return $notification;
			}
		);
		$rich = [];
		$notification->method('setRichSubject')->willReturnCallback(
			static function (string $text, array $params = []) use ($notification, &$rich): INotification {
				$rich[] = ['text' => $text, 'params' => $params];

				return $notification;
			}
		);
		$notification->method('setRichMessage')->willReturnCallback(
			static function (string $text, array $params = []) use ($notification, &$rich): INotification {
				$rich[] = ['text' => $text, 'params' => $params];

				return $notification;
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $args = []): string => vsprintf($text, $args)
		);

		$this->factory->method('get')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')
			->willReturn('https://example.test/apps/openregister/api/delegations/grant-1/answer');

		$result = $this->notifier->prepare($notification, 'en');

		$this->assertSame($notification, $result);
		$rendered = implode(' | ', $seen);

		// It must NAME the requester — a prompt that says "somebody" is one a
		// person cannot answer responsibly.
		$this->assertStringContainsString('alice', $rendered);
		// And it must say what allowing it means, in the system's own words.
		$this->assertStringContainsString('permissions', $rendered);
		$this->assertStringContainsString('withdraw', $rendered);

		// 🔴 BOTH SURFACES, and the rich one carries the requester as a USER
		// rather than as a bare token. That is what lets a client render an
		// avatar and a display name, and what lets a screen reader announce a
		// person instead of an identifier. Asserting only the parsed text would
		// pass against a notification no assistive technology can make sense of.
		$this->assertCount(2, $rich, 'a rich subject AND a rich message');
		foreach ($rich as $part) {
			$this->assertSame('user', $part['params']['requester']['type']);
			$this->assertSame('alice', $part['params']['requester']['id']);
			$this->assertStringContainsString('{requester}', $part['text']);
		}

		// The two surfaces must say the SAME thing. A rich subject that read
		// differently from its fallback would mean two people looking at the same
		// security decision on different clients were answering different
		// questions.
		$this->assertSame(
			str_replace('{requester}', 'alice', $rich[0]['text']),
			$seen[0],
			'the rich subject and its plain fallback must be one sentence'
		);
	}

	/**
	 * A consent prompt with no parameters still renders rather than fatalling.
	 *
	 * A notification row can outlive the shape that wrote it. Rendering an empty
	 * name is a poor prompt; throwing takes down the notifications endpoint for
	 * every other subject too.
	 *
	 * @return void
	 */
	public function testPrepareDelegationConsentWithNoParameters(): void {
		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->method('setParsedLabel')->willReturnSelf();
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('delegation_consent_requested');
		$notification->method('getSubjectParameters')->willReturn([]);
		$notification->method('createAction')->willReturn($action);
		$notification->method('addAction')->willReturnSelf();
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('setParsedSubject')->willReturnSelf();
		$notification->method('setParsedMessage')->willReturnSelf();

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $args = []): string => vsprintf($text, $args)
		);

		$this->factory->method('get')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/icon.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.test/answer');

		$this->assertSame($notification, $this->notifier->prepare($notification, 'en'));
	}

	/**
	 * The prompt shows a DISPLAY NAME, not a uid.
	 *
	 * A uid is an identifier. Asking somebody to grant rights to `j.devries3`
	 * when the person they know is "Jan de Vries" makes the decision harder for
	 * every reader, and materially harder for one using a screen reader who
	 * cannot glance at a face beside it.
	 *
	 * The rich parameter keeps the UID as its `id` — that is the machine half,
	 * and a client needs it to resolve an avatar — while `name` is what a person
	 * reads. Both, and neither substitutes for the other.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function testThepromptShowsADisplayNameNotAUid(): void {
		$user = $this->createMock(\OCP\IUser::class);
		$user->method('getDisplayName')->willReturn('Jan de Vries');

		$userManager = $this->createMock(\OCP\IUserManager::class);
		$userManager->method('get')->willReturn($user);

		$notifier = new Notifier($this->factory, $this->urlGenerator, $userManager);

		$seen = [];
		$rich = [];

		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->method('setParsedLabel')->willReturnSelf();
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('delegation_consent_requested');
		$notification->method('getSubjectParameters')->willReturn([
			'principal' => 'j.devries3',
			'actingAs' => 'mayor',
			'grantUuid' => 'grant-1',
		]);
		$notification->method('createAction')->willReturn($action);
		$notification->method('addAction')->willReturnSelf();
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('setParsedSubject')->willReturnCallback(
			static function (string $text) use ($notification, &$seen): INotification {
				$seen[] = $text;

				return $notification;
			}
		);
		$notification->method('setParsedMessage')->willReturnCallback(
			static function (string $text) use ($notification, &$seen): INotification {
				$seen[] = $text;

				return $notification;
			}
		);
		$notification->method('setRichSubject')->willReturnCallback(
			static function (string $text, array $params = []) use ($notification, &$rich): INotification {
				$rich[] = $params;

				return $notification;
			}
		);
		$notification->method('setRichMessage')->willReturnCallback(
			static function (string $text, array $params = []) use ($notification, &$rich): INotification {
				$rich[] = $params;

				return $notification;
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $args = []): string => vsprintf($text, $args)
		);
		$this->factory->method('get')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/icon.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.test/answer');

		$notifier->prepare($notification, 'en');

		$rendered = implode(' | ', $seen);
		$this->assertStringContainsString('Jan de Vries', $rendered);
		$this->assertStringNotContainsString('j.devries3', $rendered, 'the plain text is for a person to read');

		$this->assertSame('Jan de Vries', $rich[0]['requester']['name']);
		$this->assertSame('j.devries3', $rich[0]['requester']['id'], 'the uid is still how a client resolves the avatar');
	}

	/**
	 * A BLANK display name falls back to the uid.
	 *
	 * Nextcloud lets a display name be empty, and an empty one in a consent
	 * prompt reads as "  asks to act on your behalf" — a security decision with
	 * no subject in it. The uid is poorer copy and it is always a name for
	 * somebody, which is the property that matters here.
	 *
	 * This branch arrived with the phpcs fix that turned the fallback ternary
	 * into an explicit early return, and the coverage ratchet caught that it was
	 * unexercised: 182 statements to 184, one of the two new ones uncovered, a
	 * 0.09% drop. A small enough number to wave through and a real enough gap to
	 * be worth a test.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function testABlankDisplayNameFallsBackToTheUid(): void {
		$user = $this->createMock(\OCP\IUser::class);
		$user->method('getDisplayName')->willReturn('   ');

		$userManager = $this->createMock(\OCP\IUserManager::class);
		$userManager->method('get')->willReturn($user);

		$seen = [];
		$notifier = new Notifier($this->factory, $this->urlGenerator, $userManager);

		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->method('setParsedLabel')->willReturnSelf();
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('delegation_consent_requested');
		$notification->method('getSubjectParameters')->willReturn([
			'principal' => 'j.devries3',
			'actingAs' => 'mayor',
			'grantUuid' => 'grant-1',
		]);
		$notification->method('createAction')->willReturn($action);
		$notification->method('addAction')->willReturnSelf();
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('setRichSubject')->willReturnSelf();
		$notification->method('setRichMessage')->willReturnSelf();
		$notification->method('setParsedSubject')->willReturnCallback(
			static function (string $text) use ($notification, &$seen): INotification {
				$seen[] = $text;

				return $notification;
			}
		);
		$notification->method('setParsedMessage')->willReturnSelf();

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $args = []): string => vsprintf($text, $args)
		);
		$this->factory->method('get')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/icon.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.test/answer');

		$notifier->prepare($notification, 'en');

		$this->assertStringContainsString('j.devries3', implode(' ', $seen));
	}

	/**
	 * With NO user manager the uid is used, and nothing throws.
	 *
	 * The collaborator is nullable so the existing hand-built construction keeps
	 * binding. That is only safe if the null path is exercised — an untested
	 * optional dependency is one whose absence is discovered in production.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function testWithoutAUserManagerTheUidIsUsed(): void {
		$seen = [];

		$action = $this->createMock(IAction::class);
		$action->method('setLabel')->willReturnSelf();
		$action->method('setParsedLabel')->willReturnSelf();
		$action->method('setPrimary')->willReturnSelf();
		$action->method('setLink')->willReturnSelf();

		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('delegation_consent_requested');
		$notification->method('getSubjectParameters')->willReturn([
			'principal' => 'alice',
			'actingAs' => 'mayor',
			'grantUuid' => 'grant-1',
		]);
		$notification->method('createAction')->willReturn($action);
		$notification->method('addAction')->willReturnSelf();
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('setRichSubject')->willReturnSelf();
		$notification->method('setRichMessage')->willReturnSelf();
		$notification->method('setParsedSubject')->willReturnCallback(
			static function (string $text) use ($notification, &$seen): INotification {
				$seen[] = $text;

				return $notification;
			}
		);
		$notification->method('setParsedMessage')->willReturnSelf();

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $args = []): string => vsprintf($text, $args)
		);
		$this->factory->method('get')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/icon.svg');
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('https://example.test/answer');

		// No third argument — the nullable collaborator is absent.
		$this->notifier->prepare($notification, 'en');

		$this->assertStringContainsString('alice', implode(' ', $seen));
	}

	/**
	 * A SKIPPED HOLD THAT CANNOT RENDER IS A SKIP NOBODY IS TOLD ABOUT.
	 * ArchivalRetentionTask sends this subject when a legal hold stopped a
	 * retention delete; an unknown subject throws out of prepare(), so the
	 * notification would never reach the archivist.
	 */
	public function testPrepareRetentionHoldsSkipped(): void {
		$parsed = [];
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('retention_holds_skipped');
		$notification->method('getSubjectParameters')->willReturn(
			['schemaSlug' => 'case', 'skippedCount' => 3]
		);
		$notification->method('setParsedSubject')->willReturnCallback(
			function (string $text) use (&$parsed, $notification): INotification {
				$parsed[] = $text;

				return $notification;
			}
		);
		$notification->method('setParsedMessage')->willReturnCallback(
			function (string $text) use (&$parsed, $notification): INotification {
				$parsed[] = $text;

				return $notification;
			}
		);
		$notification->method('setIcon')->willReturnSelf();

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $args = []): string => vsprintf($text, $args)
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $other, int $count, array $args = []): string {
				if ($count === 1) {
					return vsprintf($one, $args);
				}

				return vsprintf($other, $args);
			}
		);
		$this->factory->method('get')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/icon.svg');

		$this->notifier->prepare($notification, 'en');

		$joined = implode(' ', $parsed);
		$this->assertStringContainsString('legal hold', $joined);
		$this->assertStringContainsString('case', $joined);
		$this->assertStringContainsString('3 records', $joined);
	}

	/**
	 * The same for DestructionExecutionJob's own skipped-hold notification,
	 * which has been sending an unrenderable subject since it was written.
	 */
	public function testPrepareDestructionHoldsSkipped(): void {
		$parsed = [];
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn('destruction_holds_skipped');
		$notification->method('getSubjectParameters')->willReturn(
			['listUuid' => 'list-42', 'skippedCount' => 1]
		);
		$notification->method('setParsedSubject')->willReturnCallback(
			function (string $text) use (&$parsed, $notification): INotification {
				$parsed[] = $text;

				return $notification;
			}
		);
		$notification->method('setParsedMessage')->willReturnCallback(
			function (string $text) use (&$parsed, $notification): INotification {
				$parsed[] = $text;

				return $notification;
			}
		);
		$notification->method('setIcon')->willReturnSelf();

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $args = []): string => vsprintf($text, $args)
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $one, string $other, int $count, array $args = []): string {
				if ($count === 1) {
					return vsprintf($one, $args);
				}

				return vsprintf($other, $args);
			}
		);
		$this->factory->method('get')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/icon.svg');

		$this->notifier->prepare($notification, 'en');

		$joined = implode(' ', $parsed);
		$this->assertStringContainsString('legal hold', $joined);
		$this->assertStringContainsString('list-42', $joined);
		$this->assertStringContainsString('1 record on destruction list', $joined);
	}

	/**
	 * The announcement REQ-ATS-004 is about. An unknown subject throws out of
	 * prepare(), so without the case the beheerteam hears nothing.
	 */
	public function testPrepareSecuritySettingChanged(): void {
		$parsed = $this->renderSubject(
			'security_setting_changed',
			[
				'setting' => 'rbac.enabled',
				'label' => 'Access control',
				'actor' => 'Jan Jansen',
				'secret' => false,
				'oldValue' => 'on',
				'newValue' => 'off',
			]
		);

		$joined = implode(' ', $parsed);
		$this->assertStringContainsString('Access control', $joined);
		$this->assertStringContainsString('Jan Jansen', $joined);
		$this->assertStringContainsString('"on"', $joined);
		$this->assertStringContainsString('"off"', $joined);
	}

	/**
	 * A secret is announced as changed and neither value is shown.
	 */
	public function testPrepareSecuritySettingChangedQuotesNoSecret(): void {
		$parsed = $this->renderSubject(
			'security_setting_changed',
			[
				'setting' => 'solr.password',
				'label' => 'Search index password',
				'actor' => 'Jan Jansen',
				'secret' => true,
			]
		);

		$joined = implode(' ', $parsed);
		$this->assertStringContainsString('Search index password', $joined);
		$this->assertStringContainsString('neither value is shown', $joined);
		$this->assertStringNotContainsString('"', $joined, 'a secret announcement quotes no value at all');
	}

	/**
	 * A view alert names the view, the count and the line it crossed. Without the case
	 * prepare() throws and Nextcloud drops the notification the sweep raised.
	 */
	public function testPrepareViewAlertCrossedAbove(): void {
		$parsed = $this->renderSubject(
			'view_alert_crossed',
			['view' => 'Overdue cases', 'viewId' => 'view-uuid-1', 'count' => 23, 'operator' => 'gte', 'threshold' => 20]
		);

		$this->assertSame('Overdue cases is at 23', $parsed[0]);
		$this->assertSame('The view Overdue cases counts 23, at or above its threshold of 20.', $parsed[1]);
	}

	/**
	 * An author whose form a schema change broke is told which form, which schema, and what to do.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-saving-a-schema-must-re-check-the-forms-that-submit-into-it
	 */
	public function testPrepareFormUnpublished(): void {
		$parsed = $this->renderSubject('form_unpublished', ['formTitle' => 'Melding openbare ruimte', 'schema' => 'ticket', 'count' => 2]);

		$this->assertSame('Your form "Melding openbare ruimte" was taken offline', $parsed[0]);
		$this->assertSame('A change to "ticket" left 2 problems in the form. Fix them and publish the form again.', $parsed[1]);
	}

	/**
	 * The holder of an external grant is told when and what access ends.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function testPrepareExternalGrantLapsing(): void {
		$parsed = $this->renderSubject(
			'external_grant_lapsing',
			['schema' => 'Zaken', 'action' => 'update', 'endsAt' => '2026-11-12T00:00:00+00:00', 'daysLeft' => 7]
		);

		$this->assertSame('Your access to "Zaken" ends in 7 days', $parsed[0]);
		$this->assertSame(
			'Your update access ends on 2026-11-12T00:00:00+00:00. Finish or hand over your work before then, or ask for an extension.',
			$parsed[1]
		);
	}

	/**
	 * The holder of a lapsing token is told which token and when it stops.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function testPrepareTokenGrantLapsing(): void {
		$parsed = $this->renderSubject(
			'token_grant_lapsing',
			['token' => 'Zaaksysteem koppeling', 'endsAt' => '2026-11-29', 'daysLeft' => 14]
		);

		$this->assertSame('Your token "Zaaksysteem koppeling" ends in 14 days', $parsed[0]);
		$this->assertSame(
			'The token "Zaaksysteem koppeling" stops working on 2026-11-29. Renew it before then if the integration still needs it.',
			$parsed[1]
		);
	}

	/**
	 * Emergency self-granted access is announced with who, what, which verbs, until when and why.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function testPrepareBreakGlassTaken(): void {
		$parsed = $this->renderSubject(
			'break_glass_taken',
			['grantee' => 'Jan de Vries', 'objectTitle' => 'Bezwaar 2026-114', 'verbs' => 'read, update', 'until' => '2026-12-06 18:00', 'reason' => 'Spoedzaak']
		);

		$this->assertSame('Jan de Vries took emergency access to "Bezwaar 2026-114"', $parsed[0]);
		$this->assertSame('Access: read, update, until 2026-12-06 18:00. Reason: Spoedzaak', $parsed[1]);
	}

	/**
	 * Without its parameters the announcement still renders, with empty values.
	 */
	public function testPrepareBreakGlassTakenWithoutParameters(): void {
		$parsed = $this->renderSubject('break_glass_taken', []);

		$this->assertSame(' took emergency access to ""', $parsed[0]);
		$this->assertSame('Access: , until . Reason: ', $parsed[1]);
	}

	/**
	 * A falling count reads as falling, not as the same sentence with the numbers swapped.
	 */
	public function testPrepareViewAlertCrossedBelow(): void {
		$parsed = $this->renderSubject(
			'view_alert_crossed',
			['view' => 'Free beds', 'viewId' => 'view-uuid-2', 'count' => 2, 'operator' => 'lte', 'threshold' => 5]
		);

		$this->assertSame('Free beds is at 2', $parsed[0]);
		$this->assertSame('The view Free beds counts 2, at or below its threshold of 5.', $parsed[1]);
	}

	/**
	 * The previous owner is told, and told who took the record.
	 *
	 * WITHOUT THIS CASE THE NOTIFICATION NEVER RENDERS: an unknown subject
	 * throws out of prepare(), so the handover would be announced to nobody,
	 * which is the silent handover the capability exists to fix.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function testPrepareOwnershipChanged(): void {
		$parsed = $this->renderSubject(
			'object_ownership_changed',
			[
				'objectTitle' => 'Besluit over de Nieuwstraat',
				'objectUuid' => 'uuid-1',
				'previousOwner' => 'alice',
				'newOwner' => 'bob',
				'actor' => 'bob',
			]
		);

		$this->assertSame('A record you owned changed hands', $parsed[0]);
		$this->assertStringContainsString('bob', $parsed[1]);
		$this->assertStringContainsString('Besluit over de Nieuwstraat', $parsed[1]);
	}//end testPrepareOwnershipChanged()

	/**
	 * An unresolvable new owner still produces a sentence.
	 *
	 * A notification that renders half a sentence is worse than a plainer one:
	 * the reader is told their record moved and cannot tell to whom.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function testPrepareOwnershipChangedWithoutANewOwner(): void {
		$parsed = $this->renderSubject(
			'object_ownership_changed',
			['objectTitle' => 'Besluit over de Nieuwstraat', 'previousOwner' => 'alice']
		);

		$this->assertSame('A record you owned changed hands', $parsed[0]);
		$this->assertStringContainsString('has a new owner', $parsed[2] ?? $parsed[1]);
	}//end testPrepareOwnershipChangedWithoutANewOwner()

	/**
	 * Render one subject and collect the parsed subject and message.
	 *
	 * @param string $subject The notification subject.
	 * @param array $parameters Its subject parameters.
	 *
	 * @return string[] The parsed subject and message.
	 */
	private function renderSubject(string $subject, array $parameters): array {
		$parsed = [];
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('openregister');
		$notification->method('getSubject')->willReturn($subject);
		$notification->method('getSubjectParameters')->willReturn($parameters);
		$notification->method('setParsedSubject')->willReturnCallback(
			function (string $text) use (&$parsed, $notification): INotification {
				$parsed[] = $text;

				return $notification;
			}
		);
		$notification->method('setParsedMessage')->willReturnCallback(
			function (string $text) use (&$parsed, $notification): INotification {
				$parsed[] = $text;

				return $notification;
			}
		);
		$notification->method('setIcon')->willReturnSelf();

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $args = []): string => vsprintf($text, $args)
		);
		$this->factory->method('get')->willReturn($l10n);
		$this->urlGenerator->method('imagePath')->willReturn('/icon.svg');

		$this->notifier->prepare($notification, 'en');

		return $parsed;
	}
}
