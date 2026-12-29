<?php

/**
 * The upgrade step moves object files out of people's homes on a real Nextcloud.
 *
 * Before object-files-follow-object-access an object's folder was made in the
 * home of whoever saved first. This test builds that layout on an installed
 * instance (two people's homes each holding a folder of the same register),
 * runs the real repair step, and checks what a reader holds afterwards: the
 * file ids, the stored folder ids, a public link and a handler's file list.
 * It needs a real, installed Nextcloud with OpenRegister enabled and fails
 * rather than skips without one, so a skipped proof never reads as a passed one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Integration;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectInsert;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Files\Controller\FilesController;
use OCA\OpenRegister\Files\Repair\MoveObjectFilesToOpenRegisterAccount;
use OCA\OpenRegister\Service\File\DocumentStore;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Migration\IOutput;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * object-files-follow-object-access 4.5.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFilesMoveIntoTheAccountTest extends TestCase {

	/**
	 * Unique suffix of this run.
	 *
	 * @var string
	 */
	private string $suffix = '';

	/**
	 * People made by this run: alice, bob, the handler and a stranger.
	 *
	 * @var array<string, IUser>
	 */
	private array $people = [];

	/**
	 * The handlers group of this run.
	 *
	 * @var string
	 */
	private string $group = '';

	/**
	 * The organisation the objects belong to; the handler and the stranger are members.
	 *
	 * @var string
	 */
	private string $organisation = '';

	/**
	 * Rows to delete afterwards, per table.
	 *
	 * @var array<string, list<int>>
	 */
	private array $created = [];

	/**
	 * Magic tables to drop afterwards.
	 *
	 * @var list<string>
	 */
	private array $tables = [];

	/**
	 * Node ids in the openregister account's home to delete afterwards.
	 *
	 * @var list<int>
	 */
	private array $nodes = [];

	/**
	 * Require a real, installed Nextcloud; fail when there is none.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$serverRoot = '';
		if (class_exists(\OC::class, false) === true && isset(\OC::$SERVERROOT) === true) {
			$serverRoot = (string)\OC::$SERVERROOT;
		}

		if ($serverRoot === '' || is_file($serverRoot . '/occ') === false || class_exists(\OC\Files\SetupManager::class) === false) {
			$this->fail('ObjectFilesMoveIntoTheAccountTest needs a real, installed Nextcloud; it fails rather than skips without one.');
		}

		// Sharing listens to file moves only once its app is loaded, and a PHPUnit process loads none by itself.
		\OC::$server->get(\OCP\App\IAppManager::class)->loadApps();

		$this->suffix = substr(str_replace('-', '', Uuid::v4()->toRfc4122()), 0, 8);
		$users = \OC::$server->get(IUserManager::class);
		if ($users->userExists(DocumentStore::ACCOUNT) === false) {
			$users->createUser(DocumentStore::ACCOUNT, 'Move-' . $this->suffix . '-Pass-9!');
		}

		foreach (['alice', 'bob', 'handler', 'stranger'] as $role) {
			$person = $users->createUser('move-' . $role . '-' . $this->suffix, 'Move-' . $this->suffix . '-Pass-9!');
			$this->assertInstanceOf(IUser::class, $person, 'the ' . $role . ' account could not be created');
			$this->people[$role] = $person;
		}

		$this->group = 'move-handlers-' . $this->suffix;
		$groups = \OC::$server->get(IGroupManager::class);
		$groups->createGroup($this->group)?->addUser($this->people['handler']);
	}//end setUp()

	/**
	 * Remove what this run made.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		\OC::$server->get(IUserSession::class)->setUser(null);

		$home = \OC::$server->get(IRootFolder::class)->getUserFolder(DocumentStore::ACCOUNT);
		foreach ($this->nodes as $nodeId) {
			try {
				$home->getFirstNodeById($nodeId)?->delete();
			} catch (\Throwable $e) {
				// Already gone.
			}
		}

		$db = \OC::$server->get(IDBConnection::class);
		foreach ($this->tables as $table) {
			try {
				$db->prepare('DROP TABLE IF EXISTS ' . $table)->execute();
			} catch (\Throwable $e) {
				// Already gone.
			}
		}

		foreach ($this->created as $table => $ids) {
			foreach ($ids as $id) {
				$qb = $db->getQueryBuilder();
				$qb->delete($table)->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
				$qb->executeStatement();
			}
		}

		foreach ($this->people as $person) {
			$person->delete();
		}

		\OC::$server->get(IGroupManager::class)->get($this->group)?->delete();
		$this->resetFilesystem();

		parent::tearDown();
	}//end tearDown()

	/**
	 * Two homes hold folders of one register; the step moves them and every reference still holds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function testTwoHomesMoveIntoTheAccountAndEveryReferenceHolds(): void {
		// GIVEN a register whose handlers group may read its objects, with two objects that each hold a file.
		[$register, $schema, $first, $second] = $this->twoObjectsInANewRegister();
		$files = \OC::$server->get(FileService::class);
		$report = $files->addFile(objectEntity: $first, fileName: 'report.txt', content: 'report of the first object');
		$notes = $files->addFile(objectEntity: $second, fileName: 'notes.txt', content: 'notes of the second object');
		$reportId = (int)$report->getId();
		$notesId = (int)$notes->getId();
		$first = $this->find(register: $register, schema: $schema, uuid: $first->getUuid());
		$second = $this->find(register: $register, schema: $schema, uuid: $second->getUuid());
		$firstFolderId = (int)$first->getFolder();
		$secondFolderId = (int)$second->getFolder();
		$this->assertGreaterThan(0, $firstFolderId, 'fixture: the first object stores no folder');
		$this->assertGreaterThan(0, $secondFolderId, 'fixture: the second object stores no folder');

		$registerFolder = $report->getParent()->getParent();
		$registerFolderId = (int)$registerFolder->getId();
		$this->nodes[] = $registerFolderId;
		$registerFolderName = $registerFolder->getName();
		$objectFolderName = [$first->getUuid() => $report->getParent()->getName(), $second->getUuid() => $notes->getParent()->getName()];

		// AND the pre-change layout: the first object's folder in alice's home, the second in bob's,
		// each under its own folder of the register, both holding a loose file of the same name.
		$alice = $this->people['alice'];
		$bob = $this->people['bob'];
		$this->moveIntoHome(folderId: $firstFolderId, person: $alice, registerFolderName: $registerFolderName, looseFile: 'alice wrote this');
		$this->moveIntoHome(folderId: $secondFolderId, person: $bob, registerFolderName: $registerFolderName, looseFile: 'bob wrote this');
		$this->resetFilesystem();
		$this->assertSame(
			$firstFolderId,
			(int)$this->homeOf(person: $alice)->get(DocumentStore::DEFAULT_ROOT . '/' . $registerFolderName . '/' . $objectFolderName[$first->getUuid()])->getId(),
			'fixture: the move into alice\'s home did not keep the folder id'
		);

		// AND a public link on the first file, made by alice, as a person published it before the change.
		$token = $this->publishAs(person: $alice, fileId: $reportId);
		$this->assertSame('report of the first object', $this->publicBytes(token: $token), 'fixture: the public link does not serve the file');
		$this->assertSame($alice->getUID(), $this->shareOwner(token: $token), 'fixture: the link is not alice\'s');

		// AND both people signed in once, which is how the step finds their homes.
		$alice->updateLastLoginTimestamp();
		$bob->updateLastLoginTimestamp();

		// WHEN the upgrade step runs.
		$output = $this->collectingOutput();
		\OC::$server->get(MoveObjectFilesToOpenRegisterAccount::class)->run($output);
		$this->resetFilesystem();

		// THEN it reports what it moved and left nothing behind.
		$said = implode("\n", $output->lines);
		$this->assertStringNotContainsString('not moved', $said, "the step skipped:\n" . $said);
		$this->assertStringContainsString('Object files:', $said, "the step reported no tally:\n" . $said);
		$this->assertFalse($this->homeOf(person: $alice)->nodeExists(DocumentStore::DEFAULT_ROOT), 'alice\'s home still holds a managed folder');
		$this->assertFalse($this->homeOf(person: $bob)->nodeExists(DocumentStore::DEFAULT_ROOT), 'bob\'s home still holds a managed folder');

		// AND every file keeps its id and its bytes, now in the openregister account's home.
		$account = $this->homeOf(person: null);
		$movedReport = $account->getFirstNodeById($reportId);
		$movedNotes = $account->getFirstNodeById($notesId);
		$this->assertInstanceOf(File::class, $movedReport, 'the first file\'s id does not resolve in the openregister home');
		$this->assertInstanceOf(File::class, $movedNotes, 'the second file\'s id does not resolve in the openregister home');
		$this->assertSame('report of the first object', $movedReport->getContent());
		$this->assertSame('notes of the second object', $movedNotes->getContent());

		// AND the stored folder ids resolve, so nothing is recreated: the register's, and each object's.
		$this->assertSame($registerFolderId, (int)$movedReport->getParent()->getParent()->getId(), 'the first object\'s folder did not land in the register folder');
		$this->assertSame($registerFolderId, (int)$movedNotes->getParent()->getParent()->getId(), 'the two homes\' register folders were not merged');
		$folders = \OC::$server->get(FolderManagementHandler::class);
		$first = $this->find(register: $register, schema: $schema, uuid: $first->getUuid());
		$second = $this->find(register: $register, schema: $schema, uuid: $second->getUuid());
		$this->assertSame($firstFolderId, (int)$folders->getObjectFolder($first)?->getId(), 'the first object\'s stored folder id no longer resolves');
		$this->assertSame($secondFolderId, (int)$folders->getObjectFolder($second)?->getId(), 'the second object\'s stored folder id no longer resolves');

		// AND the clashing name got a suffix instead of replacing the other file.
		$merged = $account->getFirstNodeById($registerFolderId);
		$this->assertInstanceOf(Folder::class, $merged);
		$loose = [];
		foreach (['readme.txt', 'readme (1).txt'] as $name) {
			$this->assertTrue($merged->nodeExists($name), $name . ' is missing from the merged register folder');
			$loose[] = $merged->get($name)->getContent();
		}

		sort($loose);
		$this->assertSame(['alice wrote this', 'bob wrote this'], $loose, 'a clashing file replaced the other');

		// AND the public link still serves the file, now owned by the openregister account.
		$this->assertSame(DocumentStore::ACCOUNT, $this->shareOwner(token: $token), 'the link share was not re-owned');
		$this->assertSame('report of the first object', $this->publicBytes(token: $token), 'the public link no longer serves the file');

		// AND a handler, who could never reach alice's home, now lists the object's file; a stranger gets 404.
		$listed = $this->listFilesAs(person: $this->people['handler'], register: $register, schema: $schema, object: $first);
		$this->assertSame(200, $listed->getStatus(), 'the handler could not list the files: ' . json_encode($listed->getData()));
		$this->assertContains($reportId, $this->listedIds(response: $listed), 'the handler\'s list does not hold the moved file');
		$refused = $this->listFilesAs(person: $this->people['stranger'], register: $register, schema: $schema, object: $first);
		$this->assertSame(404, $refused->getStatus(), 'a stranger reached the object\'s files');

		// AND a second run finds nothing left to move.
		$again = $this->collectingOutput();
		\OC::$server->get(MoveObjectFilesToOpenRegisterAccount::class)->run($again);
		$this->assertStringContainsString('Object files:', implode("\n", $again->lines));
		$this->assertSame($reportId, (int)$this->homeOf(person: null)->getFirstNodeById($reportId)?->getId(), 'a second run moved the file again');
	}//end testTwoHomesMoveIntoTheAccountAndEveryReferenceHolds()

	/**
	 * A register with one schema its handlers group may read, and two objects in it.
	 *
	 * @return array{0: Register, 1: Schema, 2: ObjectEntity, 3: ObjectEntity}
	 */
	private function twoObjectsInANewRegister(): array {
		$schema = \OC::$server->get(SchemaMapper::class)->createFromArray(
			[
				'title' => 'Move schema ' . $this->suffix,
				'description' => 'ObjectFilesMoveIntoTheAccountTest',
				'properties' => ['title' => ['type' => 'string', 'title' => 'Title', 'maxLength' => 255]],
				'authorization' => ['read' => [$this->group]],
			]
		);
		$this->created['openregister_schemas'][] = (int)$schema->getId();

		$register = \OC::$server->get(RegisterMapper::class)->createFromArray(
			[
				'title' => 'Move register ' . $this->suffix,
				'description' => 'ObjectFilesMoveIntoTheAccountTest',
				'schemas' => [(int)$schema->getId()],
			]
		);
		$this->created['openregister_registers'][] = (int)$register->getId();

		// One organisation holds the objects, the handler and the stranger, so what refuses the
		// stranger is the schema's read rule, not tenancy.
		$organisations = \OC::$server->get(OrganisationMapper::class);
		$organisation = new Organisation();
		$organisation->setName('Move organisation ' . $this->suffix);
		$organisation = $organisations->save($organisation);
		$this->created['openregister_organisations'][] = (int)$organisation->getId();
		$this->organisation = (string)$organisation->getUuid();
		foreach (['handler', 'stranger'] as $role) {
			$organisations->addUserToOrganisation($this->organisation, $this->people[$role]->getUID());
		}

		$mapper = \OC::$server->get(MagicMapper::class);
		$mapper->ensureTableForRegisterSchema($register, $schema);
		$this->tables[] = 'oc_' . $mapper->getTableNameForRegisterSchema($register, $schema);

		$objects = [];
		foreach (['First', 'Second'] as $title) {
			$entity = new ObjectEntity();
			$entity->setUuid(Uuid::v4()->toRfc4122());
			$entity->setRegister((string)$register->getId());
			$entity->setSchema((string)$schema->getId());
			$entity->setObject(['title' => $title . ' ' . $this->suffix]);
			$entity->setOwner($this->people['alice']->getUID());
			$entity->setOrganisation($this->organisation);
			$objects[] = $mapper->insertObjectIn(new RegisterSchema(register: $register, schema: $schema), new MagicObjectInsert(entity: $entity, dispatchEvents: false, failIfExists: false));
		}

		return [$register, $schema, $objects[0], $objects[1]];
	}//end twoObjectsInANewRegister()

	/**
	 * An object as stored, past RBAC and multitenancy.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 * @param string   $uuid     The object's uuid.
	 *
	 * @return ObjectEntity
	 */
	private function find(Register $register, Schema $schema, string $uuid): ObjectEntity {
		return \OC::$server->get(MagicMapper::class)->find($uuid, $register, $schema, _rbac: false, _multitenancy: false);
	}//end find()

	/**
	 * Move an object folder from the openregister home into a person's home, under `Open Registers/<register folder>`,
	 * and put a loose `readme.txt` beside it.
	 *
	 * @param int    $folderId           The object folder's id.
	 * @param IUser  $person             Whose home it goes to.
	 * @param string $registerFolderName The register folder's name.
	 * @param string $looseFile          The loose file's content.
	 *
	 * @return void
	 */
	private function moveIntoHome(int $folderId, IUser $person, string $registerFolderName, string $looseFile): void {
		$node = $this->homeOf(person: null)->getFirstNodeById($folderId);
		$this->assertInstanceOf(Folder::class, $node, 'fixture: object folder ' . $folderId . ' is not in the openregister home');

		$home = $this->homeOf(person: $person);
		$root = $home->newFolder(DocumentStore::DEFAULT_ROOT);
		$registerFolder = $root->newFolder($registerFolderName);
		$node->move($registerFolder->getPath() . '/' . $node->getName());
		$registerFolder->newFile('readme.txt', $looseFile);
	}//end moveIntoHome()

	/**
	 * A person's home, or the openregister account's when no person is named.
	 *
	 * @param IUser|null $person The person.
	 *
	 * @return Folder
	 */
	private function homeOf(?IUser $person): Folder {
		$uid = DocumentStore::ACCOUNT;
		if ($person !== null) {
			$uid = $person->getUID();
		}

		return \OC::$server->get(IRootFolder::class)->getUserFolder($uid);
	}//end homeOf()

	/**
	 * Publish a file by a link share made by a person, as the person's own share.
	 *
	 * @param IUser $person The person.
	 * @param int   $fileId The file.
	 *
	 * @return string The share token.
	 */
	private function publishAs(IUser $person, int $fileId): string {
		$node = $this->homeOf(person: $person)->getFirstNodeById($fileId);
		$this->assertInstanceOf(File::class, $node, 'fixture: the file is not in ' . $person->getUID() . '\'s home');

		$shares = \OC::$server->get(IShareManager::class);
		$share = $shares->newShare();
		$share->setNode($node)
			->setShareType(IShare::TYPE_LINK)
			->setPermissions(\OCP\Constants::PERMISSION_READ)
			->setSharedBy($person->getUID())
			->setShareOwner($person->getUID());
		$share = $shares->createShare($share);
		$this->created['share'][] = (int)$share->getId();

		return (string)$share->getToken();
	}//end publishAs()

	/**
	 * The owner of a link share, as stored.
	 *
	 * @param string $token The share token.
	 *
	 * @return string
	 */
	private function shareOwner(string $token): string {
		$qb = \OC::$server->get(IDBConnection::class)->getQueryBuilder();
		$qb->select('uid_owner')->from('share')->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));

		return (string)$qb->executeQuery()->fetchOne();
	}//end shareOwner()

	/**
	 * The bytes the public link serves: the share resolved by its token, signed out, as the public share page does.
	 *
	 * @param string $token The share token.
	 *
	 * @return string
	 */
	private function publicBytes(string $token): string {
		$session = \OC::$server->get(IUserSession::class);
		$signedIn = $session->getUser();
		$session->setUser(null);
		try {
			$node = \OC::$server->get(IShareManager::class)->getShareByToken($token)->getNode();
			$this->assertInstanceOf(File::class, $node, 'the link does not resolve to a file');
			return $node->getContent();
		} finally {
			$session->setUser($signedIn);
		}
	}//end publicBytes()

	/**
	 * The file list of an object as a person asks for it.
	 *
	 * @param IUser        $person   The person.
	 * @param Register     $register The register.
	 * @param Schema       $schema   The schema.
	 * @param ObjectEntity $object   The object.
	 *
	 * @return JSONResponse
	 */
	private function listFilesAs(IUser $person, Register $register, Schema $schema, ObjectEntity $object): JSONResponse {
		$session = \OC::$server->get(IUserSession::class);
		$session->setUser($person);
		\OC::$server->get(OrganisationService::class)->setActiveOrganisation($this->organisation);
		try {
			return \OC::$server->get(FilesController::class)->index((string)$register->getId(), (string)$schema->getId(), (string)$object->getUuid());
		} finally {
			$session->setUser(null);
		}
	}//end listFilesAs()

	/**
	 * The file ids in a file list response.
	 *
	 * @param JSONResponse $response The response.
	 *
	 * @return list<int>
	 */
	private function listedIds(JSONResponse $response): array {
		$data = $response->getData();
		$rows = $data['results'] ?? $data;
		if (is_array($rows) === false) {
			return [];
		}

		return array_values(array_map(static fn (array $row): int => (int)($row['id'] ?? 0), $rows));
	}//end listedIds()

	/**
	 * An IOutput that keeps every line.
	 *
	 * @return IOutput&object{lines: list<string>}
	 */
	private function collectingOutput(): IOutput {
		return new class implements IOutput {
			/**
			 * Every line written.
			 *
			 * @var list<string>
			 */
			public array $lines = [];

			/**
			 * Keep a debug line.
			 *
			 * @param string $message The line.
			 *
			 * @return void
			 */
			public function debug(string $message): void {
				$this->lines[] = $message;
			}

			/**
			 * Keep an info line.
			 *
			 * @param string $message The line.
			 *
			 * @return void
			 */
			public function info($message): void {
				$this->lines[] = (string)$message;
			}

			/**
			 * Keep a warning line.
			 *
			 * @param string $message The line.
			 *
			 * @return void
			 */
			public function warning($message): void {
				$this->lines[] = (string)$message;
			}

			/**
			 * No progress is kept.
			 *
			 * @param integer $max Steps.
			 *
			 * @return void
			 */
			public function startProgress($max = 0): void {
			}

			/**
			 * No progress is kept.
			 *
			 * @param integer $step        Steps.
			 * @param string  $description What.
			 *
			 * @return void
			 */
			public function advance($step = 1, $description = ''): void {
			}

			/**
			 * No progress is kept.
			 *
			 * @return void
			 */
			public function finishProgress(): void {
			}
		};
	}//end collectingOutput()

	/**
	 * Forget this process's mounts, so moved nodes are read from the cache afresh.
	 *
	 * @return void
	 */
	private function resetFilesystem(): void {
		$setup = \OC::$server->get(\OC\Files\SetupManager::class);
		$setup->tearDown();
		$account = \OC::$server->get(IUserManager::class)->get(DocumentStore::ACCOUNT);
		if ($account !== null) {
			$setup->setupForUser($account);
		}
	}//end resetFilesystem()
}//end class
