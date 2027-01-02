<?php

/**
 * Branches of the dispatcher's private helpers no whole dispatch reaches:
 * the relation-link object reader, the canonical subject of every trigger,
 * the idempotency key template and claim without a dispatch log, and a
 * register lookup that fails while resolving the register's languages.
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
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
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
use OCA\OpenRegister\Notifications\Service\Notification\AudienceContext;
use OCA\OpenRegister\Notifications\Service\Notification\RuleFiring;
use OCA\OpenRegister\Notifications\Service\Notification\TalkSender;
use OCP\Activity\IManager as IActivityManager;
use OCP\Http\Client\IClientService;
use OCP\IGroupManager;
use OCP\IServerContainer;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;
use RuntimeException;

/**
 * AnnotationNotificationDispatcherCoverageTest.
 */
class AnnotationNotificationDispatcherCoverageTest extends TestCase {

	private function dispatcher(?ObjectOperationsInterface $objects = null, ?RegisterMapper $registers = null): AnnotationNotificationDispatcher {
		return new AnnotationNotificationDispatcher(
			route: new DeliveryRoute(
				channels: new ChannelSet(
					ncSender: $this->createMock(NcNotificationSender::class),
					emailSender: $this->createMock(EmailSender::class),
					talkSender: new TalkSender(httpClient: $this->createMock(IClientService::class), logger: new NullLogger()),
					activityManager: $this->createMock(IActivityManager::class)
				),
				gates: new DispatchGates(throttle: new DispatchThrottle(), deliveryHold: new DeliveryHold())
			),
			integrations: new AppIntegrations(
				httpClient: $this->createMock(IClientService::class),
				serverContainer: $this->createMock(IServerContainer::class)
			),
			records: new AudienceAndLedger(
				ledger: new DeliveryLedger(logger: new NullLogger()),
				audience: new RuleAudience(
					schemaMapper: $this->createMock(SchemaMapper::class),
					recipientResolver: new NotificationRecipientResolver(
						userManager: $this->createMock(IUserManager::class),
						groupManager: $this->createMock(IGroupManager::class),
						logger: new NullLogger(),
						serverContainer: $this->createMock(IServerContainer::class)
					),
					context: new AudienceContext(registerMapper: $registers)
				)
			),
			rendering: new MessageRendering(
				templating: new NotificationTemplating(logger: new NullLogger()),
				links: new \OCA\OpenRegister\Notifications\Service\Notification\ActionLinkSources(objectService: $objects)
			)
		);
	}

	/**
	 * Call one private helper.
	 *
	 * @param AnnotationNotificationDispatcher $dispatcher The dispatcher.
	 * @param string                           $method     The helper's name.
	 * @param array<string, mixed>             $args       Named arguments.
	 *
	 * @return mixed
	 */
	private function call(AnnotationNotificationDispatcher $dispatcher, string $method, array $args = []): mixed {
		return (new ReflectionMethod(AnnotationNotificationDispatcher::class, $method))->invokeArgs($dispatcher, $args);
	}

	/**
	 * A firing over an object carrying the given data.
	 *
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return RuleFiring
	 */
	private function firing(array $data): RuleFiring {
		$object = new ObjectEntity();
		$object->setUuid('11111111-2222-3333-4444-555555555555');
		$object->setObject($data);
		$schema = new Schema();
		$schema->setSlug('case');

		return new RuleFiring(new \OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule('rule-1', [], $schema, 'object_updated'), $object, []);
	}

	public function testTheRelationReaderFindsTheObjectWithRbacOn(): void {
		$target = new ObjectEntity();
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())
			->method('find')
			->with('target-uuid', null, true)
			->willReturn($target);

		$reader = $this->call($this->dispatcher(objects: $objects), 'objectReader');

		$this->assertIsCallable($reader);
		$this->assertSame($target, $reader('target-uuid'));
	}

	public function testWithoutAnObjectServiceThereIsNoRelationReader(): void {
		$this->assertNull($this->call($this->dispatcher(), 'objectReader'));
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function triggers(): array {
		return [
			'created'          => ['created', 'object_created'],
			'deleted'          => ['deleted', 'object_deleted'],
			'transition'       => ['transition', 'object_transitioned'],
			'noteAdded'        => ['noteAdded', 'object_note_added'],
			'updated'          => ['updated', 'object_updated'],
			'calculatedChange' => ['calculatedChange', 'object_updated'],
		];
	}

	#[DataProvider('triggers')]
	public function testEveryTriggerHasItsCanonicalSubject(string $trigger, string $subject): void {
		$this->assertSame($subject, $this->call($this->dispatcher(), 'canonicalSubject', ['trigger' => $trigger]));
	}

	public function testTheIdempotencyKeyFillsUuidAndScalarFieldsAndBlanksTheRest(): void {
		$firing = $this->firing(['status' => 'open', 'count' => 3, 'tags' => ['a', 'b'], 'none' => null]);

		$key = $this->call(
			$this->dispatcher(),
			'resolveIdempotencyKey',
			[
				'template' => '${@self.id}|${@self.status}|${@self.count}|${@self.tags}|${@self.none}|${@self.missing}',
				'firing'   => $firing,
			]
		);

		$this->assertSame('11111111-2222-3333-4444-555555555555|open|3|||', $key);
	}

	public function testWithoutADispatchLogEveryIdempotencyClaimSucceeds(): void {
		$dispatcher = $this->dispatcher();

		$this->assertTrue($this->call($dispatcher, 'claimIdempotencyKey', ['slug' => 'remind', 'key' => 'k-1']));
		// Without a log nothing is remembered: the same key is claimable again.
		$this->assertTrue($this->call($dispatcher, 'claimIdempotencyKey', ['slug' => 'remind', 'key' => 'k-1']));
	}

	public function testAFailingRegisterLookupGivesNoRegisterLanguages(): void {
		$registers = $this->createMock(RegisterMapper::class);
		$registers->expects($this->once())
			->method('find')
			->willThrowException(new RuntimeException('database gone'));
		$object = new ObjectEntity();
		$object->setRegister('7');

		$this->assertSame(
			[],
			$this->call($this->dispatcher(registers: $registers), 'resolveRegisterLanguages', ['object' => $object])
		);
	}
}
