<?php

/**
 * Unit tests for RelationLinkRecorder: external links, prose mentions and removing a link.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Relation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelationMapperInterface;
use OCA\OpenRegister\Service\Relation\ExternalLink;
use OCA\OpenRegister\Service\Relation\ProseMention;
use OCA\OpenRegister\Service\Relation\RelationEndpoint;
use OCA\OpenRegister\Service\Relation\RelationLinkRecorder;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * An external link needs a real web address; a prose mention is recorded once, on both sides, and never to
 * itself; withdrawing a mention removes both sides; removing an unknown link answers false.
 */
class RelationLinkRecorderTest extends TestCase {

	/** @var ObjectRelationMapperInterface&MockObject */
	private ObjectRelationMapperInterface $mapper;

	/** @var array<int, array<string, mixed>> Rows handed to the mapper. */
	private array $created = [];

	private RelationLinkRecorder $recorder;

	protected function setUp(): void {
		parent::setUp();

		$this->mapper = $this->createMock(ObjectRelationMapperInterface::class);
		$this->mapper->method('createFromArray')->willReturnCallback(
			function (array $data): ObjectRelation {
				$this->created[] = $data;

				return new ObjectRelation();
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->recorder = new RelationLinkRecorder(mapper: $this->mapper, userSession: $session);
	}//end setUp()

	public function testAnExternalLinkIsStoredWithItsTitleAndActor(): void {
		$this->recorder->addExternalLink(
			source: new RelationEndpoint(uuid: 'obj-1', register: 3, schema: 9),
			link: new ExternalLink(url: ' https://example.org/a ', title: ' Besluit ', relationType: 'seeAlso', label: 'zie ook')
		);

		$this->assertSame(
			[
				'sourceUuid' => 'obj-1',
				'sourceRegister' => 3,
				'sourceSchema' => 9,
				'targetUrl' => 'https://example.org/a',
				'targetTitle' => 'Besluit',
				'kind' => ObjectRelation::KIND_EXTERNAL,
				'origin' => ObjectRelation::ORIGIN_MANUAL,
				'relationType' => 'seeAlso',
				'label' => 'zie ook',
				'createdBy' => 'alice',
			],
			$this->created[0]
		);
	}//end testAnExternalLinkIsStoredWithItsTitleAndActor()

	public function testAnExternalLinkWithoutATitleIsNamedByItsAddress(): void {
		$this->recorder->addExternalLink(source: new RelationEndpoint(uuid: 'obj-1'), link: new ExternalLink(url: 'https://example.org/b', title: '  '));

		$this->assertSame('https://example.org/b', $this->created[0]['targetTitle']);
	}//end testAnExternalLinkWithoutATitleIsNamedByItsAddress()

	public function testAnExternalLinkWithoutAWebAddressIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->recorder->addExternalLink(source: new RelationEndpoint(uuid: 'obj-1'), link: new ExternalLink(url: 'not a url'));
	}//end testAnExternalLinkWithoutAWebAddressIsRefused()

	public function testANewMentionIsRecordedOnBothSides(): void {
		$this->mapper->method('findByAnchor')->willReturn([]);

		$rows = $this->recorder->recordProseReference(
			mention: new ProseMention(source: new RelationEndpoint(uuid: 'a', register: 1), target: new RelationEndpoint(uuid: 'b', register: 2), anchor: 'p-3')
		);

		$this->assertCount(2, $rows);
		$this->assertSame(['a', 'b', 1, 2], [$this->created[0]['sourceUuid'], $this->created[0]['targetUuid'], $this->created[0]['sourceRegister'], $this->created[0]['targetRegister']]);
		$this->assertSame(['b', 'a', 2, 1], [$this->created[1]['sourceUuid'], $this->created[1]['targetUuid'], $this->created[1]['sourceRegister'], $this->created[1]['targetRegister']]);
		$this->assertSame(ObjectRelation::ORIGIN_PROSE, $this->created[0]['origin']);
		$this->assertSame('p-3', $this->created[1]['anchor']);
		$this->assertSame('alice', $this->created[1]['createdBy']);
	}//end testANewMentionIsRecordedOnBothSides()

	public function testAMentionAlreadyRecordedOrToItselfWritesNothing(): void {
		$existing = new ObjectRelation();
		$existing->setTargetUuid('b');
		$this->mapper->method('findByAnchor')->willReturn([$existing]);

		$again = $this->recorder->recordProseReference(
			mention: new ProseMention(source: new RelationEndpoint(uuid: 'a'), target: new RelationEndpoint(uuid: 'b'), anchor: 'p-3')
		);
		$self  = $this->recorder->recordProseReference(
			mention: new ProseMention(source: new RelationEndpoint(uuid: 'a'), target: new RelationEndpoint(uuid: 'a'), anchor: 'p-3')
		);

		$this->assertSame([], $again);
		$this->assertSame([], $self);
		$this->assertSame([], $this->created);
	}//end testAMentionAlreadyRecordedOrToItselfWritesNothing()

	public function testWithdrawingAMentionRemovesTheFarSideToo(): void {
		$row = new ObjectRelation();
		$row->setTargetUuid('b');
		$this->mapper->method('findByAnchor')->with('a', 'p-3')->willReturn([$row]);
		$this->mapper->expects($this->exactly(2))->method('deleteByAnchor')->willReturnCallback(
			static fn (string $sourceUuid, string $anchor): int => ['b' => 1, 'a' => 2][$sourceUuid]
		);

		$this->assertSame(3, $this->recorder->withdrawProseReferences(sourceUuid: 'a', anchor: 'p-3'));
	}//end testWithdrawingAMentionRemovesTheFarSideToo()

	public function testRemovingAnUnknownLinkAnswersFalse(): void {
		$this->mapper->method('findByUuid')->willThrowException(new DoesNotExistException('none'));
		$this->mapper->expects($this->never())->method('delete');

		$this->assertFalse($this->recorder->remove(uuid: 'missing'));
	}//end testRemovingAnUnknownLinkAnswersFalse()

	public function testRemovingAKnownLinkDeletesIt(): void {
		$row = new ObjectRelation();
		$this->mapper->method('findByUuid')->with('rel-1')->willReturn($row);
		$this->mapper->expects($this->once())->method('delete')->with($row)->willReturn($row);

		$this->assertTrue($this->recorder->remove(uuid: 'rel-1'));
	}//end testRemovingAKnownLinkDeletesIt()
}//end class
