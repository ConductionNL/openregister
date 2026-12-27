<?php

/**
 * Unit tests for RelationLineageRecorder: split and derivation links, and the inheritance of parent values.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelationMapperInterface;
use OCA\OpenRegister\Service\Relation\Derivation;
use OCA\OpenRegister\Service\Relation\ParentInheritance;
use OCA\OpenRegister\Service\Relation\ProvenanceLink;
use OCA\OpenRegister\Service\Relation\RelationLineageRecorder;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The recorder writes one relation row per split or derivation, with the acting user, and fills a child's
 * empty fields from its parent without overruling a value the child already carries.
 */
class RelationLineageRecorderTest extends TestCase {

	/** @var array<int, array<string, mixed>> Rows handed to the mapper. */
	private array $created = [];

	public function testASplitLinksTheNewObjectToItsSourceAsTheActingUser(): void {
		$source  = $this->object(uuid: 'src', register: '3', schema: '9');
		$created = $this->object(uuid: 'new', register: '3', schema: 'not-a-number');

		$this->recorder(uid: 'alice')->recordSplit(source: $source, created: $created, link: new ProvenanceLink(entry: 'entry-1', relationType: 'splitFrom'));

		$this->assertSame(
			[
				'sourceUuid' => 'new',
				'sourceRegister' => 3,
				'sourceSchema' => null,
				'targetUuid' => 'src',
				'targetRegister' => 3,
				'targetSchema' => 9,
				'kind' => ObjectRelation::KIND_OBJECT,
				'origin' => ObjectRelation::ORIGIN_SPLIT,
				'relationType' => 'splitFrom',
				'sourceEntry' => 'entry-1',
				'createdBy' => 'alice',
			],
			$this->created[0]
		);
	}//end testASplitLinksTheNewObjectToItsSourceAsTheActingUser()

	public function testWithoutASessionTheSplitHasNoActorAndNoLinkDetails(): void {
		(new RelationLineageRecorder(mapper: $this->mapper()))
			->recordSplit(source: $this->object(uuid: 'src'), created: $this->object(uuid: 'new'));

		$this->assertNull($this->created[0]['createdBy']);
		$this->assertNull($this->created[0]['relationType']);
		$this->assertNull($this->created[0]['sourceEntry']);
	}//end testWithoutASessionTheSplitHasNoActorAndNoLinkDetails()

	public function testInheritanceFillsOnlyTheGapsTheParentCanFill(): void {
		$parent = $this->object(uuid: 'p');
		$parent->setObject(['owner' => 'team-a', 'zaaktype' => 'zt-1', 'status' => '', 'theme' => null]);

		$result = $this->recorder(uid: 'alice')->inherit(
			inheritance: new ParentInheritance(
				parent: $parent,
				childData: ['owner' => 'team-b', 'zaaktype' => '', 'title' => 'child'],
				inherits: ['ownerRole' => 'owner', 'typeRole' => 'zaaktype', 'statusRole' => 'status', 'themeRole' => 'theme']
			)
		);

		// The child's own owner stays, its empty zaaktype is filled, and the parent's empty values fill nothing.
		$this->assertSame(['owner' => 'team-b', 'zaaktype' => 'zt-1', 'title' => 'child'], $result['data']);
		$this->assertSame(['typeRole' => ['property' => 'zaaktype', 'value' => 'zt-1']], $result['inherited']);
		$this->assertSame([], $this->created);
	}//end testInheritanceFillsOnlyTheGapsTheParentCanFill()

	public function testADerivationRecordsWhatWasInherited(): void {
		$derivation = new Derivation(
			parent: $this->object(uuid: 'p', register: '1', schema: '2'),
			child: $this->object(uuid: 'c', register: '1', schema: '5'),
			link: new ProvenanceLink(entry: 'e', relationType: 'derivedFrom'),
			inherited: ['typeRole' => ['property' => 'zaaktype', 'value' => 'zt-1']]
		);

		$this->recorder(uid: 'bob')->recordDerived(derivation: $derivation);

		$row = $this->created[0];
		$this->assertSame('c', $row['sourceUuid']);
		$this->assertSame('p', $row['targetUuid']);
		$this->assertSame(ObjectRelation::ORIGIN_DERIVE, $row['origin']);
		$this->assertSame('derivedFrom', $row['relationType']);
		$this->assertSame(['typeRole' => ['property' => 'zaaktype', 'value' => 'zt-1']], $row['inherited']);
		$this->assertSame('bob', $row['createdBy']);
	}//end testADerivationRecordsWhatWasInherited()

	public function testADerivationThatInheritedNothingRecordsNull(): void {
		$this->recorder(uid: 'bob')->recordDerived(
			derivation: new Derivation(parent: $this->object(uuid: 'p'), child: $this->object(uuid: 'c'))
		);

		$this->assertNull($this->created[0]['inherited']);
	}//end testADerivationThatInheritedNothingRecordsNull()

	/**
	 * A mapper that keeps every row it is asked to create.
	 *
	 * @return ObjectRelationMapperInterface
	 */
	private function mapper(): ObjectRelationMapperInterface {
		$mapper = $this->createMock(ObjectRelationMapperInterface::class);
		$mapper->method('createFromArray')->willReturnCallback(
			function (array $data): ObjectRelation {
				$this->created[] = $data;

				return new ObjectRelation();
			}
		);

		return $mapper;
	}//end mapper()

	/**
	 * A recorder whose session is signed in as the given user.
	 *
	 * @param string $uid The user id.
	 *
	 * @return RelationLineageRecorder
	 */
	private function recorder(string $uid): RelationLineageRecorder {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new RelationLineageRecorder(mapper: $this->mapper(), userSession: $session);
	}//end recorder()

	/**
	 * An object with a uuid, register and schema.
	 *
	 * @param string      $uuid     The uuid.
	 * @param string|null $register The register id.
	 * @param string|null $schema   The schema id.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, ?string $register = null, ?string $schema = null): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister($register);
		$object->setSchema($schema);

		return $object;
	}//end object()
}//end class
