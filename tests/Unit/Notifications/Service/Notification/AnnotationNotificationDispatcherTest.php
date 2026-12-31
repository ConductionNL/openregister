<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Db\NotificationDispatchLogMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCA\OpenRegister\Notifications\Service\Notification\ChannelSet;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchGates;
use OCA\OpenRegister\Notifications\Service\Notification\AppIntegrations;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryLedger;
use OCA\OpenRegister\Notifications\Service\Notification\RuleAudience;
use OCA\OpenRegister\Notifications\Service\Notification\AudienceContext;
use OCA\OpenRegister\Notifications\Service\Notification\MessageRendering;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchThrottle;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryHold;
use OCA\OpenRegister\Notifications\Service\Notification\NcNotificationSender;
use OCA\OpenRegister\Notifications\Service\Notification\TalkSender;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationPreferenceService;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientResolverInterface;
use OCA\OpenRegister\Notifications\Service\Party\PartyMessage;
use OCA\OpenRegister\Notifications\Service\Party\PartyNotificationService;
use OCA\OpenRegister\Service\Notification\MailingRequest;
use OCA\OpenRegister\Service\Notification\ReferencedAddressNotifier;
use OCA\OpenRegister\Service\Notification\ReferenceOrigin;
use OCA\OpenRegister\Service\Notification\ReferencedAddressNotifierInterface;
use OCA\OpenRegister\Notifications\Service\Notification\EmailSender;
use OCP\Activity\IManager as IActivityManager;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IServerContainer;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Verifies the dispatcher's persistent-webhook escape: when
 * webhook.persistent is true, the inline POST is skipped because
 * a Webhook entity (created by NotificationsAnnotationInstaller)
 * is delivering through the standard pipeline. Without this skip,
 * each event would double-fire.
 */
class AnnotationNotificationDispatcherTest extends TestCase {

	private SchemaMapper&MockObject $schemaMapper;

	private INotificationManager&MockObject $notificationManager;

	private LoggerInterface&MockObject $logger;

	private IGroupManager&MockObject $groupManager;

	private IUserManager&MockObject $userManager;

	private IMailer&MockObject $mailer;

	private IActivityManager&MockObject $activityManager;

	private IClientService&MockObject $httpClient;

	private IServerContainer&MockObject $serverContainer;

	/**
	 * Services the dispatcher resolves via the server container, keyed by id.
	 * Seeded with an IConfig mock; tests using expression resolvers add their
	 * resolver under its DI tag here (the dispatcher calls
	 * IServerContainer::get($tag) — \OC::$server registrations don't reach the mock).
	 *
	 * @var array<string, mixed>
	 */
	private array $serverServices = [];

	protected function setUp(): void {
		parent::setUp();
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->notificationManager = $this->createMock(INotificationManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->mailer = $this->createMock(IMailer::class);
		$this->activityManager = $this->createMock(IActivityManager::class);
		$this->httpClient = $this->createMock(IClientService::class);
		$this->serverContainer = $this->createMock(IServerContainer::class);

		// emitTalk()/emitWebhook() resolve the local base URL via the server
		// container when no IConfig was injected, and resolveExpressionRecipients()
		// resolves the recipient resolver via IServerContainer::get($tag). Route
		// both through $this->serverServices: an IConfig mock by default, plus
		// whatever a test registers under a tag.
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $default ?? 'http://localhost'
		);
		$this->serverServices[IConfig::class] = $config;
		$this->serverContainer->method('get')->willReturnCallback(
			fn (string $id): mixed => $this->serverServices[$id] ?? null
		);

		// F05 added a `userExists` guard to every recipient-uid path.
		// PHPUnit's default `bool` return on an unstubbed mock is `false`,
		// which would silently drop every recipient and break every emit
		// assertion below. Stub a callback that returns true for any uid
		// EXCEPT the literal `ghost-uid` sentinel, so the negative path
		// (testFieldRecipientDroppedWhenUidNotFound) can exercise the
		// drop branch without rebuilding the user-manager mock.
		$this->userManager->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => $uid !== 'ghost-uid'
		);
	}//end setUp()

	public function testInlinePostSkippedWhenWebhookPersistent(): void {
		$schema = $this->schemaWithNotification(
			[
				'persistent-hook' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['webhook'],
					'webhook' => [
						'persistent' => true,
						'url' => 'https://example.com/hooks/x',
					],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'persistent only',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		// The persistent path goes through the WebhookService pipeline,
		// so the dispatcher must NOT instantiate an HTTP client.
		$this->httpClient->expects($this->never())->method('newClient');

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($this->object($schema), 'updated');
	}//end testInlinePostSkippedWhenWebhookPersistent()

	public function testTalkChannelPostsOnceWithToken(): void {
		$schema = $this->schemaWithNotification(
			[
				'talkOnly' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['talk'],
					'talk' => ['token' => 'abc123'],
					'recipients' => [['kind' => 'users', 'users' => ['admin', 'bob']]],
					'subject' => 'hello {{title}}',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$captured = null;
		$client = $this->createMock(IClient::class);
		$client->expects($this->once())
			->method('post')
			->willReturnCallback(
				function (string $url, array $opts) use (&$captured) {
					$captured = ['url' => $url, 'opts' => $opts];
					return $this->createMock(\OCP\Http\Client\IResponse::class);
				}
			);

		// Talk is one-shot per dispatch — even with two recipients, exactly
		// one HTTP client gets created (the chat post itself).
		$this->httpClient->expects($this->once())->method('newClient')->willReturn($client);

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($this->object($schema), 'updated');

		$this->assertStringContainsString('/ocs/v2.php/apps/spreed/api/v1/chat/abc123', $captured['url']);
		$this->assertSame('hello demo', $captured['opts']['body']['message']);
		$this->assertSame('bots', $captured['opts']['body']['actorType']);
	}//end testTalkChannelPostsOnceWithToken()

	public function testTalkChannelSilentWhenTokenMissing(): void {
		$schema = $this->schemaWithNotification(
			[
				'talkNoToken' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['talk'],
					// No `talk` block at all.
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'hi',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		// Missing token should fail silent — no HTTP traffic, no exception.
		$this->httpClient->expects($this->never())->method('newClient');

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($this->object($schema), 'updated');
	}//end testTalkChannelSilentWhenTokenMissing()

	public function testObjectAclManageReturnsOwnerOnly(): void {
		$schema = $this->schemaWithNotification(
			[
				'aclManage' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'object-acl', 'permission' => 'manage']],
					'subject' => 'managers ping',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$object = $this->object($schema);
		$object->setOwner('alice');
		$object->setGroups(['readers']);

		// Manage permission must NOT include groups — read-only would
		// get pinged on every change otherwise.
		$this->groupManager->expects($this->never())->method('get');

		$delivered = [];
		$this->expectNotificationManagerCalls($delivered);

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($object, 'updated');

		$this->assertSame(['alice'], $delivered);
	}//end testObjectAclManageReturnsOwnerOnly()

	public function testObjectAclReadIncludesOwnerAndGroupMembers(): void {
		$schema = $this->schemaWithNotification(
			[
				'aclRead' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'object-acl', 'permission' => 'read']],
					'subject' => 'readers ping',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$object = $this->object($schema);
		$object->setOwner('alice');
		$object->setGroups(['readers']);

		$bob = $this->createMock(IUser::class);
		$bob->method('getUID')->willReturn('bob');
		$carol = $this->createMock(IUser::class);
		$carol->method('getUID')->willReturn('carol');

		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn([$bob, $carol]);
		$this->groupManager->method('get')->with('readers')->willReturn($group);

		$delivered = [];
		$this->expectNotificationManagerCalls($delivered);

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($object, 'updated');

		$this->assertEqualsCanonicalizing(['alice', 'bob', 'carol'], $delivered);
	}//end testObjectAclReadIncludesOwnerAndGroupMembers()

	public function testExpressionResolverReceivesObjectAndContext(): void {
		// Register a resolver under a DI tag the dispatcher resolves via
		// IServerContainer::get($tag).
		$resolver = new class implements RecipientResolverInterface {

			public ?ObjectEntity $sawObject = null;

			public array $sawContext = [];

			public function resolve(ObjectEntity $object, array $context): array {
				$this->sawObject = $object;
				$this->sawContext = $context;
				return ['eve', 'frank'];
			}//end resolve()
		};
		$tag = 'OCA\\Test\\DummyResolver_' . bin2hex(random_bytes(4));
		$this->serverServices[$tag] = $resolver;

		$schema = $this->schemaWithNotification(
			[
				'expr' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'expression', 'resolver' => $tag]],
					'subject' => 'expression ping',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$object = $this->object($schema);

		$delivered = [];
		$this->expectNotificationManagerCalls($delivered);

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($object, 'updated', ['action' => 'close']);

		$this->assertSame(['eve', 'frank'], $delivered);
		$this->assertSame($object->getUuid(), $resolver->sawObject?->getUuid());
		$this->assertSame('close', $resolver->sawContext['action'] ?? null);
	}//end testExpressionResolverReceivesObjectAndContext()

	public function testExpressionResolverFailsClosedOnInterfaceMismatch(): void {
		$tag = 'OCA\\Test\\BadResolver_' . bin2hex(random_bytes(4));
		$this->serverServices[$tag] = new \stdClass();

		$schema = $this->schemaWithNotification(
			[
				'badExpr' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'expression', 'resolver' => $tag]],
					'subject' => 'should never deliver',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		// No INotification should be queued because there are no recipients.
		$this->notificationManager->expects($this->never())->method('createNotification');
		$this->logger->expects($this->atLeastOnce())->method('warning');

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($this->object($schema), 'updated');
	}//end testExpressionResolverFailsClosedOnInterfaceMismatch()

	public function testExpressionResolverFailsClosedOnMissingService(): void {
		$schema = $this->schemaWithNotification(
			[
				'missingExpr' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'expression', 'resolver' => 'OCA\\Test\\NotRegistered']],
					'subject' => 'should never deliver',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$this->notificationManager->expects($this->never())->method('createNotification');
		$this->logger->expects($this->atLeastOnce())->method('warning');

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($this->object($schema), 'updated');
	}//end testExpressionResolverFailsClosedOnMissingService()

	public function testInlinePostFiresWhenWebhookNotPersistent(): void {
		$schema = $this->schemaWithNotification(
			[
				'inline-hook' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['webhook'],
					'webhook' => [
						'url' => 'https://93.184.215.14/hooks/x',
					],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'inline',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$client = $this->createMock(IClient::class);
		$client->expects($this->once())->method('request');
		$this->httpClient->expects($this->once())->method('newClient')->willReturn($client);

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($this->object($schema), 'updated');
	}//end testInlinePostFiresWhenWebhookNotPersistent()

	/**
	 * A rule naming `webhook.urlField` posts to the URL the object carries.
	 *
	 * @return void
	 */
	public function testAWebhookUrlFieldPostsToTheObjectsUrl(): void {
		$schema = $this->schemaWithNotification(
			notifications: [
				'outcomeDecided' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['webhook'],
					'webhook' => ['urlField' => 'outcomeCallbackUrl'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'decided',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$client = $this->createMock(IClient::class);
		$client->expects($this->once())->method('request')
			->with('POST', 'https://93.184.215.14/callbacks/decision-1', $this->callback(static fn (array $options): bool => ($options['json']['notification'] ?? null) === 'outcomeDecided'));
		$this->httpClient->expects($this->once())->method('newClient')->willReturn($client);

		$object = $this->object(schema: $schema);
		$object->setObject(['title' => 'demo', 'outcomeCallbackUrl' => ' https://93.184.215.14/callbacks/decision-1 ']);
		$this->makeDispatcher()->dispatch($object, 'updated');
	}//end testAWebhookUrlFieldPostsToTheObjectsUrl()

	/**
	 * Object values a URL field must refuse.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function badUrlFieldValues(): array {
		return ['absent' => [null], 'empty' => [''], 'not a url' => ['not a url'], 'not a string' => [['https://93.184.215.14/x']]];
	}//end badUrlFieldValues()

	/**
	 * An object whose URL field is empty, malformed or not a string gets no call,
	 * even when the rule also names a fixed url, and the reason is logged.
	 *
	 * @param mixed $value The object's URL field.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('badUrlFieldValues')]
	public function testAnEmptyOrMalformedUrlFieldSendsNothingAndLogsWhy(mixed $value): void {
		$schema = $this->schemaWithNotification(
			notifications: [
				'outcomeDecided' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['webhook'],
					'webhook' => ['urlField' => 'outcomeCallbackUrl', 'url' => 'https://93.184.215.14/rule-url'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'decided',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->httpClient->expects($this->never())->method('newClient');
		$this->logger->expects($this->atLeastOnce())->method('info')
			->with($this->stringContains('webhook url field outcomeCallbackUrl missing or malformed on the object'));

		$object = $this->object(schema: $schema);
		$object->setObject(['title' => 'demo', 'outcomeCallbackUrl' => $value]);
		$this->makeDispatcher()->dispatch($object, 'updated');
	}//end testAnEmptyOrMalformedUrlFieldSendsNothingAndLogsWhy()

	/**
	 * A webhook to a scheme other than http or https is not sent.
	 *
	 * @return void
	 */
	public function testInlinePostToAnotherSchemeIsNotSent(): void {
		$schema = $this->schemaWithNotification(
			notifications: [
				'inline-hook' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['webhook'],
					'webhook' => ['url' => 'ftp://93.184.215.14/hooks/x'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'inline',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$this->httpClient->expects($this->never())->method('newClient');

		$this->makeDispatcher()->dispatch($this->object(schema: $schema), 'updated');
	}//end testInlinePostToAnotherSchemeIsNotSent()

	/**
	 * The target is checked by Nextcloud's client at connect time, on the address it calls.
	 *
	 * @return void
	 */
	public function testInlinePostLeavesTheAddressCheckToTheNextcloudClient(): void {
		$schema = $this->schemaWithNotification(
			notifications: [
				'inline-hook' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['webhook'],
					'webhook' => ['url' => 'http://169.254.169.254/latest/meta-data'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'inline',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$calls = [];
		$client = $this->createMock(IClient::class);
		$client->method('request')->willReturnCallback(
			static function (string $method, string $url, array $opts) use (&$calls) {
				$calls[] = ['url' => $url, 'options' => $opts];
				throw new \OCP\Http\Client\LocalServerException('Host "169.254.169.254" violates local access rules');
			}
		);
		$this->httpClient->method('newClient')->willReturn($client);

		$this->makeDispatcher()->dispatch($this->object(schema: $schema), 'updated');

		$this->assertCount(1, $calls);
		$this->assertSame('http://169.254.169.254/latest/meta-data', $calls[0]['url']);
		$this->assertSame(['allow_local_address' => false], ($calls[0]['options']['nextcloud'] ?? null));
		$this->assertFalse(($calls[0]['options']['allow_redirects'] ?? null));
	}//end testInlinePostLeavesTheAddressCheckToTheNextcloudClient()

	public function testInlinePostDoesNotFollowRedirects(): void {
		$schema = $this->schemaWithNotification(
			[
				'inline-hook' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['webhook'],
					'webhook' => ['url' => 'https://93.184.215.14/hooks/x'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'inline',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$options = null;
		$client = $this->createMock(IClient::class);
		$client->method('request')->willReturnCallback(
			function (string $method, string $url, array $opts) use (&$options) {
				$options = $opts;
				return $this->createMock(\OCP\Http\Client\IResponse::class);
			}
		);
		$this->httpClient->method('newClient')->willReturn($client);

		$this->makeDispatcher()->dispatch($this->object($schema), 'updated');

		$this->assertFalse($options['allow_redirects'] ?? null);
	}//end testInlinePostDoesNotFollowRedirects()

	// ====================================================================
	// NL/EN i18n — Open spec item:
	// "Notification messages MUST support i18n in Dutch and English."
	// ====================================================================
	public function testPerLocaleSubjectRendersDutchForDutchUser(): void {
		$schema = $this->schemaWithNotification(
			[
				'localized' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['nl-user']]],
					'subject' => [
						'nl' => 'Object {{title}} bijgewerkt',
						'en' => 'Object {{title}} updated',
					],
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')
			->willReturnMap(
				[
					['nl-user', 'core', 'lang', '', 'nl_NL'],
				]
			);

		$captured = [];
		$this->captureNotificationSubjects($captured);

		$dispatcher = $this->makeDispatcher(config: $config);
		$dispatcher->dispatch($this->object($schema), 'updated');

		$this->assertCount(1, $captured);
		$this->assertSame('Object demo bijgewerkt', $captured[0]['_text']);
	}//end testPerLocaleSubjectRendersDutchForDutchUser()

	/**
	 * An e-mail rule mails a Dutch recipient in Dutch: subject and plain body.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md
	 */
	public function testAnEmailToADutchUserIsWrittenInDutch(): void {
		$schema = $this->schemaWithNotification(
			[
				'localized-mail' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['email'],
					'recipients' => [['kind' => 'users', 'users' => ['nl-user']]],
					'subject' => [
						'nl' => 'Object {{title}} bijgewerkt',
						'en' => 'Object {{title}} updated',
					],
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $default ?? 'http://localhost'
		);
		$config->method('getUserValue')->willReturnMap(
			[
				['nl-user', 'core', 'lang', '', 'nl_NL'],
			]
		);

		$this->userManager->method('get')->willReturnCallback(
			function (string $uid) {
				$user = $this->createMock(IUser::class);
				$user->method('getEMailAddress')->willReturn($uid . '@zuiddrecht.example');
				$user->method('getDisplayName')->willReturn($uid);
				return $user;
			}
		);
		$mails = [];
		$this->mailer->method('createMessage')->willReturnCallback(
			function () use (&$mails) {
				$index   = count($mails);
				$mails[] = [];
				$message = $this->createMock(\OCP\Mail\IMessage::class);
				$message->method('setTo')->willReturnSelf();
				$message->method('setSubject')->willReturnCallback(
					function (string $subject) use ($message, &$mails, $index) {
						$mails[$index]['subject'] = $subject;
						return $message;
					}
				);
				$message->method('setPlainBody')->willReturnCallback(
					function (string $body) use ($message, &$mails, $index) {
						$mails[$index]['body'] = $body;
						return $message;
					}
				);
				return $message;
			}
		);

		$this->makeDispatcher(config: $config)->dispatch($this->object($schema), 'updated');

		$this->assertCount(1, $mails);
		$this->assertSame('Object demo bijgewerkt', $mails[0]['subject']);
		$this->assertStringContainsString('bijgewerkt', $mails[0]['body']);
		$this->assertStringNotContainsString('updated', $mails[0]['body']);
	}//end testAnEmailToADutchUserIsWrittenInDutch()

	public function testPerLocaleSubjectRendersEnglishForEnglishUser(): void {
		$schema = $this->schemaWithNotification(
			[
				'localized' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['en-user']]],
					'subject' => [
						'nl' => 'Object {{title}} bijgewerkt',
						'en' => 'Object {{title}} updated',
					],
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')
			->willReturnMap(
				[
					['en-user', 'core', 'lang', '', 'en'],
				]
			);

		$captured = [];
		$this->captureNotificationSubjects($captured);

		$dispatcher = $this->makeDispatcher(config: $config);
		$dispatcher->dispatch($this->object($schema), 'updated');

		$this->assertSame('Object demo updated', $captured[0]['_text']);
	}//end testPerLocaleSubjectRendersEnglishForEnglishUser()

	public function testPerLocaleSubjectFallsBackToDefaultLocaleWhenUserHasNoPreference(): void {
		// User has no `core.lang` set → fall back to defaultLocale, not
		// the first declared locale.
		$schema = $this->schemaWithNotification(
			[
				'localized' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['unknown']]],
					'subject' => [
						'defaultLocale' => 'en',
						'nl' => 'NL fallback',
						'en' => 'EN default',
					],
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn('');

		$captured = [];
		$this->captureNotificationSubjects($captured);

		$dispatcher = $this->makeDispatcher(config: $config);
		$dispatcher->dispatch($this->object($schema), 'updated');

		$this->assertSame('EN default', $captured[0]['_text']);
	}//end testPerLocaleSubjectFallsBackToDefaultLocaleWhenUserHasNoPreference()

	public function testLegacyStringSubjectStillRenders(): void {
		// Backwards compatibility: string subject still works without
		// any IConfig involvement.
		$schema = $this->schemaWithNotification(
			[
				'legacy' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'plain {{title}}',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$captured = [];
		$this->captureNotificationSubjects($captured);

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($this->object($schema), 'updated');

		$this->assertSame('plain demo', $captured[0]['_text']);
	}//end testLegacyStringSubjectStillRenders()

	public function testExplicitMessageRendersAsLocalisedBody(): void {
		// An explicit per-locale `message` becomes the notification body
		// (`_message`), localised + interpolated like the subject, and is
		// distinct from the title (`_text`).
		$schema = $this->schemaWithNotification(
			[
				'withBody' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['nl-user']]],
					'subject' => [
						'nl' => 'Titel {{title}}',
						'en' => 'Title {{title}}',
					],
					'message' => [
						'nl' => 'Body voor {{title}}',
						'en' => 'Body for {{title}}',
					],
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')
			->willReturnMap(
				[
					['nl-user', 'core', 'lang', '', 'nl_NL'],
				]
			);

		$captured = [];
		$this->captureNotificationSubjects($captured);

		$dispatcher = $this->makeDispatcher(config: $config);
		$dispatcher->dispatch($this->object($schema), 'updated');

		$this->assertCount(1, $captured);
		$this->assertSame('Titel demo', $captured[0]['_text']);
		$this->assertSame('Body voor demo', $captured[0]['_message']);
	}//end testExplicitMessageRendersAsLocalisedBody()

	public function testAutoDerivedBodyWhenActionsButNoMessage(): void {
		// No `message` but a declared `actions[]` → the engine composes a
		// default body "Open in {AppName}." using the originApp display name.
		$schema = $this->schemaWithNotification(
			[
				'autoBody' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'originApp' => 'opentalk',
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'Incoming call from {{title}}',
					'actions' => [
						[
							'label' => ['en' => 'Answer'],
							'target' => ['kind' => 'url', 'href' => 'https://example.test/call'],
						],
					],
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppInfo')->willReturn(['name' => 'OpenTalk']);

		$captured = [];
		$this->captureNotificationSubjects($captured);

		$dispatcher = $this->makeDispatcher(appManager: $appManager);
		$dispatcher->dispatch($this->object($schema), 'updated');

		$this->assertCount(1, $captured);
		$this->assertSame('Incoming call from demo', $captured[0]['_text']);
		$this->assertSame('Open in OpenTalk.', $captured[0]['_message']);
	}//end testAutoDerivedBodyWhenActionsButNoMessage()

	public function testEmptyBodyWhenNeitherMessageNorActions(): void {
		// Back-compat: no `message` and no `actions` → empty body.
		$schema = $this->schemaWithNotification(
			[
				'plain' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'Plain {{title}}',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$captured = [];
		$this->captureNotificationSubjects($captured);

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($this->object($schema), 'updated');

		$this->assertCount(1, $captured);
		$this->assertSame('Plain demo', $captured[0]['_text']);
		$this->assertSame('', $captured[0]['_message']);
	}//end testEmptyBodyWhenNeitherMessageNorActions()

	public function testWebhookBroadcastUsesDefaultLocaleNotRecipientLocale(): void {
		// Webhook is fired once per dispatch — recipients' locales
		// differ but the broadcast uses the spec's default.
		$schema = $this->schemaWithNotification(
			[
				'broadcast' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['webhook'],
					'webhook' => ['url' => 'https://93.184.215.14/h'],
					'recipients' => [['kind' => 'users', 'users' => ['nl-user', 'en-user']]],
					'subject' => [
						'defaultLocale' => 'en',
						'nl' => 'NL broadcast',
						'en' => 'EN broadcast',
					],
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$captured = null;
		$client = $this->createMock(IClient::class);
		$client->method('request')
			->willReturnCallback(
				function (string $method, string $url, array $opts) use (&$captured) {
					$captured = $opts;
					return $this->createMock(\OCP\Http\Client\IResponse::class);
				}
			);
		$this->httpClient->method('newClient')->willReturn($client);

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($this->object($schema), 'updated');

		$this->assertNotNull($captured);
		$payload = $captured['json'] ?? [];
		$this->assertIsArray($payload);
		$this->assertSame('EN broadcast', $payload['subject'] ?? null);
	}//end testWebhookBroadcastUsesDefaultLocaleNotRecipientLocale()

	public function testOrganisationGateBlocksWhenOrgsDoNotMatch(): void {
		// Rule pinned to org-A — object lives in org-B → no dispatch.
		$schema = $this->schemaWithNotification(
			[
				'pinnedToA' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'pinned',
					'organisation' => 'org-A',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		// No notify() call when the gate blocks.
		$this->notificationManager->expects($this->never())->method('createNotification');

		$object = $this->object($schema);
		$object->setOrganisation('org-B');

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($object, 'updated');
	}//end testOrganisationGateBlocksWhenOrgsDoNotMatch()

	public function testOrganisationGateAllowsWhenOrgsMatch(): void {
		$schema = $this->schemaWithNotification(
			[
				'pinnedToA' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'pinned',
					'organisation' => 'org-A',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$delivered = [];
		$this->expectNotificationManagerCalls($delivered);
		$this->notificationManager->expects($this->once())->method('notify');

		$object = $this->object($schema);
		$object->setOrganisation('org-A');

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($object, 'updated');

		$this->assertSame(['admin'], $delivered);
	}//end testOrganisationGateAllowsWhenOrgsMatch()

	public function testOrganisationGateAllowsWhenObjectOrgInDeclaredArray(): void {
		$schema = $this->schemaWithNotification(
			[
				'pinnedToAB' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'pinned-multi',
					'organisation' => ['org-A', 'org-B'],
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$delivered = [];
		$this->expectNotificationManagerCalls($delivered);
		$this->notificationManager->expects($this->once())->method('notify');

		$object = $this->object($schema);
		$object->setOrganisation('org-B');

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($object, 'updated');

		$this->assertSame(['admin'], $delivered);
	}//end testOrganisationGateAllowsWhenObjectOrgInDeclaredArray()

	public function testOrganisationGateBlocksUntenantedObjectsByDefault(): void {
		// Object has no organisation set → org-pinned rules MUST NOT
		// fire (would otherwise leak cross-tenant for legacy un-tenanted
		// data). Closes the spec's "fail closed" intent.
		$schema = $this->schemaWithNotification(
			[
				'pinnedToA' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'pinned',
					'organisation' => 'org-A',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$this->notificationManager->expects($this->never())->method('createNotification');

		$object = $this->object($schema);
		// Note: no setOrganisation() call → null/empty.
		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($object, 'updated');
	}//end testOrganisationGateBlocksUntenantedObjectsByDefault()

	public function testNoOrganisationGateLeavesDispatchUnchanged(): void {
		// Without a `organisation` field on the rule, dispatch happens
		// for any object regardless of organisation — guarantees the
		// new field is fully opt-in and back-compat is preserved.
		$schema = $this->schemaWithNotification(
			[
				'unpinned' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'global',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$delivered = [];
		$this->expectNotificationManagerCalls($delivered);
		$this->notificationManager->expects($this->once())->method('notify');

		$object = $this->object($schema);
		$object->setOrganisation('any-org');

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($object, 'updated');

		$this->assertSame(['admin'], $delivered);
	}//end testNoOrganisationGateLeavesDispatchUnchanged()

	// ====================================================================
	// Idempotency-key deduplication
	// "The notification engine MUST deduplicate dispatches by
	// (notification_slug, resolved_idempotency_key) over a configurable
	// window (default 24 h)."
	// ====================================================================

	public function testFirstDispatchWithIdempotencyKeySendsAndLogs(): void {
		// First dispatch: the log mapper reports no duplicate → notify()
		// fires and record() is called once.
		$schema = $this->schemaWithNotification(
			[
				'reminderT30' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['learner1']]],
					'subject' => 'Reminder T-30',
					'idempotencyKey' => '${@self.uuid}-T30-${@self.dueDate}',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$logMapper = $this->createMock(NotificationDispatchLogMapper::class);
		// No duplicate exists — first dispatch.
		$logMapper->method('isDuplicate')->willReturn(false);
		$logMapper->expects($this->once())->method('record');

		$this->notificationManager->expects($this->once())->method('notify');

		$object = $this->object($schema);
		$object->setObject(['title' => 'demo', 'dueDate' => '2026-06-01']);

		$dispatcher = $this->makeDispatcher(dispatchLogMapper: $logMapper);
		$dispatcher->dispatch($object, 'updated');
	}//end testFirstDispatchWithIdempotencyKeySendsAndLogs()

	public function testSecondDispatchWithSameKeyIsSkipped(): void {
		// Second dispatch: the dispatcher uses claim-first semantics — record()
		// throws DuplicateDispatchException when the unique (slug, key, window)
		// index conflicts. notify() must never fire when the claim is rejected.
		$schema = $this->schemaWithNotification(
			[
				'reminderT30' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['learner1']]],
					'subject' => 'Reminder T-30',
					'idempotencyKey' => '${@self.uuid}-T30-${@self.dueDate}',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$logMapper = $this->createMock(NotificationDispatchLogMapper::class);
		// Concurrent dispatcher / prior dispatch already holds the (slug, key)
		// slot — record() throws DuplicateDispatchException and dispatch must abort.
		$logMapper->method('record')->willThrowException(
			new \OCA\OpenRegister\Notifications\Db\DuplicateDispatchException('duplicate (slug, key)')
		);

		$this->notificationManager->expects($this->never())->method('notify');
		$this->logger->expects($this->atLeastOnce())->method('info');

		$object = $this->object($schema);
		$object->setObject(['title' => 'demo', 'dueDate' => '2026-06-01']);

		$dispatcher = $this->makeDispatcher(dispatchLogMapper: $logMapper);
		$dispatcher->dispatch($object, 'updated');
	}//end testSecondDispatchWithSameKeyIsSkipped()

	public function testDispatchWithoutIdempotencyKeyNeverConsultsLog(): void {
		// Rules without an idempotencyKey must never touch the dispatch log.
		$schema = $this->schemaWithNotification(
			[
				'noKey' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'no key rule',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$logMapper = $this->createMock(NotificationDispatchLogMapper::class);
		$logMapper->expects($this->never())->method('isDuplicate');
		$logMapper->expects($this->never())->method('record');

		$this->notificationManager->expects($this->once())->method('notify');

		$dispatcher = $this->makeDispatcher(dispatchLogMapper: $logMapper);
		$dispatcher->dispatch($this->object($schema), 'updated');
	}//end testDispatchWithoutIdempotencyKeyNeverConsultsLog()

	public function testFieldRecipientDroppedWhenUidDoesNotExist(): void {
		// F05 contract: when a `field` recipient resolves to a uid that
		// IUserManager::userExists() rejects (typo, deleted user,
		// attacker-supplied admin uid via writable object data), the
		// recipient is dropped *before* any emit fires. This pins the
		// F05 guard against accidental regressions and gives the F05
		// change explicit negative-path coverage.
		$schema = $this->schemaWithNotification(
			[
				'fieldRule' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'field', 'field' => 'assignee']],
					'subject' => 'ping {{title}}',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		// The object's `assignee` field carries the sentinel uid that
		// setUp() stubs to NOT exist. Without F05, the dispatcher would
		// emit to that uid; with F05, the recipient list ends up empty
		// and notify() never fires.
		$object = $this->object($schema);
		$object->setObject(['title' => 'demo', 'assignee' => 'ghost-uid']);

		$this->notificationManager->expects($this->never())->method('notify');

		$dispatcher = $this->makeDispatcher();
		$dispatcher->dispatch($object, 'updated');
	}//end testFieldRecipientDroppedWhenUidDoesNotExist()

	public function testPreferenceGateSkipsRecipientWithOffOverride(): void {
		// Per-recipient merged-preference gate: jan turned the notification
		// off, piet has no override → only piet receives it. Proves overrides
		// are isolated per recipient and fall through to the schema default.
		$schema = $this->schemaWithNotification(
			[
				'r1' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['jan', 'piet']]],
					'subject' => 'demo',
					'enabled' => true,
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		// IConfig: jan has an "off" override for (s, r1); piet has none.
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $default ?? 'http://localhost'
		);
		$config->method('getUserValue')->willReturnCallback(
			static function (string $uid, string $app, string $key, mixed $default = '') {
				if ($uid === 'jan' && $key === 'notification_pref/s/r1') {
					return '{"enabled":false}';
				}
				return $default;
			}
		);

		$prefs = new NotificationPreferenceService($config, $this->schemaMapper, $this->logger);

		$delivered = [];
		$this->expectNotificationManagerCalls($delivered);

		$dispatcher = $this->makeDispatcher(config: $config, preferenceService: $prefs);
		$dispatcher->dispatch($this->object($schema), 'updated');

		$this->assertSame(['piet'], $delivered);
	}//end testPreferenceGateSkipsRecipientWithOffOverride()

	/**
	 * An opt-in e-mail reaches only the recipient who switched it on; the
	 * other still gets the Nextcloud notification and no mail.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-declare-a-channel-that-is-off-until-someone-switches-it-on
	 */
	public function testOptInEmailReachesOnlyWhoSwitchedItOn(): void {
		$schema = $this->schemaWithNotification(
			[
				'r1' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'optInChannels' => ['email'],
					'recipients' => [['kind' => 'users', 'users' => ['jan', 'piet']]],
					'subject' => 'demo',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $default ?? 'http://localhost'
		);
		$config->method('getUserValue')->willReturnCallback(
			static function (string $uid, string $app, string $key, mixed $default = '') {
				if ($uid === 'jan' && $key === 'notification_pref/s/r1') {
					return '{"enabled":true,"channels":["nc-notification","email"]}';
				}
				return $default;
			}
		);

		$this->userManager->method('get')->willReturnCallback(
			function (string $uid) {
				$user = $this->createMock(IUser::class);
				$user->method('getEMailAddress')->willReturn($uid . '@zuiddrecht.example');
				$user->method('getDisplayName')->willReturn($uid);
				return $user;
			}
		);
		$mailedTo = [];
		$this->mailer->method('createMessage')->willReturnCallback(
			function () use (&$mailedTo) {
				$message = $this->createMock(\OCP\Mail\IMessage::class);
				$message->method('setTo')->willReturnCallback(
					function (array $to) use ($message, &$mailedTo) {
						$mailedTo = array_merge($mailedTo, array_keys($to));
						return $message;
					}
				);
				$message->method('setSubject')->willReturnSelf();
				$message->method('setPlainBody')->willReturnSelf();
				return $message;
			}
		);

		$delivered = [];
		$this->expectNotificationManagerCalls($delivered);

		$prefs = new NotificationPreferenceService($config, $this->schemaMapper, $this->logger);
		$dispatcher = $this->makeDispatcher(config: $config, preferenceService: $prefs);
		$dispatcher->dispatch($this->object($schema), 'updated');

		$this->assertSame(['jan', 'piet'], $delivered);
		$this->assertSame(['jan@zuiddrecht.example'], $mailedTo);
	}//end testOptInEmailReachesOnlyWhoSwitchedItOn()

	/**
	 * Build an `updated` rule carrying a field-change `condition`.
	 *
	 * @param array<string, mixed> $condition The condition sub-document.
	 *
	 * @return Schema
	 */
	private function schemaWithUpdatedCondition(array $condition): Schema {
		return $this->schemaWithNotification(
			[
				'statusRule' => [
					'trigger' => ['type' => 'updated', 'condition' => $condition],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'changed',
				],
			]
		);
	}//end schemaWithUpdatedCondition()

	public function testUpdatedChangedFiresWhenValueDiffers(): void {
		$schema = $this->schemaWithUpdatedCondition(['field' => 'status', 'operator' => 'changed']);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->notificationManager->expects($this->once())->method('notify');

		$this->makeDispatcher()->dispatch(
			$this->object($schema),
			'updated',
			['_oldData' => ['status' => 'open'], '_newData' => ['status' => 'closed']]
		);
	}//end testUpdatedChangedFiresWhenValueDiffers()

	public function testUpdatedChangedSkipsWhenValueUnchanged(): void {
		$schema = $this->schemaWithUpdatedCondition(['field' => 'status', 'operator' => 'changed']);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->notificationManager->expects($this->never())->method('createNotification');

		$this->makeDispatcher()->dispatch(
			$this->object($schema),
			'updated',
			['_oldData' => ['status' => 'open'], '_newData' => ['status' => 'open']]
		);
	}//end testUpdatedChangedSkipsWhenValueUnchanged()

	public function testUpdatedEqualsFiresOnTargetValue(): void {
		$schema = $this->schemaWithUpdatedCondition(['field' => 'status', 'operator' => 'equals', 'value' => 'afgehandeld']);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->notificationManager->expects($this->once())->method('notify');

		$this->makeDispatcher()->dispatch(
			$this->object($schema),
			'updated',
			['_oldData' => ['status' => 'open'], '_newData' => ['status' => 'afgehandeld']]
		);
	}//end testUpdatedEqualsFiresOnTargetValue()

	public function testUpdatedEqualsWithFromRequiresPriorValue(): void {
		$schema = $this->schemaWithUpdatedCondition(
			['field' => 'status', 'operator' => 'equals', 'value' => 'afgehandeld', 'from' => 'in_behandeling']
		);
		$this->schemaMapper->method('find')->willReturn($schema);
		// Prior value is 'open', not the required 'in_behandeling' → no fire.
		$this->notificationManager->expects($this->never())->method('createNotification');

		$this->makeDispatcher()->dispatch(
			$this->object($schema),
			'updated',
			['_oldData' => ['status' => 'open'], '_newData' => ['status' => 'afgehandeld']]
		);
	}//end testUpdatedEqualsWithFromRequiresPriorValue()

	public function testUpdatedConditionFailsClosedWithoutOldNewData(): void {
		$schema = $this->schemaWithUpdatedCondition(['field' => 'status', 'operator' => 'changed']);
		$this->schemaMapper->method('find')->willReturn($schema);
		// No _oldData/_newData in context → condition cannot be evaluated → no fire.
		$this->notificationManager->expects($this->never())->method('createNotification');

		$this->makeDispatcher()->dispatch($this->object($schema), 'updated');
	}//end testUpdatedConditionFailsClosedWithoutOldNewData()

	public function testConditionlessUpdatedStillFires(): void {
		// Back-compat: an `updated` rule with no condition fires on every update.
		$schema = $this->schemaWithNotification(
			[
				'anyUpdate' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'users', 'users' => ['admin']]],
					'subject' => 'any',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->notificationManager->expects($this->once())->method('notify');

		$this->makeDispatcher()->dispatch($this->object($schema), 'updated');
	}//end testConditionlessUpdatedStillFires()

	/**
	 * Fire one `parties` rule and capture what the party service was asked to send.
	 *
	 * @param array<string, mixed> $rule The rule, without trigger, channels and recipients.
	 *
	 * @return array<int, array<string, mixed>> The captured notifyParties() calls.
	 */
	private function fireAPartiesRule(array $rule): array {
		$calls = [];
		$parties = $this->createMock(PartyNotificationService::class);
		$parties->method('notifyParties')->willReturnCallback(
			function (PartyMessage $message, ?string $role = null) use (&$calls): array {
				$calls[] = ['objectUuid' => $message->objectUuid, 'subject' => $message->subject, 'body' => $message->body, 'role' => $role, 'category' => $message->category];
				return [];
			}
		);
		$this->serverServices[PartyNotificationService::class] = $parties;

		$schema = $this->schemaWithNotification(
			[
				'tell-the-parties' => $rule + [
					'trigger' => ['type' => 'updated'],
					'channels' => ['email'],
					'recipients' => [['kind' => 'parties']],
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$this->makeDispatcher()->dispatch($this->object($schema), 'updated');

		return $calls;
	}//end fireAPartiesRule()

	/**
	 * A party mail's body is the rule's message, not its subject.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-a-party-mail-carries-the-rule-s-message-as-its-body-req-ero-006
	 */
	public function testAPartyMailCarriesTheMessageAsItsBody(): void {
		$calls = $this->fireAPartiesRule(
			['subject' => 'Your case changed', 'message' => 'Open the portal to see the new status', 'messageCategory' => 'case-update']
		);

		$this->assertCount(1, $calls);
		$this->assertSame('Your case changed', $calls[0]['subject']);
		$this->assertSame('Open the portal to see the new status', $calls[0]['body']);
		$this->assertSame('case-update', $calls[0]['category']);
		$this->assertSame('uuid-1', $calls[0]['objectUuid']);
	}//end testAPartyMailCarriesTheMessageAsItsBody()

	/**
	 * A rule without a message keeps today's body, the subject, and asks as service.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-a-party-mail-carries-the-rule-s-message-as-its-body-req-ero-006
	 */
	public function testAPartyMailWithoutAMessageKeepsTheSubjectAsItsBody(): void {
		$calls = $this->fireAPartiesRule(['subject' => 'Your case changed']);

		$this->assertCount(1, $calls);
		$this->assertSame('Your case changed', $calls[0]['body']);
		$this->assertSame('service', $calls[0]['category']);
	}//end testAPartyMailWithoutAMessageKeepsTheSubjectAsItsBody()

	/**
	 * An `email` rule hands its entries, the rule's subject, message and
	 * category to the referenced-address notifier; a rule without one never
	 * resolves it.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
	 */
	public function testAnEmailRuleIsSentThroughTheReferencedAddressNotifier(): void {
		$calls = [];
		$notifier = $this->createMock(ReferencedAddressNotifier::class);
		$notifier->method('mail')->willReturnCallback(
			function (ReferenceOrigin $origin, MailingRequest $request) use (&$calls): array {
				$calls[] = [
					'uuid' => $origin->object->getUuid(),
					'recipients' => $request->recipients,
					'subject' => $request->subject,
					'body' => $request->body,
					'category' => $request->category,
				];
				return [['field' => 'supplierRef.contactEmail', 'outcome' => EmailSender::OUTCOME_DISPATCHED]];
			}
		);
		$this->serverServices[ReferencedAddressNotifierInterface::class] = $notifier;

		$recipients = [['kind' => 'email', 'field' => 'supplierRef.contactEmail']];
		$schema = $this->schemaWithNotification(
			[
				'tell-the-supplier' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['email'],
					'recipients' => $recipients,
					'subject' => 'Nieuw bericht',
					'message' => 'U heeft een nieuw bericht in het portaal.',
					'messageCategory' => 'case-update',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$this->makeDispatcher()->dispatch($this->object($schema), 'updated');

		$this->assertSame(
			[['uuid' => 'uuid-1', 'recipients' => $recipients, 'subject' => 'Nieuw bericht', 'body' => 'U heeft een nieuw bericht in het portaal.', 'category' => 'case-update']],
			$calls
		);
	}//end testAnEmailRuleIsSentThroughTheReferencedAddressNotifier()

	/**
	 * An `email` entry on a rule without the email channel is not sent.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
	 */
	public function testAnEmailEntryWithoutTheEmailChannelIsNotSent(): void {
		$notifier = $this->createMock(ReferencedAddressNotifier::class);
		$notifier->expects($this->never())->method('mail');
		$this->serverServices[ReferencedAddressNotifierInterface::class] = $notifier;

		$schema = $this->schemaWithNotification(
			[
				'x' => [
					'trigger' => ['type' => 'updated'],
					'channels' => ['nc-notification'],
					'recipients' => [['kind' => 'email', 'field' => 'supplierRef.contactEmail']],
					'subject' => 's',
				],
			]
		);
		$this->schemaMapper->method('find')->willReturn($schema);

		$this->makeDispatcher()->dispatch($this->object($schema), 'updated');
	}//end testAnEmailEntryWithoutTheEmailChannelIsNotSent()

	/**
	 * @param array<string, mixed> $notifications
	 */
	private function schemaWithNotification(array $notifications): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('s');
		$schema->setConfiguration(['x-openregister-notifications' => $notifications]);
		return $schema;
	}//end schemaWithNotification()

	private function object(Schema $schema): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('uuid-1');
		$object->setSchema((string)$schema->getSlug());
		$object->setRegister('r');
		$object->setObject(['title' => 'demo']);
		return $object;
	}//end object()

	private function makeDispatcher(
		?IConfig $config = null,
		?NotificationDispatchLogMapper $dispatchLogMapper = null,
		?NotificationPreferenceService $preferenceService = null,
		?IAppManager $appManager = null,
	): AnnotationNotificationDispatcher {
		return new AnnotationNotificationDispatcher(
			channels: new ChannelSet(
				ncSender: new NcNotificationSender(
					notificationManager: $this->notificationManager,
					logger: $this->logger,
					userManager: $this->userManager
				),
				emailSender: new EmailSender(
					userManager: $this->userManager,
					mailer: $this->mailer,
					logger: $this->logger
				),
				talkSender: new TalkSender(
					httpClient: $this->httpClient,
					logger: $this->logger,
					config: ($config ?? $this->serverContainer->get(IConfig::class))
				),
				activityManager: $this->activityManager
			),
			gates: new DispatchGates(
				throttle: new DispatchThrottle(),
				deliveryHold: new DeliveryHold(),
				preferenceService: $preferenceService
			),
			integrations: new AppIntegrations(
				httpClient: $this->httpClient,
				serverContainer: $this->serverContainer,
				appManager: $appManager
			),
			ledger: new DeliveryLedger(
				logger: $this->logger,
				dispatchLogMapper: $dispatchLogMapper
			),
			audience: new RuleAudience(
				schemaMapper: $this->schemaMapper,
				recipientResolver: new NotificationRecipientResolver(
					userManager: $this->userManager,
					groupManager: $this->groupManager,
					logger: $this->logger,
					serverContainer: $this->serverContainer
				),
				context: new AudienceContext(config: $config)
			),
			rendering: new MessageRendering(
				templating: new NotificationTemplating(
					logger: $this->logger
				)
			)
		);
	}//end makeDispatcher()

	/**
	 * Capture the `setSubject` `_text` parameter for each notification
	 * fired through INotificationManager. Lets tests assert the
	 * recipient-specific subject without traversing the verbose
	 * INotification builder.
	 *
	 * @param array<int, array<string, mixed>> $captured Out-param.
	 */
	private function captureNotificationSubjects(array &$captured): void {
		$this->notificationManager->method('createNotification')
			->willReturnCallback(
				function () use (&$captured) {
					$notif = $this->createMock(INotification::class);
					$notif->method('setApp')->willReturnSelf();
					$notif->method('setUser')->willReturnSelf();
					$notif->method('setDateTime')->willReturnSelf();
					$notif->method('setObject')->willReturnSelf();
					$notif->method('setSubject')->willReturnCallback(
						function (string $name, array $params) use ($notif, &$captured) {
							$captured[] = $params;
							return $notif;
						}
					);
					$notif->method('setMessage')->willReturnSelf();
					return $notif;
				}
			);
	}//end captureNotificationSubjects()

	/**
	 * Stub INotificationManager so each notify() call appends the recipient
	 * uid to $delivered. Lets tests assert the full set of resolved uids
	 * without caring about INotification's verbose builder API.
	 *
	 * @param array<int, string> $delivered Out-param.
	 */
	private function expectNotificationManagerCalls(array &$delivered): void {
		$this->notificationManager->method('createNotification')
			->willReturnCallback(
				function () use (&$delivered) {
					$notif = $this->createMock(INotification::class);
					$notif->method('setApp')->willReturnSelf();
					$notif->method('setUser')->willReturnCallback(
						function (string $uid) use ($notif, &$delivered) {
							$delivered[] = $uid;
							return $notif;
						}
					);
					$notif->method('setDateTime')->willReturnSelf();
					$notif->method('setObject')->willReturnSelf();
					$notif->method('setSubject')->willReturnSelf();
					$notif->method('setMessage')->willReturnSelf();
					return $notif;
				}
			);
	}//end expectNotificationManagerCalls()
}//end class
