<?php

/**
 * Characterisation of the webhook URL refusals and the subscription scope of the dispatcher.
 *
 * Pins the reasons a webhook firing is refused before any HTTP call (no URL, a
 * malformed URL, a URL field missing on the object, a scheme other than http or
 * https) and when the subscription filter applies (a wired store and an object
 * with a numeric register and schema).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-webhook-rule-may-take-its-url-from-the-object-req-nrg-020
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Notifications\Db\NotificationHistoryMapper;
use OCA\OpenRegister\Notifications\Db\NotificationSubscriptionMapper;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCA\OpenRegister\Notifications\Service\Notification\AppIntegrations;
use OCA\OpenRegister\Notifications\Service\Notification\ChannelSet;
use OCA\OpenRegister\Notifications\Service\Notification\AudienceAndLedger;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryRoute;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryHold;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryLedger;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchGates;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchThrottle;
use OCA\OpenRegister\Notifications\Service\Notification\EmailSender;
use OCA\OpenRegister\Notifications\Service\Notification\MessageRendering;
use OCA\OpenRegister\Notifications\Service\Notification\NcNotificationSender;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\RuleAudience;
use OCA\OpenRegister\Notifications\Service\Notification\RuleFiring;
use OCA\OpenRegister\Notifications\Service\Notification\TalkSender;
use OCP\Activity\IManager as IActivityManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\IGroupManager;
use OCP\IServerContainer;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * AnnotationNotificationDispatcherUrlAndScopeTest.
 */
class AnnotationNotificationDispatcherUrlAndScopeTest extends TestCase {

	/** @var array<int, string> */
	private array $info = [];

	private function dispatcher(?NotificationSubscriptionMapper $subscriptions = null, ?IClientService $http = null): AnnotationNotificationDispatcher {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(function (string $m): void {
			$this->info[] = $m;
		});

		return new AnnotationNotificationDispatcher(
			route: new DeliveryRoute(
				channels: new ChannelSet(
					ncSender: $this->createMock(NcNotificationSender::class),
					emailSender: $this->createMock(EmailSender::class),
					talkSender: new TalkSender(
						httpClient: $this->createMock(IClientService::class),
						logger: $this->createMock(LoggerInterface::class)
					),
					activityManager: $this->createMock(IActivityManager::class)
				),
				gates: new DispatchGates(
					throttle: new DispatchThrottle(),
					deliveryHold: new DeliveryHold(),
					subscriptionMapper: $subscriptions
				)
			),
			integrations: new AppIntegrations(
				httpClient: ($http ?? $this->createMock(IClientService::class)),
				serverContainer: $this->createMock(IServerContainer::class)
			),
			records: new AudienceAndLedger(
				ledger: new DeliveryLedger(
					logger: $logger,
					historyMapper: $this->createMock(NotificationHistoryMapper::class)
				),
				audience: new RuleAudience(
					schemaMapper: $this->createMock(SchemaMapper::class),
					recipientResolver: new NotificationRecipientResolver(
						userManager: $this->createMock(IUserManager::class),
						groupManager: $this->createMock(IGroupManager::class),
						logger: $this->createMock(LoggerInterface::class),
						serverContainer: $this->createMock(IServerContainer::class)
					)
				)
			),
			rendering: new MessageRendering(
				templating: new NotificationTemplating(logger: $this->createMock(LoggerInterface::class))
			)
		);
	}

	/**
	 * Call one private helper.
	 *
	 * @param AnnotationNotificationDispatcher $dispatcher The dispatcher.
	 * @param string                           $method     The helper.
	 * @param array<string, mixed>             $args       Named arguments.
	 *
	 * @return mixed What the helper returned.
	 */
	private function call(AnnotationNotificationDispatcher $dispatcher, string $method, array $args): mixed {
		return (new ReflectionMethod(AnnotationNotificationDispatcher::class, $method))->invokeArgs($dispatcher, $args);
	}

	/**
	 * A firing of rule-1 on an object with the given data.
	 *
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return RuleFiring The firing.
	 */
	private function firing(array $data = []): RuleFiring {
		$object = new ObjectEntity();
		$object->setObject($data);

		return new RuleFiring(new \OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule('rule-1', [], new Schema(), 'object_created'), $object, []);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: string, 3: int}>
	 */
	public static function refusalProvider(): array {
		return [
			'no url' => [[], [], 'webhook url missing or malformed', 0],
			'a malformed url' => [['url' => 'not a url'], [], 'webhook url missing or malformed', 0],
			'a url field missing on the object' => [
				['urlField' => 'callback'],
				[],
				'webhook url field callback missing or malformed on the object',
				1,
			],
			'a url field with a malformed value' => [
				['urlField' => ' callback '],
				['callback' => 'nope'],
				'webhook url field callback missing or malformed on the object',
				1,
			],
			'an ftp url' => [['url' => 'ftp://example.com/x'], [], 'webhook url refused: only http and https are allowed', 0],
			'a file url from the object' => [
				['urlField' => 'callback'],
				['callback' => 'file://host/etc/passwd'],
				'webhook url refused: only http and https are allowed',
				0,
			],
		];
	}

	/**
	 * A URL that cannot be called is refused with its reason, before any request.
	 *
	 * @param array<string, mixed> $hook   The rule's webhook block.
	 * @param array<string, mixed> $data   The object's data.
	 * @param string               $reason The expected reason.
	 * @param int                  $logged How many info lines are expected.
	 *
	 * @return void
	 */
	#[DataProvider('refusalProvider')]
	public function testAWebhookUrlThatCannotBeCalledIsRefusedBeforeAnyRequest(array $hook, array $data, string $reason, int $logged): void {
		$http = $this->createMock(IClientService::class);
		$http->expects($this->never())->method('newClient');

		$this->assertSame($reason, $this->call($this->dispatcher(http: $http), 'postWebhook', ['hook' => $hook, 'firing' => $this->firing(data: $data)]));
		$this->assertCount($logged, $this->info);
		if ($logged === 1) {
			$this->assertSame('[AnnotationNotificationDispatcher] rule rule-1: ' . $reason . ', nothing sent', $this->info[0]);
		}
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: string}>
	 */
	public static function sentProvider(): array {
		return [
			'the rule url' => [['url' => 'https://example.com/hook'], [], 'https://example.com/hook'],
			'an upper-case http scheme' => [['url' => 'HTTP://example.com/hook'], [], 'HTTP://example.com/hook'],
			'the object url' => [['urlField' => 'callback'], ['callback' => ' https://example.org/cb '], 'https://example.org/cb'],
		];
	}

	/**
	 * An http or https URL is called.
	 *
	 * @param array<string, mixed> $hook The rule's webhook block.
	 * @param array<string, mixed> $data The object's data.
	 * @param string               $url  The URL called.
	 *
	 * @return void
	 */
	#[DataProvider('sentProvider')]
	public function testAnHttpWebhookUrlIsCalled(array $hook, array $data, string $url): void {
		$client = $this->createMock(IClient::class);
		$client->expects($this->once())->method('request')->with('POST', $url, $this->isType('array'));
		$http = $this->createMock(IClientService::class);
		$http->method('newClient')->willReturn($client);

		$this->assertNull($this->call($this->dispatcher(http: $http), 'postWebhook', ['hook' => $hook, 'firing' => $this->firing(data: $data)]));
		$this->assertSame([], $this->info);
	}

	/**
	 * @return array<string, array{0: mixed, 1: mixed}>
	 */
	public static function unscopedProvider(): array {
		return [
			'no register' => [null, '3'],
			'no schema' => ['2', null],
			'a slug register' => ['zaken', '3'],
		];
	}

	#[DataProvider('unscopedProvider')]
	public function testAnObjectWithoutANumericRegisterAndSchemaIsNotFiltered(mixed $register, mixed $schema): void {
		$subscriptions = $this->createMock(NotificationSubscriptionMapper::class);
		$subscriptions->expects($this->never())->method('findSubscribedUids');
		$object = new ObjectEntity();
		$object->setRegister($register);
		$object->setSchema($schema);

		$this->assertNull($this->call($this->dispatcher(subscriptions: $subscriptions), 'subscribedUids', ['object' => $object]));
	}

	public function testWithoutTheStoreNothingIsFiltered(): void {
		$object = new ObjectEntity();
		$object->setRegister('2');
		$object->setSchema('3');

		$this->assertNull($this->call($this->dispatcher(), 'subscribedUids', ['object' => $object]));
	}

	public function testANumericScopeAsksTheStoreAndAFailureFiltersNothing(): void {
		$object = new ObjectEntity();
		$object->setRegister('2');
		$object->setSchema('3');

		$subscriptions = $this->createMock(NotificationSubscriptionMapper::class);
		$subscriptions->expects($this->once())->method('findSubscribedUids')->with(2, 3)->willReturn(['alice']);
		$this->assertSame(['alice'], $this->call($this->dispatcher(subscriptions: $subscriptions), 'subscribedUids', ['object' => $object]));

		$failing = $this->createMock(NotificationSubscriptionMapper::class);
		$failing->method('findSubscribedUids')->willThrowException(new RuntimeException('db'));
		$this->assertNull($this->call($this->dispatcher(subscriptions: $failing), 'subscribedUids', ['object' => $object]));
	}
}
