<?php

/**
 * A published file's digest is sealed on the audit chain, on a real Nextcloud.
 *
 * REQ-PFD-001: publish a file on an object through the file service, then read
 * the open digest record, check it against the SHA-256 of the bytes, find the
 * `file.published` row that sealed it, and verify the hash chain over that row
 * with the existing verifier (`AuditHashService::verifyChain()`).
 *
 * This test FAILS, never skips, without a Nextcloud: a skipped proof reads as a passed one.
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

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\FileDigestMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectInsert;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\AuditSealInterface;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\File\PublishedDigestService;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Publishing a file records its digest and seals it on the chain.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class PublishedDigestChainTest extends TestCase {

	/**
	 * The bytes of the published file.
	 */
	private const BYTES = "the published version of this document\n";

	/**
	 * Keeps this run's names apart from any other.
	 *
	 * @var string
	 */
	private string $suffix = '';

	/**
	 * The signed-in officer.
	 *
	 * @var IUser|null
	 */
	private ?IUser $officer = null;

	/**
	 * Rows to delete afterwards: table => ids.
	 *
	 * @var array<string, list<int>>
	 */
	private array $created = ['openregister_schemas' => [], 'openregister_registers' => []];

	/**
	 * Magic tables to drop afterwards.
	 *
	 * @var list<string>
	 */
	private array $tables = [];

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

		if ($serverRoot === '' || is_file($serverRoot . '/occ') === false) {
			$this->fail('PublishedDigestChainTest needs a real, installed Nextcloud; it fails rather than skips without one.');
		}

		\OC::$server->get(\OCP\App\IAppManager::class)->loadApps();
		$this->suffix = substr(str_replace('-', '', Uuid::v4()->toRfc4122()), 0, 8);

		$officer = \OC::$server->get(IUserManager::class)->createUser('digest-officer-' . $this->suffix, 'Digest-' . $this->suffix . '-Pass-9!');
		$this->assertInstanceOf(IUser::class, $officer, 'the officer account could not be created');
		$this->officer = $officer;
		\OC::$server->get(\OCP\IGroupManager::class)->get('admin')?->addUser($officer);
		\OC::$server->get(IUserSession::class)->setUser($officer);
	}//end setUp()

	/**
	 * Remove the fixtures. Audit rows stay: the trail is append-only.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		\OC::$server->get(IUserSession::class)->setUser(null);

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

		$this->officer?->delete();

		parent::tearDown();
	}//end tearDown()

	/**
	 * Publish a file and verify its digest and the chain over its seal.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function testPublishingSealsTheDigestOnAVerifiableChain(): void {
		// GIVEN an object with a private file.
		$object = $this->objectInANewRegister();
		$files = \OC::$server->get(FileService::class);
		$file = $files->addFile(objectEntity: $object, fileName: 'digest-' . $this->suffix . '.txt', content: self::BYTES, share: false);

		// WHEN the file is published.
		$files->publishFile(object: $object, file: (int)$file->getId());

		// THEN its open digest record holds the SHA-256 of the bytes.
		$record = \OC::$server->get(FileDigestMapper::class)->findOpenForFile((int)$file->getId());
		$this->assertNotNull($record, 'publishing recorded no digest');
		$this->assertSame(hash('sha256', self::BYTES), (string)$record->getSha256(), 'the digest is not the SHA-256 of the published bytes');

		// AND the existing verifier reads the file as identical to it.
		$digests = \OC::$server->get(PublishedDigestService::class);
		$this->assertSame(PublishedDigestService::IDENTICAL, $digests->verify($record, $file)['verdict']);

		// AND the file.published row that sealed it carries the digest and, once the
		// seal sweep has run as cron runs it, its chain hashes.
		$uuid = (string)$record->getAuditTrailUuid();
		$this->assertNotSame('', $uuid, 'the record names no sealing audit row');
		$this->sealTheTrail();
		$rows = \OC::$server->get(AuditTrailMapper::class)->findTrail(new ListQuery(limit: 1, filters: ['uuid' => $uuid]));
		$row = ($rows[0] ?? null);
		$this->assertInstanceOf(AuditTrail::class, $row, 'the sealing audit row is not on the trail');
		$this->assertSame('file.published', $row->getAction());
		$this->assertStringContainsString(hash('sha256', self::BYTES), (string)json_encode($row->getChanged()), 'the audit row does not carry the digest');
		$this->assertNotEmpty($row->getHash(), 'the sealing row is not sealed');
		$this->assertSame($digests->sealOf($record)['hash'], $row->getHash());

		// AND the hash chain verifies over the sealing row.
		$report = \OC::$server->get(AuditHashService::class)->verifyChain(from: (int)$row->getId(), to: (int)$row->getId());
		$this->assertNull($report['brokenAt'], 'the chain breaks at the sealing row: ' . json_encode($report));
		$this->assertSame(1, $report['entriesVerified'], 'the verifier did not read the sealing row: ' . json_encode($report));
	}//end testPublishingSealsTheDigestOnAVerifiableChain()

	/**
	 * Run the seal sweep until nothing is left unsealed, as AuditSealJob does on cron.
	 *
	 * @return void
	 */
	private function sealTheTrail(): void {
		$seal = \OC::$server->get(AuditSealInterface::class);
		for ($pass = 0; $pass < 50 && $seal->countUnsealed() > 0; $pass++) {
			$seal->sealUnsealed();
		}

		$this->assertSame(0, $seal->countUnsealed(), 'the seal sweep left rows unsealed');
	}//end sealTheTrail()

	/**
	 * A register with one schema, and one object in it.
	 *
	 * @return ObjectEntity The object.
	 */
	private function objectInANewRegister(): ObjectEntity {
		$schema = \OC::$server->get(SchemaMapper::class)->createFromArray(
			[
				'title' => 'Digest schema ' . $this->suffix,
				'description' => 'PublishedDigestChainTest',
				'properties' => ['title' => ['type' => 'string', 'title' => 'Title', 'maxLength' => 255]],
			]
		);
		$this->created['openregister_schemas'][] = (int)$schema->getId();

		$register = \OC::$server->get(RegisterMapper::class)->createFromArray(
			[
				'title' => 'Digest register ' . $this->suffix,
				'description' => 'PublishedDigestChainTest',
				'schemas' => [(int)$schema->getId()],
			]
		);
		$this->created['openregister_registers'][] = (int)$register->getId();

		$mapper = \OC::$server->get(MagicMapper::class);
		$mapper->ensureTableForRegisterSchema($register, $schema);
		$this->tables[] = 'oc_' . $mapper->getTableNameForRegisterSchema($register, $schema);

		$entity = new ObjectEntity();
		$entity->setUuid(Uuid::v4()->toRfc4122());
		$entity->setRegister((string)$register->getId());
		$entity->setSchema((string)$schema->getId());
		$entity->setObject(['title' => 'Published ' . $this->suffix]);
		$entity->setOwner($this->officer?->getUID());

		return $mapper->insertObjectIn(new RegisterSchema(register: $register, schema: $schema), new MagicObjectInsert(entity: $entity, dispatchEvents: false, failIfExists: false));
	}//end objectInANewRegister()
}//end class
