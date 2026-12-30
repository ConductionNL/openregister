<?php

/**
 * OwnerFolderWalk finds the nearest stored node and the nearest folder named like a UUID, and stops on what it cannot read.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-file-writes-honour-the-frozen-and-archived-marker-req-oas-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\Support;

use OCA\OpenRegister\Listener\Support\OwnerFolderWalk;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Listener\Support\OwnerFolderWalk::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
class OwnerFolderWalkTest extends TestCase {

	private const UUID = '0b6f1c2e-6f3a-4c55-9d1e-3a2b1c0d9e8f';

	/**
	 * A folder node with a name, an id and a parent.
	 */
	private function folder(string $name, int $id, ?Node $parent): Node {
		$node = $this->createMock(Node::class);
		$node->method('getName')->willReturn($name);
		$node->method('getId')->willReturn($id);
		$node->method('getParent')->willReturn($parent);
		return $node;
	}

	public function testAStoredNodeIsItsOwnNearestStoredNode(): void {
		$owner = $this->createMock(IUser::class);
		$node = $this->createMock(Node::class);
		$node->method('getOwner')->willReturn($owner);
		$node->method('getId')->willReturn(12);

		self::assertSame(['owner' => $owner, 'id' => 12, 'exact' => true], (new OwnerFolderWalk())->nearestStored(node: $node));
	}

	public function testANodeNotStoredYetStandsForItsNearestStoredAncestor(): void {
		$owner = $this->createMock(IUser::class);
		$parent = $this->createMock(Node::class);
		$parent->method('getOwner')->willReturn($owner);
		$parent->method('getId')->willReturn(7);
		$node = $this->createMock(Node::class);
		$node->method('getOwner')->willThrowException(new NotFoundException('not stored'));
		$node->method('getParent')->willReturn($parent);

		self::assertSame(['owner' => $owner, 'id' => 7, 'exact' => false], (new OwnerFolderWalk())->nearestStored(node: $node));
	}

	public function testTheNearestUuidFolderAboveTheNodeIsTheCandidate(): void {
		$files = $this->folder(name: 'files', id: 1, parent: null);
		$objectFolder = $this->folder(name: self::UUID, id: 42, parent: $files);
		$sub = $this->folder(name: 'bijlagen', id: 43, parent: $objectFolder);
		$file = $this->folder(name: 'brief.pdf', id: 44, parent: $sub);

		self::assertSame(['uuid' => self::UUID, 'folderId' => 42], (new OwnerFolderWalk())->candidateOwnerFolder(node: $file));
	}

	public function testTheWalkStopsAtTheHomeRootWithoutACandidate(): void {
		$files = $this->folder(name: 'files', id: 1, parent: null);
		$file = $this->folder(name: 'notes.txt', id: 2, parent: $files);

		self::assertNull((new OwnerFolderWalk())->candidateOwnerFolder(node: $file));
	}

	public function testIncludeSelfLetsTheNodeItselfBeTheOwnerFolder(): void {
		$objectFolder = $this->folder(name: self::UUID, id: 42, parent: null);

		$walk = new OwnerFolderWalk();

		self::assertNull($walk->candidateOwnerFolder(node: $objectFolder));
		self::assertSame(['uuid' => self::UUID, 'folderId' => 42], $walk->candidateOwnerFolder(node: $objectFolder, includeSelf: true));
	}

	/**
	 * A node not stored yet.
	 */
	private function unstored(?Node $parent): Node {
		$node = $this->createMock(Node::class);
		$node->method('getOwner')->willThrowException(new NotFoundException('not stored'));
		$node->method('getParent')->willReturn($parent);
		return $node;
	}

	public function testAnUnstoredNodeWhoseParentCannotBeReadHasNoNearestStoredNode(): void {
		$node = $this->createMock(Node::class);
		$node->method('getOwner')->willThrowException(new NotFoundException('not stored'));
		$node->method('getParent')->willThrowException(new NotFoundException('no parent'));

		self::assertNull((new OwnerFolderWalk())->nearestStored(node: $node));
	}

	public function testTheStoredSearchClimbsNoHigherThanMaxDepth(): void {
		$owner = $this->createMock(IUser::class);
		$stored = $this->createMock(Node::class);
		$stored->method('getOwner')->willReturn($owner);
		$stored->method('getId')->willReturn(3);

		// MAX_DEPTH - 1 unstored levels: the stored node is the last one looked at.
		$within = $stored;
		for ($i = 1; $i < OwnerFolderWalk::MAX_DEPTH; $i++) {
			$within = $this->unstored(parent: $within);
		}
		self::assertSame(['owner' => $owner, 'id' => 3, 'exact' => false], (new OwnerFolderWalk())->nearestStored(node: $within));

		// One level deeper: the stored node is out of reach.
		self::assertNull((new OwnerFolderWalk())->nearestStored(node: $this->unstored(parent: $within)));
	}

	public function testAFolderWhoseNameCannotBeReadEndsTheSearch(): void {
		$objectFolder = $this->folder(name: self::UUID, id: 42, parent: null);
		$unreadable = $this->createMock(Node::class);
		$unreadable->method('getName')->willThrowException(new NotFoundException('gone'));
		$unreadable->method('getParent')->willReturn($objectFolder);
		$file = $this->folder(name: 'brief.pdf', id: 44, parent: $unreadable);

		self::assertNull((new OwnerFolderWalk())->candidateOwnerFolder(node: $file));
	}
}
