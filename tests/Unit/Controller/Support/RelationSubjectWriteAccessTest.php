<?php

/**
 * Unit tests for RelationSubjectWriteAccess: who may change a relation, by its file, object or email.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\RelationSubjectWriteAccess;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\EmailLinkParentInterface;
use OCA\OpenRegister\Service\Decision\DecisionVisibility;
use OCA\OpenRegister\Service\Decision\RelationDecisionService;
use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use OCA\OpenRegister\Service\File\ManagedFileOwnerLookup;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class RelationSubjectWriteAccessTest extends TestCase {

	/**
	 * Root folder holding the user and account folders.
	 *
	 * @var IRootFolder
	 */
	private IRootFolder&MockObject $rootFolder;

	/**
	 * Permission handler that records every question.
	 *
	 * @var PermissionHandler
	 */
	private PermissionHandler&MockObject $permissions;

	/**
	 * Object table mapper.
	 *
	 * @var MagicMapper
	 */
	private MagicMapper&MockObject $magic;

	/**
	 * Schema mapper.
	 *
	 * @var SchemaMapper
	 */
	private SchemaMapper&MockObject $schemas;

	/**
	 * Email link parent lookup.
	 *
	 * @var EmailLinkParentInterface
	 */
	private EmailLinkParentInterface&MockObject $parents;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Every permission question asked, in order.
	 *
	 * @var list<PermissionAsk>
	 */
	private array $asked = [];

	protected function setUp(): void {
		$this->rootFolder  = $this->createMock(IRootFolder::class);
		$this->permissions = $this->createMock(PermissionHandler::class);
		$this->magic       = $this->createMock(MagicMapper::class);
		$this->schemas     = $this->createMock(SchemaMapper::class);
		$this->parents     = $this->createMock(EmailLinkParentInterface::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
		$this->asked       = [];
	}

	private function access(?ReviewPolicyFileOwners $fileOwners=null, bool $granted=true): RelationSubjectWriteAccess {
		$this->permissions->method('hasPermission')->willReturnCallback(
			function (PermissionAsk $ask) use ($granted): bool {
				$this->asked[] = $ask;
				return $granted;
			}
		);
		$args = EntityRelationsControllerFactory::args(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			entityRelationMapper: $this->createMock(EntityMentionDecisionsInterface::class),
			userSession: $this->createMock(IUserSession::class),
			rootFolder: $this->rootFolder,
			permissionHandler: $this->permissions,
			magicMapper: $this->magic,
			schemaMapper: $this->schemas,
			registerMapper: $this->createMock(RegisterMapper::class),
			emailLinkParents: $this->parents,
			logger: $this->logger,
			relationDecisions: $this->createMock(RelationDecisionService::class),
			decisionVisibility: $this->createMock(DecisionVisibility::class),
			groupManager: $this->createMock(IGroupManager::class),
			fileOwners: $fileOwners,
		);

		return new RelationSubjectWriteAccess(services: $args[1]);
	}

	private static function relation(?int $fileId=null, ?int $objectId=null, ?int $emailId=null): EntityRelation {
		$relation = new EntityRelation();
		$relation->setFileId($fileId);
		$relation->setObjectId($objectId);
		$relation->setEmailId($emailId);
		$relation->setSchemaId('3');

		return $relation;
	}

	/**
	 * The user's folder answers getById for one file with the given nodes.
	 *
	 * @param array<int, mixed> $nodes The nodes found.
	 *
	 * @return void
	 */
	private function userFolderHolds(array $nodes): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->willReturn($nodes);
		$this->rootFolder->method('getUserFolder')->willReturnCallback(
			function (string $userId) use ($folder): Folder {
				if ($userId !== 'anna') {
					throw new RuntimeException('unexpected folder ' . $userId);
				}

				return $folder;
			}
		);
	}

	private static function object(string $schema='3', string $owner='bob'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema($schema);
		$object->setOwner($owner);

		return $object;
	}

	public function testAWritableFileInTheUsersFolderAllowsTheChange(): void {
		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(true);
		$this->userFolderHolds([$file]);

		$this->assertTrue($this->access()->allows(relation: self::relation(fileId: 5, objectId: 9), userId: 'anna'));
		$this->assertSame([], $this->asked);
	}

	public function testAReadOnlyFileOrAFolderRefusesTheChange(): void {
		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(false);
		$this->userFolderHolds([$file]);
		$this->assertFalse($this->access()->allows(relation: self::relation(fileId: 5), userId: 'anna'));

		$this->setUp();
		$this->userFolderHolds([$this->createMock(Folder::class)]);
		$this->assertFalse($this->access()->allows(relation: self::relation(fileId: 5), userId: 'anna'));
	}

	public function testAFileOutsideTheUsersFolderWithoutFileOwnersIsRefused(): void {
		$this->userFolderHolds([]);

		$this->assertFalse($this->access(fileOwners: null)->allows(relation: self::relation(fileId: 5), userId: 'anna'));
		$this->assertSame([], $this->asked);
	}

	public function testAFileOutsideTheUsersFolderAsksForTheUpdateRightOnItsObject(): void {
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([]);
		$managed = $this->createMock(File::class);
		$account = $this->createMock(Folder::class);
		$account->method('getFirstNodeById')->with(5)->willReturn($managed);
		$this->rootFolder->method('getUserFolder')->willReturnMap([['anna', $userFolder], ['openregister', $account]]);
		$owner  = self::object(schema: '7', owner: 'carl');
		$lookup = $this->createMock(ManagedFileOwnerLookup::class);
		$lookup->expects($this->once())->method('find')->with($managed)->willReturn($owner);
		$schema = new Schema();
		$this->schemas->expects($this->once())->method('find')->with('7')->willReturn($schema);

		$allowed = $this->access(fileOwners: new ReviewPolicyFileOwners(rootFolder: $this->rootFolder, owners: $lookup))
			->allows(relation: self::relation(fileId: 5), userId: 'anna');

		$this->assertTrue($allowed);
		$this->assertCount(1, $this->asked);
		$this->assertSame('update', $this->asked[0]->action);
		$this->assertSame($schema, $this->asked[0]->schema);
		$this->assertSame($owner, $this->asked[0]->object);
		$this->assertSame('anna', $this->asked[0]->userId);
		$this->assertSame('carl', $this->asked[0]->objectOwner);
	}

	public function testAFailingFileOwnerLookupIsLoggedAndRefused(): void {
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([]);
		$this->rootFolder->method('getUserFolder')->willReturnCallback(
			static function (string $userId) use ($userFolder): Folder {
				if ($userId === 'anna') {
					return $userFolder;
				}

				throw new RuntimeException('no account folder');
			}
		);
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('could not be found, denying'),
			$this->callback(static fn (array $context): bool => $context['file_id'] === 5 && $context['error'] === 'no account folder')
		);

		$owners = new ReviewPolicyFileOwners(rootFolder: $this->rootFolder, owners: $this->createMock(ManagedFileOwnerLookup::class));
		$this->assertFalse($this->access(fileOwners: $owners)->allows(relation: self::relation(fileId: 5), userId: 'anna'));
		$this->assertSame([], $this->asked);
	}

	public function testAFailingFileCheckIsLoggedAndRefused(): void {
		$this->rootFolder->method('getUserFolder')->willThrowException(new RuntimeException('storage down'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('File-bound auth check raised exception'),
			$this->callback(static fn (array $context): bool => $context['file_id'] === 5 && $context['error'] === 'storage down')
		);

		$this->assertFalse($this->access()->allows(relation: self::relation(fileId: 5), userId: 'anna'));
	}

	public function testAnObjectRelationAsksForTheUpdateRightInTheRelationsSchema(): void {
		$object = self::object(schema: '99');
		$this->magic->expects($this->once())->method('find')->willReturn($object);
		$schema = new Schema();
		// The object is looked up in the relation's schema, and the update right is asked in it too.
		$this->schemas->expects($this->exactly(2))->method('find')->with('3')->willReturn($schema);

		$this->assertTrue($this->access()->allows(relation: self::relation(objectId: 9), userId: 'anna'));
		$this->assertSame($schema, $this->asked[0]->schema);
		$this->assertSame($object, $this->asked[0]->object);
		$this->assertSame('anna', $this->asked[0]->userId);
	}

	public function testARefusedUpdateRightRefusesTheChange(): void {
		$this->magic->method('find')->willReturn(self::object());
		$this->schemas->method('find')->willReturn(new Schema());

		$this->assertFalse($this->access(granted: false)->allows(relation: self::relation(objectId: 9), userId: 'anna'));
		$this->assertCount(1, $this->asked);
	}

	public function testAnObjectThatCannotBeFoundIsRefusedWithoutAsking(): void {
		$this->magic->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertFalse($this->access()->allows(relation: self::relation(objectId: 9), userId: 'anna'));
		$this->assertSame([], $this->asked);
	}

	public function testAnEmailRelationAsksForTheUpdateRightOnItsParentObject(): void {
		$this->parents->method('parentOf')->with(12)->willReturn(['objectUuid' => 'obj-1', 'registerId' => null]);
		$parent = self::object(schema: '4', owner: 'dina');
		$this->magic->expects($this->once())->method('find')->with('obj-1', null)->willReturn($parent);
		$schema = new Schema();
		$this->schemas->expects($this->once())->method('find')->with('4')->willReturn($schema);

		$this->assertTrue($this->access()->allows(relation: self::relation(emailId: 12), userId: 'anna'));
		$this->assertSame($parent, $this->asked[0]->object);
		$this->assertSame($schema, $this->asked[0]->schema);
		$this->assertSame('dina', $this->asked[0]->objectOwner);
	}

	public function testAnEmailParentSchemaThatCannotBeLoadedLogsTheEmailAndRefuses(): void {
		$this->parents->method('parentOf')->willReturn(['objectUuid' => 'obj-1', 'registerId' => null]);
		$this->magic->method('find')->willReturn(self::object(schema: '4'));
		$this->schemas->method('find')->willThrowException(new RuntimeException('no schema'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[EntityRelationsController] Email-bound auth check could not load parent schema, denying',
			$this->callback(static fn (array $context): bool => $context['email_id'] === 12 && $context['schema_id'] === '4')
		);

		$this->assertFalse($this->access()->allows(relation: self::relation(emailId: 12), userId: 'anna'));
		$this->assertSame([], $this->asked);
	}

	public function testAnEmailWithoutAParentObjectIsRefusedWithoutAsking(): void {
		$this->parents->method('parentOf')->willReturn(['objectUuid' => '', 'registerId' => null]);
		$this->magic->expects($this->never())->method('find');

		$this->assertFalse($this->access()->allows(relation: self::relation(emailId: 12), userId: 'anna'));
		$this->assertSame([], $this->asked);
	}

	public function testARelationWithoutAPositiveSubjectIdIsRefused(): void {
		$this->rootFolder->expects($this->never())->method('getUserFolder');
		$this->magic->expects($this->never())->method('find');
		$this->parents->expects($this->never())->method('parentOf');

		$this->assertFalse($this->access()->allows(relation: self::relation(fileId: 0, objectId: -1, emailId: null), userId: 'anna'));
		$this->assertSame([], $this->asked);
	}
}
