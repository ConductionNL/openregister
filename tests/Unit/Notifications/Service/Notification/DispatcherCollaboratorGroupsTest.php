<?php

/**
 * Unit tests for the two collaborator groups the declarative dispatcher takes.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCA\OpenRegister\Notifications\Service\Notification\AppIntegrations;
use OCA\OpenRegister\Notifications\Service\Notification\AudienceAndLedger;
use OCA\OpenRegister\Notifications\Service\Notification\ChannelSet;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryHold;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryLedger;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryRoute;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchGates;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchRunNotes;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchThrottle;
use OCA\OpenRegister\Notifications\Service\Notification\EmailSender;
use OCA\OpenRegister\Notifications\Service\Notification\MessageRendering;
use OCA\OpenRegister\Notifications\Service\Notification\NcNotificationSender;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\RuleAudience;
use OCA\OpenRegister\Notifications\Service\Notification\RuleReachRecorder;
use OCA\OpenRegister\Notifications\Service\Notification\TalkSender;
use OCP\Activity\IManager as IActivityManager;
use OCP\Http\Client\IClientService;
use OCP\IServerContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;

/**
 * The groups hand their members through unchanged, and the dispatcher
 * unpacks each member into the property its methods read.
 */
#[CoversClass(DeliveryRoute::class)]
#[CoversClass(AudienceAndLedger::class)]
#[CoversClass(AnnotationNotificationDispatcher::class)]
class DispatcherCollaboratorGroupsTest extends TestCase {

	/**
	 * The channels of the route.
	 *
	 * @var ChannelSet
	 */
	private ChannelSet $channels;

	/**
	 * The gates of the route.
	 *
	 * @var DispatchGates
	 */
	private DispatchGates $gates;

	/**
	 * The rule audience.
	 *
	 * @var RuleAudience
	 */
	private RuleAudience $audience;

	/**
	 * Build the members the groups carry.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->channels = new ChannelSet(
			ncSender: $this->createMock(NcNotificationSender::class),
			emailSender: $this->createMock(EmailSender::class),
			talkSender: $this->createMock(TalkSender::class),
			activityManager: $this->createMock(IActivityManager::class)
		);
		$this->gates    = new DispatchGates(throttle: new DispatchThrottle(), deliveryHold: new DeliveryHold());
		$this->audience = new RuleAudience(
			schemaMapper: $this->createMock(SchemaMapper::class),
			recipientResolver: $this->createMock(NotificationRecipientResolver::class)
		);
	}//end setUp()

	/**
	 * Both groups keep the members they are given.
	 *
	 * @return void
	 */
	public function testTheGroupsKeepTheirMembers(): void {
		$ledger = new DeliveryLedger(logger: new NullLogger());

		$route = new DeliveryRoute(channels: $this->channels, gates: $this->gates);
		$this->assertSame($this->channels, $route->channels);
		$this->assertSame($this->gates, $route->gates);

		$records = new AudienceAndLedger(ledger: $ledger, audience: $this->audience);
		$this->assertSame($ledger, $records->ledger);
		$this->assertSame($this->audience, $records->audience);
	}//end testTheGroupsKeepTheirMembers()

	/**
	 * The dispatcher reads channels, gates, ledger, audience and the ledger's
	 * logger and reach notes from the groups it is given.
	 *
	 * @return void
	 */
	public function testTheDispatcherUnpacksTheGroups(): void {
		$logger = new NullLogger();
		$reach  = new RuleReachRecorder(logger: $logger);
		$ledger = new DeliveryLedger(logger: $logger, runNotes: new DispatchRunNotes(reachRecorder: $reach));

		$dispatcher = $this->dispatcher(ledger: $ledger);

		$this->assertSame($this->channels, $this->read(dispatcher: $dispatcher, property: 'channels'));
		$this->assertSame($this->gates, $this->read(dispatcher: $dispatcher, property: 'gates'));
		$this->assertSame($ledger, $this->read(dispatcher: $dispatcher, property: 'ledger'));
		$this->assertSame($this->audience, $this->read(dispatcher: $dispatcher, property: 'audience'));
		$this->assertSame($logger, $this->read(dispatcher: $dispatcher, property: 'logger'));
		$this->assertSame($reach, $this->read(dispatcher: $dispatcher, property: 'reachRecorder'));
	}//end testTheDispatcherUnpacksTheGroups()

	/**
	 * A ledger without reach notes still gives the dispatcher a recorder.
	 *
	 * @return void
	 */
	public function testALedgerWithoutReachNotesGetsARecorder(): void {
		$dispatcher = $this->dispatcher(ledger: new DeliveryLedger(logger: new NullLogger()));

		$this->assertInstanceOf(RuleReachRecorder::class, $this->read(dispatcher: $dispatcher, property: 'reachRecorder'));
	}//end testALedgerWithoutReachNotesGetsARecorder()

	/**
	 * Build a dispatcher over the fixture's members and the given ledger.
	 *
	 * @param DeliveryLedger $ledger The ledger.
	 *
	 * @return AnnotationNotificationDispatcher The dispatcher.
	 */
	private function dispatcher(DeliveryLedger $ledger): AnnotationNotificationDispatcher {
		return new AnnotationNotificationDispatcher(
			route: new DeliveryRoute(channels: $this->channels, gates: $this->gates),
			integrations: new AppIntegrations(
				httpClient: $this->createMock(IClientService::class),
				serverContainer: $this->createMock(IServerContainer::class)
			),
			records: new AudienceAndLedger(ledger: $ledger, audience: $this->audience),
			rendering: new MessageRendering(templating: new NotificationTemplating(logger: new NullLogger()))
		);
	}//end dispatcher()

	/**
	 * Read a private property of the dispatcher.
	 *
	 * @param AnnotationNotificationDispatcher $dispatcher The dispatcher.
	 * @param string                           $property   The property name.
	 *
	 * @return mixed The value.
	 */
	private function read(AnnotationNotificationDispatcher $dispatcher, string $property): mixed {
		return (new ReflectionProperty(AnnotationNotificationDispatcher::class, $property))->getValue($dispatcher);
	}//end read()
}//end class
