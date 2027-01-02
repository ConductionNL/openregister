<?php

/**
 * OwnershipCascader: a handover is carried to the direct children that shared the parent's previous owner.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers use positional args.

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\PartialObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Rbac\ObjectLookup;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipCascader;
use OCA\OpenRegister\Service\Rbac\OwnershipChildReader;
use OCA\OpenRegister\Service\Rbac\OwnershipHandover;
use OCA\OpenRegister\Service\Rbac\OwnershipLog;
use OCA\OpenRegister\Service\Rbac\OwnershipSources;
use OCA\OpenRegister\Service\Rbac\OwnershipTransferLink;
use OCA\OpenRegister\Service\Rbac\PrincipalDirectory;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/object-ownership/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\OwnedRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\OwnershipCascade::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\OwnershipChildReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\OwnershipHandover::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\OwnershipLog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\OwnershipSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\OwnershipTransferLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PrincipalDirectory::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\OwnershipCascader::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class OwnershipCascaderTest extends TestCase {

	/**
	 * The magic mapper the child reader asks for children.
	 *
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface&MockObject $magic;

	/**
	 * The logger behind the ownership log.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Every call the transfer closure received: [uuid, depth, newOwner].
	 *
	 * @var list<array{0: ?string, 1: int, 2: string}>
	 */
	private array $transfers = [];

	/**
	 * Uuids whose transfer throws.
	 *
	 * @var list<string>
	 */
	private array $failing = [];

	protected function setUp(): void {
		$this->magic  = $this->createMock(MagicMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function cascader(): OwnershipCascader {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn(new Register());
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());

		$log      = new OwnershipLog(logger: $this->logger);
		$transfer = function (OwnedRecord $record, OwnershipHandover $handover): array {
			$uuid = $record->object->getUuid();
			if (in_array($uuid, $this->failing, true) === true) {
				throw new RuntimeException('write refused');
			}

			$this->transfers[] = [$uuid, $record->depth, $handover->newOwner];
			return ['uuid' => $uuid, 'owner' => $handover->newOwner];
		};

		return new OwnershipCascader(
			children: new OwnershipChildReader(
				sources: new OwnershipSources(
					directory: new PrincipalDirectory(
						userManager: $this->createMock(IUserManager::class),
						groupManager: $this->createMock(IGroupManager::class)
					),
					lookup: new ObjectLookup(magicMapper: $this->magic, registerMapper: $registers, schemaMapper: $schemas)
				),
				log: $log
			),
			link: new OwnershipTransferLink(log: $log, transfer: \Closure::fromCallable($transfer))
		);
	}

	private function object(?string $uuid, ?string $owner, string $class=ObjectEntity::class): ObjectEntity {
		$object = new $class();
		$object->setUuid($uuid);
		$object->setOwner($owner);
		$object->setRegister('1');
		$object->setSchema('2');
		return $object;
	}

	private function parent(?string $uuid='parent', ?string $owner='alice', int $depth=0): OwnedRecord {
		return new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->object($uuid, $owner), depth: $depth);
	}

	public function testChildrenOfThePreviousOwnerAreHandedOverOneLevelDeeper(): void {
		$this->magic->expects($this->once())->method('findByRelationUsingRelationsColumn')->with('parent')
			->willReturn([$this->object('c1', 'alice'), $this->object('c2', 'alice')]);

		$outcomes = $this->cascader()->carry(parent: $this->parent(depth: 2), handover: new OwnershipHandover(newOwner: 'bob', cascade: true));

		$this->assertSame([['uuid' => 'c1', 'owner' => 'bob'], ['uuid' => 'c2', 'owner' => 'bob']], $outcomes);
		$this->assertSame([['c1', 3, 'bob'], ['c2', 3, 'bob']], $this->transfers);
	}

	public function testAChildWithAnotherOwnerIsLeftAlone(): void {
		$this->magic->method('findByRelationUsingRelationsColumn')
			->willReturn([$this->object('mine', 'alice'), $this->object('theirs', 'carol'), $this->object('nobody', null)]);

		$outcomes = $this->cascader()->carry(parent: $this->parent(), handover: new OwnershipHandover(newOwner: 'bob', cascade: true));

		$this->assertSame([['uuid' => 'mine', 'owner' => 'bob']], $outcomes);
	}

	public function testAChildAlreadyVisitedIsNotHandedOverTwice(): void {
		$this->magic->method('findByRelationUsingRelationsColumn')
			->willReturn([$this->object('seen', 'alice'), $this->object('fresh', 'alice')]);
		$handover = new OwnershipHandover(newOwner: 'bob', cascade: true);
		$handover->visit('seen');

		$outcomes = $this->cascader()->carry(parent: $this->parent(), handover: $handover);

		$this->assertSame([['uuid' => 'fresh', 'owner' => 'bob']], $outcomes);
	}

	/**
	 * A parent without a uuid or a previous owner has nothing to cascade from.
	 *
	 * @param string|null $uuid  The parent's uuid.
	 * @param string|null $owner The parent's owner before the handover.
	 *
	 * @return void
	 */
	#[DataProvider('parentsThatSeedNothing')]
	public function testAParentWithoutUuidOrOwnerSeedsNoCascade(?string $uuid, ?string $owner): void {
		$this->magic->expects($this->never())->method('findByRelationUsingRelationsColumn');

		$outcomes = $this->cascader()->carry(parent: $this->parent($uuid, $owner), handover: new OwnershipHandover(newOwner: 'bob', cascade: true));

		$this->assertSame([], $outcomes);
		$this->assertSame([], $this->transfers);
	}

	/**
	 * @return array<string, array{0: ?string, 1: ?string}>
	 */
	public static function parentsThatSeedNothing(): array {
		return [
			'no uuid' => [null, 'alice'],
			'no owner' => ['parent', null],
			'empty owner' => ['parent', ''],
		];
	}

	public function testAPartialChildIsReadWholeBeforeItIsHandedOver(): void {
		$whole = $this->object('c1', 'alice');
		$this->magic->method('findByRelationUsingRelationsColumn')
			->willReturn([$this->object('c1', 'alice', PartialObjectEntity::class)]);
		$this->magic->expects($this->once())->method('findAcross')
			->with($this->callback(static fn (MagicIdentifierFind $find): bool => $find->identifier === 'c1'))
			->willReturn(['object' => $whole]);

		$outcomes = $this->cascader()->carry(parent: $this->parent(), handover: new OwnershipHandover(newOwner: 'bob', cascade: true));

		$this->assertSame([['uuid' => 'c1', 'owner' => 'bob']], $outcomes);
	}

	public function testAPartialChildThatCannotBeReadWholeIsSkipped(): void {
		$this->magic->method('findByRelationUsingRelationsColumn')
			->willReturn([$this->object('gone', 'alice', PartialObjectEntity::class), $this->object('c2', 'alice')]);
		$this->magic->method('findAcross')->willReturn([]);

		$outcomes = $this->cascader()->carry(parent: $this->parent(), handover: new OwnershipHandover(newOwner: 'bob', cascade: true));

		$this->assertSame([['uuid' => 'c2', 'owner' => 'bob']], $outcomes);
	}

	public function testAFailedTransferIsLoggedAndTheOtherChildrenStillMove(): void {
		$this->failing = ['broken'];
		$this->magic->method('findByRelationUsingRelationsColumn')
			->willReturn([$this->object('broken', 'alice'), $this->object('c2', 'alice')]);
		$this->logger->expects($this->once())->method('warning')->with(
			'[ObjectOwnershipService] Could not carry a handover to a child record',
			$this->callback(static fn (array $context): bool => $context['uuid'] === 'broken' && $context['error'] === 'write refused')
		);

		$outcomes = $this->cascader()->carry(parent: $this->parent(), handover: new OwnershipHandover(newOwner: 'bob', cascade: true));

		$this->assertSame([['uuid' => 'c2', 'owner' => 'bob']], $outcomes);
	}

	public function testNoChildrenMeansNoOutcomes(): void {
		$this->magic->method('findByRelationUsingRelationsColumn')->willReturn([]);

		$this->assertSame([], $this->cascader()->carry(parent: $this->parent(), handover: new OwnershipHandover(newOwner: 'bob', cascade: true)));
	}

	public function testTheCascadeDepthLimitIsFive(): void {
		$this->assertSame(5, OwnershipCascader::MAX_DEPTH);
	}
}
