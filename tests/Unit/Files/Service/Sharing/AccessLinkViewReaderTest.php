<?php

/**
 * Tests for AccessLinkViewReader: a view link serves its live objects as its minter sees them.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\Sharing;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkProjector;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkReaderSources;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkViewReader;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks;
use OCA\OpenRegister\Service\Sharing\AccessLinkReaderFilters;
use OCA\OpenRegister\Service\Sharing\AccessLinkSubject;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkViewReader::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\AccessLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkProjector::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkReaderSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkReaderFilters::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkSubject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
class AccessLinkViewReaderTest extends TestCase {

	private ObjectService&MockObject $objects;
	private IUserManager&MockObject $users;

	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('runAsAnonymous')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$this->users = $this->createMock(IUserManager::class);
	}

	private function reader(): AccessLinkViewReader {
		$sources = new AccessLinkReaderSources(objects: $this->objects, subjects: new AccessLinkSubject(), users: $this->users);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn(new Schema());
		$properties = $this->createMock(PropertyRbacHandler::class);
		$properties->method('filterReadableProperties')->willReturn(['onderwerp' => 'Bezwaar']);

		$projector = new AccessLinkProjector(
			sources: $sources,
			filters: new AccessLinkReaderFilters(
				schemas: $schemas,
				properties: $properties,
				timeline: $this->createMock(ObjectTimelineInterface::class),
				masks: new ExplicitRevealMasks()
			),
			logger: new NullLogger()
		);

		return new AccessLinkViewReader(sources: $sources, projector: $projector, logger: new NullLogger());
	}

	private function link(string $viewId = 'view-uuid', string $createdBy = 'owner'): AccessLink {
		$link = new AccessLink();
		$link->setSubjectType(AccessLink::SUBJECT_VIEW);
		$link->setSubjectId($viewId);
		$link->setCreatedBy($createdBy);

		return $link;
	}

	private function minter(bool $enabled = true): IUser {
		$minter = $this->createMock(IUser::class);
		$minter->method('isEnabled')->willReturn($enabled);
		$this->users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => $uid === 'owner' ? $minter : null);

		return $minter;
	}

	private function object(bool $deleted = false): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('object-uuid');
		$object->setSchema('2');
		$object->setObject(['onderwerp' => 'Bezwaar', 'bsn' => '123456782']);
		if ($deleted === true) {
			$object->setDeleted(['deleted' => '2026-12-01T00:00:00+00:00']);
		}

		return $object;
	}

	public function testTheViewIsSearchedAsItsMinterAndOnlyLiveObjectsAreProjected(): void {
		$minter = $this->minter();
		$this->objects->expects($this->once())
			->method('runAs')
			->with($minter, $this->anything())
			->willReturnCallback(static fn (IUser $user, callable $operation) => $operation());
		$this->objects->expects($this->once())
			->method('searchObjects')
			->with(['_limit' => 200], true, true, $this->equalTo(new SearchOptions(views: ['view-uuid'], viewScopeRequired: true)))
			->willReturn([$this->object(), $this->object(deleted: true), 'not-an-object']);

		$body = $this->reader()->read(link: $this->link());

		$this->assertSame(1, $body['total']);
		$this->assertSame('Bezwaar', $body['results'][0]['onderwerp']);
		$this->assertArrayNotHasKey('bsn', $body['results'][0]);
	}

	public function testABlankViewOrAGoneOrDisabledMinterServesNothing(): void {
		$this->objects->expects($this->never())->method('runAs');

		$this->minter(enabled: false);
		$this->assertNull($this->reader()->read(link: $this->link(viewId: ' ')));
		$this->assertNull($this->reader()->read(link: $this->link(createdBy: 'someone-else')));
		$this->assertNull($this->reader()->read(link: $this->link(createdBy: '')));
		$this->assertNull($this->reader()->read(link: $this->link()), 'a disabled minter serves nothing');
	}

	public function testAViewThatFailsOrAnswersNoListServesNothing(): void {
		$this->minter();
		$this->objects->method('runAs')->willReturnOnConsecutiveCalls(
			$this->throwException(new RuntimeException('view gone')),
			'not-a-list'
		);

		$this->assertNull($this->reader()->read(link: $this->link()));
		$this->assertNull($this->reader()->read(link: $this->link()));
	}

}//end class
