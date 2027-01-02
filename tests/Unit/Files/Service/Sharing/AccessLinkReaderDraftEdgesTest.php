<?php

/**
 * AccessLinkReader on a draft-preview link: every way the previewed draft can fail to be there serves nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\Sharing
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\Sharing;

use DateTime;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkFileFinder;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkReader;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkReaderSources;
use OCA\OpenRegister\Kernel\Contracts\DraftPreviewInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Sharing\AccessLinkReaderFilters;
use OCA\OpenRegister\Service\Sharing\AccessLinkSubject;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The draft-preview branches of subjectObject() and read() the other reader tests leave unrun.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\AccessLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\StoredEntity::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkReaderSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkReaderFilters::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkSubject::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkFileFinder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkProjector::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkViewReader::class)]
class AccessLinkReaderDraftEdgesTest extends TestCase {

	private const DRAFT_UUID = 'd4af7000-0000-4000-8000-000000000041';

	/**
	 * The object store double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objects;

	/**
	 * The draft preview double.
	 *
	 * @var DraftPreviewInterface&MockObject
	 */
	private DraftPreviewInterface $drafts;

	/**
	 * The reader under test.
	 *
	 * @var AccessLinkReader
	 */
	private AccessLinkReader $reader;

	/**
	 * Set up the reader over the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('runAsAnonymous')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$this->drafts = $this->createMock(DraftPreviewInterface::class);

		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn(new Schema());
		$properties = $this->createMock(PropertyRbacHandler::class);
		$properties->method('filterReadableProperties')->willReturnArgument(1);
		$timeline = $this->createMock(ObjectTimelineInterface::class);
		$timeline->method('publicEntries')->willReturn([]);

		$this->reader = new AccessLinkReader(
			sources: new AccessLinkReaderSources(
				objects: $this->objects,
				subjects: new AccessLinkSubject(),
				users: $this->createMock(IUserManager::class),
				drafts: $this->drafts
			),
			filters: new AccessLinkReaderFilters(
				schemas: $schemas,
				properties: $properties,
				timeline: $timeline,
				masks: new \OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks()
			),
			fileFinder: new AccessLinkFileFinder(
				logger: new NullLogger()
			),
			logger: new NullLogger()
		);
	}//end setUp()

	/**
	 * A draft-preview link.
	 *
	 * @return AccessLink
	 */
	private static function link(): AccessLink {
		$link = new AccessLink();
		$link->setUuid('7a1f0f2e-0000-4000-8000-000000000041');
		$link->setSubjectType(AccessLink::SUBJECT_OBJECT_DRAFT);
		$link->setSubjectId(self::DRAFT_UUID);
		$link->setCapabilities('read');
		$link->setCreatedBy('owner');
		$link->setExpiresAt(new DateTime('+1 day'));

		return $link;
	}//end link()

	/**
	 * The live object the draft belongs to.
	 *
	 * @return ObjectEntity
	 */
	private static function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('object-uuid');
		$object->setName('Verordening');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['titel' => 'Verordening']);

		return $object;
	}//end object()

	/**
	 * The draft the preview service names.
	 *
	 * @return void
	 */
	private function draftExists(): void {
		$this->drafts->method('previewedDraft')->with(self::DRAFT_UUID)
			->willReturn(['objectUuid' => 'object-uuid', 'key' => 'v2', 'name' => 'Tweede lezing']);
	}//end draftExists()

	/**
	 * A draft whose object no longer resolves serves nothing.
	 *
	 * @return void
	 */
	public function testADraftWhoseObjectIsGoneServesNothing(): void {
		$this->draftExists();
		$this->objects->method('find')->willThrowException(new RuntimeException('Object not found'));
		$this->drafts->expects($this->never())->method('previewCopy');

		$this->assertNull($this->reader->subjectObject(link: self::link()));
	}//end testADraftWhoseObjectIsGoneServesNothing()

	/**
	 * A draft of a soft-deleted object serves nothing.
	 *
	 * @return void
	 */
	public function testADraftOfADeletedObjectServesNothing(): void {
		$this->draftExists();
		$deleted = self::object();
		$deleted->setDeleted(['deleted' => '2026-12-01T10:00:00+00:00', 'deletedBy' => 'owner']);
		$this->objects->method('find')->willReturn($deleted);
		$this->drafts->expects($this->never())->method('previewCopy');

		$this->assertNull($this->reader->subjectObject(link: self::link()));
	}//end testADraftOfADeletedObjectServesNothing()

	/**
	 * A draft the preview service cannot lay over the object serves nothing.
	 *
	 * @return void
	 */
	public function testADraftWithoutAPreviewCopyServesNothing(): void {
		$this->draftExists();
		$this->objects->method('find')->willReturn(self::object());
		$this->drafts->expects($this->exactly(2))->method('previewCopy')->willReturn(null);

		$this->assertNull($this->reader->subjectObject(link: self::link()));
		$this->assertNull($this->reader->read(link: self::link()));
	}//end testADraftWithoutAPreviewCopyServesNothing()

	/**
	 * Reading a draft link with the object already resolved serves nothing once the draft itself is gone.
	 *
	 * @return void
	 */
	public function testAResolvedObjectWhoseDraftIsGoneServesNothing(): void {
		$this->drafts->method('previewedDraft')->willReturn(null);

		$this->assertNull($this->reader->read(link: self::link(), object: self::object()));
	}//end testAResolvedObjectWhoseDraftIsGoneServesNothing()

	/**
	 * With the draft there, the body names its version.
	 *
	 * @return void
	 */
	public function testAResolvedObjectWithItsDraftNamesTheVersion(): void {
		$this->draftExists();

		$body = $this->reader->read(link: self::link(), object: self::object());

		$this->assertSame(['key' => 'v2', 'name' => 'Tweede lezing'], $body['version']);
	}//end testAResolvedObjectWithItsDraftNamesTheVersion()
}//end class
