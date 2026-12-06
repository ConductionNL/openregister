<?php

/**
 * An encrypted instance set moves a field-encrypted value and it reads back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Integration;

use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCA\OpenRegister\Service\Exchange\EncryptedSetHeader;
use OCA\OpenRegister\Service\FieldEncryptionHandler;
use OCA\OpenRegister\Service\Import\InstanceSetJobs;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Exports a register whose schema encrypts `bsn`, removes it, and loads the set back (task 3.1).
 *
 * The register, schema and object go through the HTTP API as an
 * administrator would; the export and the load run their bulk jobs
 * in-process. Removing the register stands in for the second instance:
 * the load must recreate it from the set alone, and the object's `bsn`
 * must read back as the value it was, stored as this instance's envelope.
 *
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/tasks.md
 */
class EncryptedInstanceMoveTest extends TestCase {

	private const PASSPHRASE = 'correct horse battery staple';

	private const BSN = '123456782';

	/**
	 * A per-run suffix.
	 *
	 * @var string
	 */
	private string $suffix = '';

	/**
	 * Files to remove afterwards.
	 *
	 * @var list<string>
	 */
	private array $cleanup = [];

	/**
	 * Sign in as the administrator on a real Nextcloud, or fail.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		if (class_exists(\OC::class, false) === false || is_file((string)\OC::$SERVERROOT.'/occ') === false) {
			$this->fail('EncryptedInstanceMoveTest needs a real, installed Nextcloud; it fails rather than skips without one.');
		}

		\OC::$server->get(\OCP\App\IAppManager::class)->loadApps();
		$this->suffix = substr(str_replace('-', '', Uuid::v4()->toRfc4122()), 0, 8);
		\OC::$server->get(IUserSession::class)->setUser(\OC::$server->get(\OCP\IUserManager::class)->get($this->admin()));
	}//end setUp()

	/**
	 * Remove the set files and what the load recreated.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->cleanup as $path) {
			@unlink($path);
		}

		$this->removeBySlug();
		\OC::$server->get(IUserSession::class)->setUser(null);
		parent::tearDown();
	}//end tearDown()

	/**
	 * The field-encrypted value survives the encrypted move and reads back where it lands.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/tasks.md
	 */
	public function testAFieldEncryptedValueMovesInsideAnEncryptedSet(): void {
		$slug = $this->slug();
		[$status, $schema] = $this->http(
			method: 'POST',
			path: '/api/schemas',
			body: ['title' => 'Move '.$this->suffix, 'slug' => $slug, 'properties' => ['title' => ['type' => 'string'], 'bsn' => ['type' => 'string', 'x-openregister-encrypted' => true]]]
		);
		$this->assertSame(201, $status, 'the schema is created: '.json_encode($schema));
		[$status, $register] = $this->http(method: 'POST', path: '/api/registers', body: ['title' => 'Move '.$this->suffix, 'slug' => $slug, 'schemas' => [$schema['id']]]);
		$this->assertContains($status, [200, 201], 'the register is created: '.json_encode($register));
		[$status, $object] = $this->http(method: 'POST', path: '/api/objects/'.$slug.'/'.$slug, body: ['title' => 'Dossier '.$this->suffix, 'bsn' => self::BSN]);
		$this->assertContains($status, [200, 201], 'the object is created: '.json_encode($object));
		$uuid = (string)($object['@self']['id'] ?? $object['id'] ?? '');
		$this->assertTrue($this->storedAsEnvelope(uuid: $uuid), 'the source stores bsn as an envelope');

		$jobs = \OC::$server->get(InstanceSetJobs::class);
		$done = $jobs->run($jobs->queueSerialise('admin', ['mode' => 'passphrase', 'passphrase' => self::PASSPHRASE]));
		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $done['state'], json_encode($done['report'] ?? []));
		$path            = $jobs->setFileOf((int)$done['id']);
		$this->cleanup[] = $path;
		$bytes           = (string)file_get_contents($path);
		// The file travels to the other instance: copy it now, as an administrator would download it.
		$copy = tempnam(sys_get_temp_dir(), 'move');
		file_put_contents($copy, $bytes);
		$this->cleanup[] = $copy;
		$this->assertStringStartsWith(EncryptedSetHeader::MAGIC, $bytes);
		$this->assertStringNotContainsString(self::BSN, $bytes, 'the value is not in the file in the clear');
		$this->assertStringNotContainsString('Dossier '.$this->suffix, $bytes, 'no record title is in the file in the clear');

		// The second instance: the register, schema and object are gone before the load.
		$this->http(method: 'DELETE', path: '/api/objects/'.$slug.'/'.$slug.'/'.$uuid);
		$this->removeBySlug();
		$this->assertSame(404, $this->http(method: 'GET', path: '/api/registers/'.$slug)[0], 'the register is gone before the load');
		$this->assertSame(404, $this->http(method: 'GET', path: '/api/schemas/'.$slug)[0], 'the schema is gone before the load');
		$this->assertSame(404, $this->http(method: 'GET', path: '/api/objects/'.$slug.'/'.$slug.'/'.$uuid)[0], 'the object is gone before the load');
		// A delete keeps the row as a soft-deleted record; the second instance never had it.
		$this->assertTrue($this->purge(uuid: $uuid), 'the soft-deleted row is purged');

		$loaded = $jobs->run($jobs->queueLoad('admin', $copy, ['mode' => 'passphrase', 'passphrase' => self::PASSPHRASE]));
		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $loaded['state'], json_encode($loaded['report'] ?? []));

		// Read in-process: the load's writes are on this process's connection, which a separate
		// HTTP request does not see until the test's transaction scope ends.
		$row = $this->rowOf(uuid: $uuid);
		$this->assertNotNull($row, 'the object is back');
		$stored = (string)($row['row']['bsn'] ?? '');
		$fields = \OC::$server->get(FieldEncryptionHandler::class);
		$this->assertTrue($fields->isEnvelope(value: $stored), 'the landing instance stores bsn under its own envelope');
		$this->assertSame(self::BSN, $fields->decryptValue(envelope: $stored), 'bsn reads back as the value it was');
	}//end testAFieldEncryptedValueMovesInsideAnEncryptedSet()

	/**
	 * Remove the register and the schema of this run; DELETE takes an id, so each is looked up by slug first.
	 *
	 * @return void
	 */
	private function removeBySlug(): void {
		foreach (['registers', 'schemas'] as $kind) {
			[$status, $found] = $this->http(method: 'GET', path: '/api/'.$kind.'/'.$this->slug());
			if ($status === 200 && isset($found['id']) === true) {
				$this->http(method: 'DELETE', path: '/api/'.$kind.'/'.$found['id']);
			}
		}
	}//end removeBySlug()

	/**
	 * Whether the stored row's bsn is an envelope.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return bool True for an envelope.
	 */
	private function storedAsEnvelope(string $uuid): bool {
		$found = $this->rowOf(uuid: $uuid);

		return $found !== null && str_contains((string)json_encode($found['row']), FieldEncryptionHandler::ENVELOPE_PREFIX);
	}//end storedAsEnvelope()

	/**
	 * Remove an object's row outright.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return bool True when a row was removed.
	 */
	private function purge(string $uuid): bool {
		$found = $this->rowOf(uuid: $uuid);
		if ($found === null) {
			return false;
		}

		$qb = \OC::$server->get(\OCP\IDBConnection::class)->getQueryBuilder();
		$qb->delete($found['table'])->where($qb->expr()->eq($found['column'], $qb->createNamedParameter($uuid)));

		return $qb->executeStatement() > 0;
	}//end purge()

	/**
	 * The stored row of an object, from whichever table holds it.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return array{table: string, column: string, row: array<string, mixed>}|null The row, or null.
	 */
	private function rowOf(string $uuid): ?array {
		$db     = \OC::$server->get(\OCP\IDBConnection::class);
		$prefix = (string)\OC::$server->get(\OCP\IConfig::class)->getSystemValueString('dbtableprefix', 'oc_');
		foreach ($db->getInner()->createSchemaManager()->listTableNames() as $table) {
			if (str_contains($table, 'openregister_table_') === false && str_ends_with($table, 'openregister_objects') === false) {
				continue;
			}

			$column = 'uuid';
			if (str_contains($table, 'openregister_table_') === true) {
				// A magic table names its system columns with a leading underscore.
				$column = '_uuid';
			}

			$name = preg_replace('/^'.preg_quote($prefix, '/').'/', '', $table);
			try {
				$qb = $db->getQueryBuilder();
				$qb->select('*')->from($name)->where($qb->expr()->eq($column, $qb->createNamedParameter($uuid)))->setMaxResults(1);
				$row = $qb->executeQuery()->fetch();
			} catch (\Throwable $e) {
				continue;
			}

			if (is_array($row) === true) {
				return ['table' => $name, 'column' => $column, 'row' => $row];
			}
		}

		return null;
	}//end rowOf()

	/**
	 * One API call as the administrator.
	 *
	 * @param string     $method The HTTP method.
	 * @param string     $path   The path under /index.php/apps/openregister.
	 * @param array|null $body   The JSON body.
	 *
	 * @return array{0: int, 1: mixed} The status and the decoded body.
	 */
	private function http(string $method, string $path, ?array $body=null): array {
		$base    = (getenv('OPENREGISTER_TEST_BASE_URL') ?: 'http://localhost:8080');
		$auth    = base64_encode($this->admin().':'.(getenv('OPENREGISTER_TEST_ADMIN_PASS') ?: 'admin'));
		$context = stream_context_create(
			[
				'http' => [
					'method'        => $method,
					'header'        => "Authorization: Basic $auth\r\nContent-Type: application/json\r\nAccept: application/json\r\nOCS-APIRequest: true\r\n",
					'content'       => ($body === null ? '' : json_encode($body)),
					'ignore_errors' => true,
					'timeout'       => 60,
				],
			]
		);
		$answer = @file_get_contents($base.'/index.php/apps/openregister'.$path, false, $context);
		preg_match('{HTTP/\S+ (\d{3})}', ($http_response_header[0] ?? ''), $match);

		return [(int)($match[1] ?? 0), json_decode((string)$answer, true)];
	}//end http()

	/**
	 * The register and schema slug.
	 *
	 * @return string
	 */
	private function slug(): string {
		return 'move-'.$this->suffix;
	}//end slug()

	/**
	 * The administrator account.
	 *
	 * @return string
	 */
	private function admin(): string {
		return (string)(getenv('ADMIN_USER') ?: 'admin');
	}//end admin()
}//end class
