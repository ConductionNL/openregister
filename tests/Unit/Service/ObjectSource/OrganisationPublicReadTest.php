<?php

/**
 * Unit tests for the public read of a published organisation (REQ-ORP-108).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\OrganisationPublicationRequestedEvent;
use OCA\OpenRegister\Service\ObjectSource\OrganisationActingUser;
use OCA\OpenRegister\Service\ObjectSource\OrganisationObjectSourceProvider;
use OCA\OpenRegister\Service\ObjectSource\OrganisationPublication;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An organisation an app publishes is readable by anyone, its identity facet
 * only; one nobody publishes stays as hidden as before.
 */
#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationObjectSourceProvider::class)]
#[CoversClass(\OCA\OpenRegister\Event\OrganisationPublicationRequestedEvent::class)]
#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationPublication::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationActingUser::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\SourcedObjectBinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\SourcedTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationListing::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationProjectionParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationSourceAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationSourceContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationWrites::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Organisation\OrganisationJson::class)]
final class OrganisationPublicReadTest extends TestCase {

	/**
	 * The organisation mapper double.
	 *
	 * @var OrganisationMapper&MockObject
	 */
	private $organisationMapper;

	/**
	 * The acting user's session double.
	 *
	 * @var IUserSession&MockObject
	 */
	private $userSession;

	/**
	 * The group manager double.
	 *
	 * @var IGroupManager&MockObject
	 */
	private $groupManager;

	/**
	 * The uuids the listening app publishes.
	 *
	 * @var array<int, string>
	 */
	private array $publishes = [];

	/**
	 * Every question the provider asked.
	 *
	 * @var array<int, OrganisationPublicationRequestedEvent>
	 */
	private array $asked = [];

	/**
	 * Whether the listener throws instead of answering.
	 *
	 * @var boolean
	 */
	private bool $listenerFails = false;

	/**
	 * Wire fresh doubles for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->organisationMapper = $this->createMock(OrganisationMapper::class);
		$this->userSession        = $this->createMock(IUserSession::class);
		$this->groupManager       = $this->createMock(IGroupManager::class);
		$this->publishes          = [];
		$this->asked              = [];
		$this->listenerFails      = false;
	}//end setUp()

	/**
	 * Build the provider with a dispatcher that plays one publishing app.
	 *
	 * @param bool $withDispatcher False to build it without the publication question.
	 *
	 * @return OrganisationObjectSourceProvider The provider under test.
	 */
	private function provider(bool $withDispatcher = true): OrganisationObjectSourceProvider {
		$publication = null;
		if ($withDispatcher === true) {
			$dispatcher = $this->createMock(IEventDispatcher::class);
			$dispatcher->method('dispatchTyped')->willReturnCallback(
				function (Event $event): void {
					if ($event instanceof OrganisationPublicationRequestedEvent === false) {
						return;
					}

					$this->asked[] = $event;
					if ($this->listenerFails === true) {
						throw new RuntimeException('listener down');
					}

					foreach ($this->publishes as $uuid) {
						$event->publish($uuid);
					}
				}
			);
			$publication = new OrganisationPublication(
				organisationMapper: $this->organisationMapper,
				eventDispatcher: $dispatcher,
				logger: $this->createMock(LoggerInterface::class)
			);
		}

		return new OrganisationObjectSourceProvider(
			organisationMapper: $this->organisationMapper,
			actingUser: new OrganisationActingUser(userSession: $this->userSession, groupManager: $this->groupManager),
			logger: $this->createMock(LoggerInterface::class),
			organisationService: $this->createMock(OrganisationService::class),
			publication: $publication
		);
	}//end provider()

	/**
	 * Say a non-administrator is logged in.
	 *
	 * @param string $uid The user id.
	 *
	 * @return void
	 */
	private function signedIn(string $uid): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn(false);
	}//end signedIn()

	/**
	 * The bound register and schema.
	 *
	 * @return SourcedTable
	 */
	private function table(): SourcedTable {
		return new SourcedTable(new RegisterSchema(new Register(), new Schema()));
	}//end table()

	/**
	 * Build an organisation with a member.
	 *
	 * @param string $uuid The uuid.
	 * @param string $name The name.
	 *
	 * @return Organisation The organisation.
	 */
	private function organisation(string $uuid, string $name): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		$organisation->setName($name);
		$organisation->setKvk('12345678');
		$organisation->setUsers(['member']);

		return $organisation;
	}//end organisation()

	/**
	 * An anonymous caller reads a published organisation, identity facet only and without write rights.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerReadsAPublishedOrganisation(): void {
		$this->publishes = ['org-a'];
		$this->organisationMapper->method('findByUuidFollowingMerge')->willReturn($this->organisation('org-a', 'Leverancier A'));

		$object = $this->provider()->find(source: $this->table(), id: 'org-a');

		$this->assertNotNull($object);
		$this->assertSame('org-a', $object->getUuid());
		$data = $object->getObject();
		$this->assertSame('Leverancier A', $data['name']);
		$this->assertArrayNotHasKey('users', $data);
		$this->assertSame(['update' => false, 'manage' => false], $object->getCan());
		$this->assertSame([['org-a']], array_map(static fn ($event) => $event->getCandidates(), $this->asked));
	}//end testAnAnonymousCallerReadsAPublishedOrganisation()

	/**
	 * An organisation nobody publishes stays hidden from an anonymous caller and from a non-member.
	 *
	 * @return void
	 */
	public function testAnUnpublishedOrganisationStaysHidden(): void {
		$this->publishes = ['org-other'];
		$this->organisationMapper->method('findByUuidFollowingMerge')->willReturn($this->organisation('org-a', 'Leverancier A'));

		$this->assertNull($this->provider()->find(source: $this->table(), id: 'org-a'));

		$this->signedIn('stranger');
		$this->assertNull($this->provider()->find(source: $this->table(), id: 'org-a'));
	}//end testAnUnpublishedOrganisationStaysHidden()

	/**
	 * A signed-in non-member reads a published organisation too.
	 *
	 * @return void
	 */
	public function testASignedInNonMemberReadsAPublishedOrganisation(): void {
		$this->signedIn('stranger');
		$this->publishes = ['org-a'];
		$this->organisationMapper->method('findByUuidFollowingMerge')->willReturn($this->organisation('org-a', 'Leverancier A'));

		$this->assertNotNull($this->provider()->find(source: $this->table(), id: 'org-a'));
	}//end testASignedInNonMemberReadsAPublishedOrganisation()

	/**
	 * A member is answered without asking the apps.
	 *
	 * @return void
	 */
	public function testAMemberIsNotAskedAbout(): void {
		$this->signedIn('member');
		$this->organisationMapper->method('findByUuidFollowingMerge')->willReturn($this->organisation('org-a', 'Leverancier A'));

		$this->assertNotNull($this->provider()->find(source: $this->table(), id: 'org-a'));
		$this->assertSame([], $this->asked);
	}//end testAMemberIsNotAskedAbout()

	/**
	 * Without a dispatcher, or with a listener that throws, nothing is published.
	 *
	 * @return void
	 */
	public function testNoDispatcherOrAFailingListenerPublishesNothing(): void {
		$this->publishes = ['org-a'];
		$this->organisationMapper->method('findByUuidFollowingMerge')->willReturn($this->organisation('org-a', 'Leverancier A'));
		$this->organisationMapper->method('findMultipleByUuid')->willReturn([$this->organisation('org-a', 'Leverancier A')]);

		$this->assertNull($this->provider(withDispatcher: false)->find(source: $this->table(), id: 'org-a'));
		$this->assertSame([], $this->provider(withDispatcher: false)->findAll(source: $this->table()));

		$this->listenerFails = true;
		$this->assertNull($this->provider()->find(source: $this->table(), id: 'org-a'));
		$this->assertSame([], $this->provider()->findAll(source: $this->table()));
	}//end testNoDispatcherOrAFailingListenerPublishesNothing()

	/**
	 * An anonymous listing holds the published organisations only, searchable and paged.
	 *
	 * @return void
	 */
	public function testAnAnonymousListingHoldsThePublishedOrganisations(): void {
		$this->publishes = ['org-a', 'org-b'];
		$this->organisationMapper->expects($this->atLeastOnce())
			->method('findMultipleByUuid')
			->with(['org-a', 'org-b'])
			->willReturn([$this->organisation('org-a', 'Leverancier A'), $this->organisation('org-b', 'Bouwbedrijf B')]);
		$this->organisationMapper->expects($this->never())->method('findAll');

		$all = $this->provider()->findAll(source: $this->table());
		$this->assertSame(['org-a', 'org-b'], array_map(static fn ($object) => $object->getUuid(), $all));
		$this->assertSame([null], array_map(static fn ($event) => $event->getCandidates(), $this->asked));

		$searched = $this->provider()->findAll(source: $this->table(), query: ['_search' => 'bouw']);
		$this->assertSame(['org-b'], array_map(static fn ($object) => $object->getUuid(), $searched));

		$paged = $this->provider()->findAll(source: $this->table(), query: ['limit' => 1, 'offset' => 1]);
		$this->assertSame(['org-b'], array_map(static fn ($object) => $object->getUuid(), $paged));
	}//end testAnAnonymousListingHoldsThePublishedOrganisations()

	/**
	 * A non-member lists their own organisations plus the published ones, each once.
	 *
	 * @return void
	 */
	public function testASignedInListingAddsThePublishedOrganisationsOnce(): void {
		$this->signedIn('member');
		$this->publishes = ['org-a', 'org-b'];
		$this->organisationMapper->method('findByUserId')->willReturn([$this->organisation('org-a', 'Leverancier A')]);
		$this->organisationMapper->expects($this->once())
			->method('findMultipleByUuid')
			->with(['org-b'])
			->willReturn([$this->organisation('org-b', 'Bouwbedrijf B')]);

		$all = $this->provider()->findAll(source: $this->table());

		$this->assertSame(['org-a', 'org-b'], array_map(static fn ($object) => $object->getUuid(), $all));
	}//end testASignedInListingAddsThePublishedOrganisationsOnce()

	/**
	 * A listener answering a detail read cannot widen it to another organisation.
	 *
	 * @return void
	 */
	public function testAnAnswerOutsideTheCandidatesIsIgnored(): void {
		$event = new OrganisationPublicationRequestedEvent(candidates: ['org-a']);
		$event->publish('org-b');
		$event->publish('');
		$this->assertSame([], $event->getPublished());

		$event->publish('org-a');
		$event->publish('org-a');
		$this->assertSame(['org-a'], $event->getPublished());

		$open = new OrganisationPublicationRequestedEvent(candidates: null);
		$open->publish('org-b');
		$this->assertSame(['org-b'], $open->getPublished());
	}//end testAnAnswerOutsideTheCandidatesIsIgnored()
}//end class
