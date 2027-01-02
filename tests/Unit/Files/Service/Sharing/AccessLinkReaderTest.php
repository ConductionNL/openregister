<?php

/**
 * Unit tests for AccessLinkReader.
 *
 * The claim under test is the one a link is most likely to break: that it
 * cannot serve what a person could not. So each test removes one thing and
 * checks it is gone. A hidden property, an internal timeline entry, the
 * platform's own bookkeeping, a deleted object, a file the object does not
 * carry, and a schema that no longer resolves.
 *
 * The last one is the fail-closed test. A reader that published everything when
 * it could not read the rules would look identical to a working one on every
 * object whose schema happens to resolve.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\Sharing;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.WrongStyle -- the section banners above tests are banners, not doc comments.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use DateTime;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkFileFinder;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkReader;
use OCA\OpenRegister\Service\Sharing\AccessLinkReaderFilters;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkReaderSources;
use OCA\OpenRegister\Service\Sharing\AccessLinkSubject;
use OCA\OpenRegister\Tests\Unit\Support\FindCallShape;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\DraftVersion;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class AccessLinkReaderTest extends TestCase {

	private ObjectService&MockObject $objects;
	private SchemaMapper&MockObject $schemas;
	private PropertyRbacHandler&MockObject $properties;
	private ObjectTimelineInterface&MockObject $timeline;
	private LoggerInterface&MockObject $logger;
	private IUserManager&MockObject $users;
	private AccessLinkReader $reader;
	private Schema $schema;
	private bool $anonymous = false;

	protected function setUp(): void {
		parent::setUp();

		$this->objects = $this->createMock(ObjectService::class);
		// The reader judges properties as nobody; the double runs the callable and says it is inside.
		$this->objects->method('runAsAnonymous')->willReturnCallback(
			function (callable $operation): mixed {
				$this->anonymous = true;
				try {
					return $operation();
				} finally {
					$this->anonymous = false;
				}
			}
		);
		$this->schemas = $this->createMock(SchemaMapper::class);
		$this->properties = $this->createMock(PropertyRbacHandler::class);
		$this->timeline = $this->createMock(ObjectTimelineInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->schema = new Schema();
		$this->schemas->method('find')->willReturnCallback(fn (): Schema => $this->schema);
		$this->users = $this->createMock(IUserManager::class);

		$this->reader = new AccessLinkReader(
			sources: new AccessLinkReaderSources(
				objects: $this->objects,
				subjects: new AccessLinkSubject(),
				users: $this->users
			),
			filters: new AccessLinkReaderFilters(
				schemas: $this->schemas,
				properties: $this->properties,
				timeline: $this->timeline,
				masks: new \OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks()
			),
			fileFinder: new AccessLinkFileFinder(
				logger: $this->logger
			),
			logger: $this->logger
		);
	}

	private function link(string $subjectType = AccessLink::SUBJECT_OBJECT, string $subjectId = 'object-uuid'): AccessLink {
		$link = new AccessLink();
		$link->setUuid('7a1f0f2e-0000-4000-8000-000000000001');
		$link->setAnchor('AnchorValueThatIsOpaque');
		$link->setSubjectType($subjectType);
		$link->setSubjectId($subjectId);
		$link->setCapabilities('read');
		$link->setCreatedBy('owner');
		$link->setExpiresAt(new DateTime('+1 day'));

		return $link;
	}

	private function object(array $data = ['onderwerp' => 'Bezwaar', 'bsn' => '123456782']): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('object-uuid');
		$object->setName('Bezwaar 2026-001');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setOwner('behandelaar');
		$object->setOrganisation('gemeente');
		$object->setFolder('/Bezwaren/2026-001');
		$object->setObject($data);

		return $object;
	}

	// ---- Task 4.1: a hidden property stays hidden. -------------------------

	public function testTheReadIsFilteredThroughThePropertyRulesAndNotServedRaw(): void {
		$this->objects->method('find')->willReturn($this->object());
		$this->timeline->method('publicEntries')->willReturn([]);
		$this->properties->expects($this->once())
			->method('filterReadableProperties')
			->willReturn(['onderwerp' => 'Bezwaar']);

		$body = $this->reader->read(link: $this->link());

		$this->assertIsArray($body);
		$this->assertSame('Bezwaar', $body['subject']['onderwerp']);
		$this->assertArrayNotHasKey('bsn', $body['subject'], 'a property the rules removed must not reappear');
	}

	/**
	 * Fail closed. A schema that no longer resolves means the rules cannot be
	 * read, and a reader that published the record anyway would be publishing
	 * under rules nobody checked.
	 */
	public function testAnObjectWhoseSchemaDoesNotResolvePublishesNoProperties(): void {
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willThrowException(new RuntimeException('gone'));
		$reader = new AccessLinkReader(
			sources: new AccessLinkReaderSources(
				objects: $this->objects,
				subjects: new AccessLinkSubject()
			),
			filters: new AccessLinkReaderFilters(
				schemas: $schemas,
				properties: $this->properties,
				timeline: $this->timeline,
				masks: new \OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks()
			),
			fileFinder: new AccessLinkFileFinder(
				logger: $this->logger
			),
			logger: $this->logger
		);

		$this->objects->method('find')->willReturn($this->object());
		$this->timeline->method('publicEntries')->willReturn([]);
		$this->properties->expects($this->never())->method('filterReadableProperties');

		$body = $reader->read(link: $this->link());

		$this->assertIsArray($body);
		$this->assertArrayNotHasKey('onderwerp', $body['subject']);
		$this->assertArrayNotHasKey('bsn', $body['subject']);
	}

	// ---- Task 4.1: an internal note stays internal. ------------------------

	public function testOnlyThePublicHalfOfTheTimelineIsServed(): void {
		$this->objects->method('find')->willReturn($this->object());
		$this->properties->method('filterReadableProperties')->willReturn([]);
		// The public filter and the five-key projection are PublicTimeline's,
		// and PublicTimelineTest pins both by name. What this test pins is that
		// the link reader serves exactly that answer and adds nothing to it.
		$published = [[
			'id' => '1',
			'kind' => '',
			'message' => 'Published note',
			'fields' => [],
			'occurredAt' => '2026-05-04T09:12:00+02:00',
		]];
		$this->timeline->expects($this->once())
			->method('publicEntries')
			->willReturn($published);

		$body = $this->reader->read(link: $this->link());

		$this->assertIsArray($body);
		$this->assertSame($published, $body['timeline']);
	}

	// ---- Task 4.2: the platform's bookkeeping is not published. ------------

	public function testTheOwnerOrganisationFolderAndAuthorizationAreNotPublished(): void {
		$this->objects->method('find')->willReturn($this->object());
		$this->properties->method('filterReadableProperties')->willReturn(['onderwerp' => 'Bezwaar']);
		$this->timeline->method('publicEntries')->willReturn([]);

		$body = $this->reader->read(link: $this->link());

		$this->assertIsArray($body);
		foreach (['owner', 'organisation', 'folder', 'authorization', 'groups'] as $forbidden) {
			$this->assertArrayNotHasKey(
				$forbidden,
				$body['subject']['@self'],
				sprintf('a link must not publish @self.%s', $forbidden)
			);
		}

		$this->assertSame('object-uuid', $body['subject']['@self']['id']);
		$this->assertSame('Bezwaar 2026-001', $body['subject']['@self']['name']);
	}

	// ---- Task 3.1: a subject that is gone serves nothing. ------------------

	public function testADeletedObjectServesNothing(): void {
		$object = $this->object();
		$object->setDeleted(['deleted' => '2026-01-01T00:00:00+00:00']);
		$this->objects->method('find')->willReturn($object);

		$this->assertNull($this->reader->read(link: $this->link()));
	}

	public function testAnObjectThatNoLongerResolvesServesNothing(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertNull($this->reader->read(link: $this->link()));
	}

	public function testAnEmptySubjectServesNothing(): void {
		$this->assertNull($this->reader->read(link: $this->link(subjectId: '  ')));
	}

	// ---- Task 4.1: a file the object does not carry. -----------------------

	public function testAFileTheObjectDoesNotCarryServesNothing(): void {
		$object = $this->object();
		$object->setFiles([['id' => '99', 'name' => 'advies.pdf']]);
		$this->objects->method('find')->willReturn($object);
		$this->properties->method('filterReadableProperties')->willReturn([]);
		$this->timeline->method('publicEntries')->willReturn([]);

		$this->assertNull(
			$this->reader->read(link: $this->link(subjectType: AccessLink::SUBJECT_FILE, subjectId: 'object-uuid/12'))
		);
	}

	public function testAFileTheObjectCarriesIsServed(): void {
		$object = $this->object();
		$object->setFiles([['id' => '12', 'name' => 'advies.pdf']]);
		$this->objects->method('find')->willReturn($object);
		$this->properties->method('filterReadableProperties')->willReturn([]);
		$this->timeline->method('publicEntries')->willReturn([]);

		$body = $this->reader->read(link: $this->link(subjectType: AccessLink::SUBJECT_FILE, subjectId: 'object-uuid/12'));

		$this->assertIsArray($body);
		$this->assertSame('advies.pdf', $body['file']['name']);
	}

	public function testAMalformedFileSubjectServesNothing(): void {
		$this->assertNull(
			$this->reader->read(link: $this->link(subjectType: AccessLink::SUBJECT_FILE, subjectId: 'no-slash-here'))
		);
	}

	// ---- Task 1.1: a view link. --------------------------------------------

	/**
	 * The minter the link names, enabled or not, and the object path running as them.
	 *
	 * @param bool $enabled Whether the account is enabled.
	 *
	 * @return IUser
	 */
	private function minter(bool $enabled = true): IUser {
		$minter = $this->createMock(IUser::class);
		$minter->method('getUID')->willReturn('owner');
		$minter->method('isEnabled')->willReturn($enabled);
		$this->users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => $uid === 'owner' ? $minter : null);
		$this->objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());

		return $minter;
	}

	public function testAViewLinkServesTheViewsObjectsEachFiltered(): void {
		$minter = $this->minter();
		$this->objects->expects($this->once())->method('runAs')->with($minter, $this->anything());
		$this->objects->expects($this->once())
			->method('searchObjects')
			->with($this->anything(), true, true, $this->equalTo(new SearchOptions(views: ['view-uuid'], viewScopeRequired: true)))
			->willReturn([$this->object(), $this->object()]);
		$this->properties->method('filterReadableProperties')->willReturn(['onderwerp' => 'Bezwaar']);

		$body = $this->reader->read(link: $this->link(subjectType: AccessLink::SUBJECT_VIEW, subjectId: 'view-uuid'));

		$this->assertIsArray($body);
		$this->assertSame(2, $body['total']);
		$this->assertSame('Bezwaar', $body['results'][0]['onderwerp']);
		$this->assertArrayNotHasKey('owner', $body['results'][0]['@self']);
	}

	public function testAViewLinkKnownOnlyByItsKernelContractReadsAsItsMinter(): void {
		$minter = $this->minter();
		$this->objects->expects($this->once())->method('runAs')->with($minter, $this->anything());
		$this->objects->method('searchObjects')->willReturn([$this->object()]);
		$this->properties->method('filterReadableProperties')->willReturn(['onderwerp' => 'Bezwaar']);
		$link = new class implements AccessLinkInterface {
			public function getSubjectType(): ?string {
				return AccessLinkInterface::SUBJECT_VIEW;
			}

			public function getSubjectId(): ?string {
				return 'view-uuid';
			}

			public function getCreatedBy(): ?string {
				return 'owner';
			}
		};

		$body = $this->reader->read(link: $link);

		$this->assertIsArray($body);
		$this->assertSame(1, $body['total']);
	}

	public function testTheEntityNamesTheSubjectKindsOfItsKernelContract(): void {
		$this->assertSame(
			[AccessLinkInterface::SUBJECT_OBJECT, AccessLinkInterface::SUBJECT_VIEW, AccessLinkInterface::SUBJECT_FILE],
			AccessLink::SUBJECT_TYPES
		);
		$this->assertSame(['object', 'view', 'file'], AccessLink::SUBJECT_TYPES);
		$this->assertSame('owner', $this->link(subjectType: AccessLink::SUBJECT_VIEW)->getCreatedBy());
	}

	public function testAViewThatNoLongerResolvesServesNothing(): void {
		$this->minter();
		$this->objects->method('searchObjects')->willThrowException(new RuntimeException('gone'));

		$this->assertNull($this->reader->read(link: $this->link(subjectType: AccessLink::SUBJECT_VIEW, subjectId: 'view-uuid')));
	}

	public function testAViewLinkWhoseMinterIsGoneServesNothing(): void {
		$this->minter();
		$this->objects->expects($this->never())->method('searchObjects');
		$link = $this->link(subjectType: AccessLink::SUBJECT_VIEW, subjectId: 'view-uuid');
		$link->setCreatedBy('someone-removed');

		$this->assertNull($this->reader->read(link: $link));
	}

	public function testAViewLinkWhoseMinterIsDisabledServesNothing(): void {
		$this->minter(enabled: false);
		$this->objects->expects($this->never())->method('searchObjects');

		$this->assertNull($this->reader->read(link: $this->link(subjectType: AccessLink::SUBJECT_VIEW, subjectId: 'view-uuid')));
	}

	public function testAViewLinkResolvesToNoSingleObject(): void {
		$this->assertNull(
			$this->reader->subjectObject(link: $this->link(subjectType: AccessLink::SUBJECT_VIEW, subjectId: 'view-uuid'))
		);
	}

	// ---- The read runs without a session, and says so. ---------------------

	public function testTheSubjectIsFetchedWithoutRbacBecauseThereIsNoPrincipalToJudge(): void {
		$this->objects->expects($this->once())
			->method('find')
			->with(...FindCallShape::findArgs('object-uuid', [], false, null, null, false, false, false, false))
			->willReturn($this->object());
		$this->properties->method('filterReadableProperties')->willReturn([]);
		$this->timeline->method('publicEntries')->willReturn([]);

		$this->reader->read(link: $this->link());
	}
	// ---- Task 4.3: the timeline moved out, and its allow-list with it. -----

	// A public entry's text is public and the account that wrote it is not.
	// That projection now lives in Service/Timeline/PublicTimeline, which this
	// reader delegates to, and it is asserted there by
	// PublicTimelineTest::testANoteLeavesWithoutItsAuthor (it feeds an entry
	// carrying `actorId` and asserts the key is gone). The version of this
	// check that lived here projected notes only; that one reads records too,
	// so it is strictly the better home.

	// ---- Task 4.1/4.2: the projection the share token surface borrows. -----

	/**
	 * `publish()` is the same projection the link uses, for the share token.
	 *
	 * The share token surface answered with `jsonSerialize()`, which carried
	 * `@self.authorization` and every property regardless of the rules
	 * (openregister#3818). Two anonymous surfaces get one allow-list, so this
	 * test asserts what the OTHER surface now receives.
	 */
	public function testPublishReducesAnObjectTheWayALinkDoes(): void {
		$this->properties->method('filterReadableProperties')->willReturn(['onderwerp' => 'Bezwaar']);

		$published = $this->reader->publish(object: $this->object());

		$this->assertSame('Bezwaar', $published['onderwerp']);
		$this->assertArrayNotHasKey('bsn', $published, 'a property the rules removed must not reappear');
		foreach (['owner', 'organisation', 'folder', 'authorization', 'groups'] as $forbidden) {
			$this->assertArrayNotHasKey(
				$forbidden,
				$published['@self'],
				sprintf('an anonymous read must not publish @self.%s', $forbidden)
			);
		}
	}

	/**
	 * The property rules read the record's own metadata, and the data keeps its own `@self`.
	 *
	 * @return void
	 */
	public function testThePropertyRulesReadTheRecordsOwnMetadata(): void {
		$this->objects->method('find')->willReturn($this->object(['onderwerp' => 'Bezwaar', '@self' => ['organisation' => 'elders']]));
		$this->timeline->method('publicEntries')->willReturn([]);
		$seen = null;
		$this->properties->method('filterReadableProperties')->willReturnCallback(
			static function (Schema $schema, array $object) use (&$seen): array {
				$seen = $object;
				return $object;
			}
		);

		$this->reader->read(link: $this->link());

		$this->assertSame('gemeente', $seen['@self']['organisation'] ?? null);
	}//end testThePropertyRulesReadTheRecordsOwnMetadata()

	/**
	 * A holder with a session is judged as nobody: a signed-in non-member who
	 * opens a link must not read the people on a record (found live, planninq
	 * Newman 'no served object carries people or a description').
	 *
	 * @return void
	 */
	public function testThePropertyRulesJudgeTheHolderAsNobodyEvenWithASession(): void {
		$inside = null;
		$this->properties->method('filterReadableProperties')->willReturnCallback(
			function (Schema $schema, array $object) use (&$inside): array {
				$inside = $this->anonymous;
				return ['onderwerp' => 'Bezwaar'];
			}
		);

		$published = $this->reader->publish(object: $this->object());

		$this->assertTrue($inside, 'the property rules must run inside runAsAnonymous');
		$this->assertArrayNotHasKey('bsn', $published);
	}//end testThePropertyRulesJudgeTheHolderAsNobodyEvenWithASession()

	/**
	 * `objectDescriptionField` copies a property into `@self.description`; a
	 * withheld property must not come back through that copy.
	 *
	 * @return void
	 */
	public function testACopyOfAWithheldPropertyIsLeftOutOfSelf(): void {
		$this->schema->setConfiguration(['objectNameField' => 'onderwerp', 'objectDescriptionField' => 'toelichting']);
		$object = $this->object(['onderwerp' => 'Bezwaar', 'toelichting' => 'Vraag Pieter om de verf']);
		$object->setDescription('Vraag Pieter om de verf');
		$this->properties->method('filterReadableProperties')->willReturn(['onderwerp' => 'Bezwaar']);

		$published = $this->reader->publish(object: $object);

		$this->assertArrayNotHasKey('description', $published['@self'], 'a copy of a withheld property must be withheld');
		$this->assertSame('Bezwaar 2026-001', $published['@self']['name'], 'a copy of a readable property stays');
		$this->assertStringNotContainsString('Pieter', (string)json_encode($published));
	}//end testACopyOfAWithheldPropertyIsLeftOutOfSelf()

	/**
	 * The same copy stays when its property is readable.
	 *
	 * @return void
	 */
	public function testACopyOfAReadablePropertyStaysInSelf(): void {
		$this->schema->setConfiguration(['objectDescriptionField' => 'toelichting']);
		$object = $this->object(['onderwerp' => 'Bezwaar', 'toelichting' => 'Openbaar']);
		$object->setDescription('Openbaar');
		$this->properties->method('filterReadableProperties')->willReturnArgument(1);

		$published = $this->reader->publish(object: $object);

		$this->assertSame('Openbaar', $published['@self']['description']);
	}//end testACopyOfAReadablePropertyStaysInSelf()

	// ---- records-draft-versions 4.2: a preview link serves the merged draft. ----

	private function previewReader(DraftVersionMapper $drafts): AccessLinkReader {
		return new AccessLinkReader(
			sources: new AccessLinkReaderSources(
				objects: $this->objects,
				subjects: new AccessLinkSubject(),
				users: $this->users,
				drafts: new DraftService($drafts, $this->createMock(PermissionCheckInterface::class))
			),
			filters: new AccessLinkReaderFilters(
				schemas: $this->schemas,
				properties: $this->properties,
				timeline: $this->timeline,
				masks: new \OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks()
			),
			fileFinder: new AccessLinkFileFinder(
				logger: $this->logger
			),
			logger: $this->logger
		);
	}

	private function previewDraft(): DraftVersion {
		$draft = new DraftVersion();
		$draft->setUuid('draft-uuid');
		$draft->setObjectUuid('object-uuid');
		$draft->setDraftKey('herziening');
		$draft->setName('Herziening');
		$draft->setDelta(['onderwerp' => 'Nieuwe titel']);

		return $draft;
	}

	public function testAPreviewLinkReadsTheDraftMergedOntoThePublishedObject(): void {
		$drafts = $this->createMock(DraftVersionMapper::class);
		$drafts->method('findByUuid')->with('draft-uuid')->willReturn($this->previewDraft());
		$published = $this->object(data: ['onderwerp' => 'Oude titel', 'status' => 'open']);
		$this->objects->expects($this->once())->method('find')
			->with('object-uuid', $this->anything(), false, false)
			->willReturn($published);
		$this->timeline->method('publicEntries')->willReturn([]);
		$this->properties->method('filterReadableProperties')->willReturnCallback(static fn (Schema $schema, array $object): array => $object);
		$reader = $this->previewReader(drafts: $drafts);
		$link = $this->link(subjectType: AccessLink::SUBJECT_OBJECT_DRAFT, subjectId: 'draft-uuid');

		$body = $reader->read(link: $link, object: $reader->subjectObject(link: $link));

		$this->assertIsArray($body);
		$this->assertSame('Nieuwe titel', $body['subject']['onderwerp']);
		$this->assertSame('open', $body['subject']['status']);
		$this->assertSame(['key' => 'herziening', 'name' => 'Herziening'], $body['version']);
		$this->assertSame(['onderwerp' => 'Oude titel', 'status' => 'open'], array_diff_key($published->getObject(), ['id' => true]), 'The published object is not changed.');
	}

	public function testAPreviewLinkWhoseDraftIsGoneServesNothing(): void {
		$drafts = $this->createMock(DraftVersionMapper::class);
		$drafts->method('findByUuid')->willReturn(null);
		$this->objects->expects($this->never())->method('find');
		$reader = $this->previewReader(drafts: $drafts);

		$link = $this->link(subjectType: AccessLink::SUBJECT_OBJECT_DRAFT, subjectId: 'draft-uuid');

		$this->assertNull($reader->subjectObject(link: $link));
		$this->assertNull($reader->read(link: $link));
	}

	public function testAPreviewLinkWithoutTheDraftStoreServesNothing(): void {
		$this->objects->expects($this->never())->method('find');

		$this->assertNull($this->reader->read(link: $this->link(subjectType: AccessLink::SUBJECT_OBJECT_DRAFT, subjectId: 'draft-uuid')));
	}
}
