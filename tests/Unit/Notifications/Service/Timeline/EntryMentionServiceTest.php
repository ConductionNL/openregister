<?php

/**
 * Unit tests for EntryMentionService — naming somebody pulls them in, unless
 * they could not see the case in the first place.
 *
 * The rule under test is the one that matters: a mention cannot grant access.
 * The others cover what counts as a mention at all.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Service\Timeline\WrittenEntry;
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Notifications\Db\Watcher;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCA\OpenRegister\Service\Interaction\WatcherService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Notifications\Service\Timeline\EntryMentionService;
use OCA\OpenRegister\Notifications\Service\Timeline\MentionDelivery;
use OCA\OpenRegister\Notifications\Service\Timeline\MentionPrincipals;
use OCA\OpenRegister\Notifications\Service\Timeline\MentionReadCheck;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * EntryMentionServiceTest.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class EntryMentionServiceTest extends TestCase {
	/**
	 * Watcher primitive mock.
	 *
	 * @var WatcherService&MockObject
	 */
	private WatcherService&MockObject $watchers;

	/**
	 * User manager mock.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager&MockObject $userManager;

	/**
	 * User session mock.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Schema mapper mock.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemaMapper;

	/**
	 * RBAC verdict mock.
	 *
	 * @var PermissionHandler&MockObject
	 */
	private PermissionHandler&MockObject $permissions;

	/**
	 * Notification manager mock.
	 *
	 * @var INotificationManager&MockObject
	 */
	private INotificationManager&MockObject $notifications;

	/**
	 * Deep-link registry mock.
	 *
	 * @var DeepLinkRegistryService&MockObject
	 */
	private DeepLinkRegistryService&MockObject $deepLinks;

	/**
	 * URL generator mock.
	 *
	 * @var IURLGenerator&MockObject
	 */
	private IURLGenerator&MockObject $urls;

	/**
	 * The notification the service builds.
	 *
	 * @var INotification&MockObject
	 */
	private INotification&MockObject $notification;

	/**
	 * Service under test.
	 *
	 * @var EntryMentionService
	 */
	private EntryMentionService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->watchers = $this->createMock(WatcherService::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->permissions = $this->createMock(PermissionHandler::class);
		$this->notifications = $this->createMock(INotificationManager::class);

		$this->deepLinks = $this->createMock(DeepLinkRegistryService::class);
		$this->urls = $this->createMock(IURLGenerator::class);

		$notification = $this->createMock(INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setUser')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setSubject')->willReturnSelf();
		$this->notification = $notification;
		$this->notifications->method('createNotification')->willReturn($notification);

		$this->service = new EntryMentionService(
			new MentionPrincipals($this->watchers, $this->userManager, $this->userSession),
			new MentionReadCheck($this->schemaMapper, $this->permissions),
			new MentionDelivery($this->notifications, $this->deepLinks, $this->urls),
			$this->createMock(LoggerInterface::class)
		);
	}

	private function written(string $text): WrittenEntry {
		$entry = new TimelineEntry();
		$entry->setUuid('entry-a');

		return new WrittenEntry($this->object(), $entry, $text);
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setRegister('7');
		$object->setSchema('3');

		return $object;
	}

	private function signIn(string $uid = 'handler'): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}

	private function everybodyExists(): void {
		$this->userManager->method('userExists')->willReturn(true);
	}

	private function allowRead(bool $allowed): void {
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->permissions->method('hasPermission')->willReturn($allowed);
	}

	public function testATokenIsAMentionOnlyWhenItNamesSomebodyReal(): void {
		$this->userManager->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => ($uid === 'jurist')
		);

		$this->assertSame(['jurist'], $this->service->parse('Even met @jurist overleggen, niet met @niemand'));
	}

	public function testAnEmailAddressIsNotAMention(): void {
		$this->everybodyExists();

		$this->assertSame([], $this->service->parse('Antwoord gestuurd naar info@conduction.nl'));
	}

	public function testTheSamePersonNamedTwiceIsOneMention(): void {
		$this->everybodyExists();

		$this->assertSame(['jurist'], $this->service->parse('@jurist, en nogmaals @jurist'));
	}

	public function testATextThatIsNotValidUtf8ProducesNoMentions(): void {
		$this->userManager->method('userExists')->willReturn(true);

		$this->assertSame([], $this->service->parse("Even met @jurist overleggen \xC3\x28"));
	}

	public function testATextWithNoMentionsProducesNone(): void {
		$this->assertSame([], $this->service->parse('Gewoon een notitie'));
		$this->assertSame([], $this->service->parse(null));
		$this->assertSame([], $this->service->parse('   '));
	}

	/**
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-mention-subscribes-the-mentioned-principal-req-ter-005
	 */
	public function testTheJuristIsPulledInAndStaysIn(): void {
		$this->signIn();
		$this->everybodyExists();
		$this->allowRead(true);

		$this->watchers->expects($this->once())->method('subscribeMentioned')
			->willReturn(new Watcher());
		$this->notifications->expects($this->once())->method('notify');

		$pulled = $this->service->apply($this->written('Graag jouw blik hierop @jurist'));

		$this->assertSame(['jurist'], $pulled);
	}

	/**
	 * A notification that cannot be sent is logged; the mention still pulls the person in, since the subscription stands.
	 */
	public function testAFailedNotificationIsLoggedAndTheMentionStillStands(): void {
		$this->signIn();
		$this->everybodyExists();
		$this->allowRead(true);
		$this->watchers->method('subscribeMentioned')->willReturn(new Watcher());
		$this->notifications->method('notify')->willThrowException(new \RuntimeException('notifications app disabled'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[EntryMentionService] jurist was subscribed through entry entry-a but could not be notified');
		$service = new EntryMentionService(
			new MentionPrincipals($this->watchers, $this->userManager, $this->userSession),
			new MentionReadCheck($this->schemaMapper, $this->permissions),
			new MentionDelivery($this->notifications, $this->deepLinks, $this->urls),
			$logger
		);

		$this->assertSame(['jurist'], $service->apply($this->written('Graag jouw blik hierop @jurist')));
	}

	/**
	 * A deep link the owning app registered as a path is made absolute for the notification.
	 */
	public function testARelativeDeepLinkIsMadeAbsolute(): void {
		$this->signIn();
		$this->everybodyExists();
		$this->allowRead(true);
		$this->watchers->method('subscribeMentioned')->willReturn(new Watcher());
		$this->deepLinks->method('resolveUrl')->willReturn('/apps/dossiq/#/cases/case-1');
		$this->urls->method('getAbsoluteURL')->with('/apps/dossiq/#/cases/case-1')->willReturn('https://nc.example/apps/dossiq/#/cases/case-1');
		$this->notification->expects($this->once())->method('setLink')->with('https://nc.example/apps/dossiq/#/cases/case-1');

		$this->service->apply($this->written('Graag jouw blik hierop @jurist'));
	}

	/**
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-mention-subscribes-the-mentioned-principal-req-ter-005
	 */
	public function testAMentionCannotGrantAccess(): void {
		$this->signIn();
		$this->everybodyExists();
		$this->allowRead(false);

		// Neither notified nor subscribed: naming somebody is otherwise a way
		// to tell them a case exists and what it is called.
		$this->watchers->expects($this->never())->method('subscribeMentioned');
		$this->notifications->expects($this->never())->method('notify');

		$this->assertSame([], $this->service->apply($this->written('Kijk jij hier even naar @buitenstaander')));
	}

	public function testAnUnresolvableSchemaRefusesTheMention(): void {
		$this->signIn();
		$this->everybodyExists();
		$this->schemaMapper->method('find')->willThrowException(new \RuntimeException('gone'));
		$this->permissions->expects($this->never())->method('hasPermission');
		$this->watchers->expects($this->never())->method('subscribeMentioned');

		$this->assertSame([], $this->service->apply($this->written('@jurist')));
	}

	public function testNamingYourselfIsNotAMention(): void {
		$this->signIn('handler');
		$this->everybodyExists();
		$this->allowRead(true);
		$this->watchers->expects($this->never())->method('subscribeMentioned');

		$this->assertSame([], $this->service->apply($this->written('Nota bene voor @handler zelf')));
	}

	public function testAQuotedIdWithASpaceIsAMention(): void {
		$this->userManager->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => ($uid === 'jan de vries')
		);

		$this->assertSame(['jan de vries'], $this->service->parse('Graag jouw blik @"jan de vries", dank'));
	}

	public function testAQuotedIdHoldingAnAtSignIsAMention(): void {
		$this->userManager->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => ($uid === 'jan@gemeente.nl')
		);

		$this->assertSame(['jan@gemeente.nl'], $this->service->parse('Voor @"jan@gemeente.nl" ter info'));
	}

	public function testAnApostropheInABareIdIsPartOfTheId(): void {
		$this->userManager->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => ($uid === "o'brien")
		);

		$this->assertSame(["o'brien"], $this->service->parse("Kijk jij even, @o'brien?"));
	}

	public function testAPossessiveAfterABareIdStillNamesThePerson(): void {
		$this->userManager->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => ($uid === 'jurist')
		);

		$this->assertSame(['jurist'], $this->service->parse("Dit is @jurist's dossier"));
	}

	public function testTheMentionNotificationLinksToTheAppThatOwnsTheObject(): void {
		$this->signIn();
		$this->everybodyExists();
		$this->allowRead(true);
		$this->watchers->method('subscribeMentioned')->willReturn(new Watcher());
		$this->deepLinks->method('resolveUrl')
			->with(7, 3, $this->anything())
			->willReturn('https://nc.example/apps/dossiq/cases/case-1');

		$this->notification->expects($this->once())
			->method('setLink')
			->with('https://nc.example/apps/dossiq/cases/case-1')
			->willReturnSelf();

		$this->service->apply($this->written('@jurist'));
	}

	public function testWithoutARegisteredDeepLinkTheNotificationLinksToOpenRegistersObjectPage(): void {
		$this->signIn();
		$this->everybodyExists();
		$this->allowRead(true);
		$this->watchers->method('subscribeMentioned')->willReturn(new Watcher());
		$this->deepLinks->method('resolveUrl')->willReturn(null);
		$this->urls->method('linkToRouteAbsolute')
			->with('openregister.ui.objectDetail', ['register' => 7, 'schema' => 3, 'id' => 'case-1'])
			->willReturn('https://nc.example/index.php/apps/openregister/objects/7/3/case-1');

		$this->notification->expects($this->once())
			->method('setLink')
			->with('https://nc.example/index.php/apps/openregister/objects/7/3/case-1')
			->willReturnSelf();

		$this->service->apply($this->written('@jurist'));
	}

	public function testASubscriptionThatFailsDoesNotProduceANotification(): void {
		$this->signIn();
		$this->everybodyExists();
		$this->allowRead(true);
		$this->watchers->method('subscribeMentioned')->willThrowException(new \RuntimeException('no row'));
		$this->notifications->expects($this->never())->method('notify');

		$this->assertSame([], $this->service->apply($this->written('@jurist')));
	}

	public function testAnEntryForNamedGroupsPullsInItsMembersOnly(): void {
		$this->signIn('vtrouw');
		$this->everybodyExists();
		$this->allowRead(true);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => ($uid === 'collega' && $group === 'vertrouwenspersonen')
		);
		$service = new EntryMentionService(
			new MentionPrincipals($this->watchers, $this->userManager, $this->userSession, $groups),
			new MentionReadCheck($this->schemaMapper, $this->permissions),
			new MentionDelivery($this->notifications, $this->deepLinks, $this->urls),
			$this->createMock(LoggerInterface::class)
		);
		$entry = new TimelineEntry();
		$entry->setUuid('entry-b');
		$entry->setAudienceGroupList(['vertrouwenspersonen']);

		$this->watchers->expects($this->once())->method('subscribeMentioned')->willReturn(new Watcher());
		$this->notifications->expects($this->once())->method('notify');

		$pulled = $service->apply(new WrittenEntry($this->object(), $entry, 'Graag overleg, @collega en @behandelaar'));

		$this->assertSame(['collega'], $pulled);
	}

	public function testAnEntryForNamedGroupsWithoutTheGroupManagerPullsInNobody(): void {
		$this->signIn('vtrouw');
		$this->everybodyExists();
		$this->allowRead(true);
		$entry = new TimelineEntry();
		$entry->setUuid('entry-c');
		$entry->setAudienceGroupList(['vertrouwenspersonen']);

		$this->watchers->expects($this->never())->method('subscribeMentioned');

		$this->assertSame([], $this->service->apply(new WrittenEntry($this->object(), $entry, 'Graag overleg, @collega')));
	}
}
