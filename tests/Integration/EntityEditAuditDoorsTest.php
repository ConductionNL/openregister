<?php

/**
 * Every door that edits a schema reaches the edit auditor.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Integration
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.openregister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Integration;

use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\ConfigurationService;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * history-schema-and-settings-edits-audited 1.3.
 *
 * One schema is edited through the three doors a schema change comes in by: a
 * configuration import, `SchemaMapper::updateFromArray()` and the controller
 * (over HTTP, the way a client reaches it). Each edit must leave one
 * administrative `schema.updated` row; once the trail is sealed, the chain over
 * those rows verifies. Needs a real, installed Nextcloud with OpenRegister and
 * a web server answering at OPENREGISTER_TEST_BASE_URL (default
 * http://localhost:8080) with OPENREGISTER_TEST_ADMIN / _PASS (admin/admin).
 */
class EntityEditAuditDoorsTest extends TestCase {

	/**
	 * Unique suffix of this run.
	 *
	 * @var string
	 */
	private string $suffix = '';

	/**
	 * Id of the schema under test, once created.
	 *
	 * @var integer|null
	 */
	private ?int $schemaId = null;

	/**
	 * Fail without a live instance.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$serverRoot = '';
		if (class_exists(\OC::class, false) === true && isset(\OC::$SERVERROOT) === true) {
			$serverRoot = (string)\OC::$SERVERROOT;
		}

		if ($serverRoot === '' || is_file($serverRoot.'/occ') === false) {
			$this->fail('EntityEditAuditDoorsTest needs a real, installed Nextcloud; it fails rather than skips without one.');
		}

		\OC::$server->get(\OCP\App\IAppManager::class)->loadApps();
		$this->suffix = substr(str_replace('-', '', Uuid::v4()->toRfc4122()), 0, 8);
		$admin = \OC::$server->get(\OCP\IUserManager::class)->get($this->adminUser());
		\OC::$server->get(IUserSession::class)->setUser($admin);
	}//end setUp()

	/**
	 * Remove the schema. Audit rows stay: the trail is append-only.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->schemaId !== null) {
			try {
				$mapper = \OC::$server->get(SchemaMapper::class);
				$mapper->delete($mapper->find($this->schemaId));
			} catch (\Throwable $e) {
				// Already gone.
			}
		}

		\OC::$server->get(IUserSession::class)->setUser(null);
		parent::tearDown();
	}//end tearDown()

	/**
	 * Three doors, three sealed rows, one verifying chain.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/tasks.md
	 */
	public function testEveryDoorWritesASealedRowOnAVerifyingChain(): void {
		$slug = 'audit-doors-'.$this->suffix;
		$app = 'audit-doors-'.$this->suffix;
		$configuration = \OC::$server->get(ConfigurationService::class);

		// Door 1: a configuration import creates the schema, a second import changes it.
		$configuration->importApp(import: new \OCA\OpenRegister\Kernel\Contracts\Value\AppImport(appId: $app, data: $this->configurationDocument(slug: $slug, maxLength: 100, version: '1.0.0'), version: '1.0.0', force: true));
		$mapper = \OC::$server->get(SchemaMapper::class);
		$schema = $mapper->find($slug);
		$this->schemaId = (int)$schema->getId();
		$uuid = (string)$schema->getUuid();
		$before = count($this->updatedRows(uuid: $uuid));
		$configuration->importApp(import: new \OCA\OpenRegister\Kernel\Contracts\Value\AppImport(appId: $app, data: $this->configurationDocument(slug: $slug, maxLength: 200, version: '1.0.1'), version: '1.0.1', force: true));
		$afterImport = $this->updatedRows(uuid: $uuid);
		$this->assertGreaterThan($before, count($afterImport), 'the import door writes a schema.updated row');
		$doorRows = [end($afterImport)];

		// Door 2: the mapper's array update.
		$mapper->updateFromArray($this->schemaId, ['description' => 'Edited through updateFromArray '.$this->suffix]);
		$afterMapper = $this->updatedRows(uuid: $uuid);
		$this->assertCount(count($afterImport) + 1, $afterMapper, 'updateFromArray writes one schema.updated row');
		$doorRows[] = end($afterMapper);

		// Door 3: the controller, over HTTP.
		$status = $this->putSchema(id: $this->schemaId, body: ['description' => 'Edited through the controller '.$this->suffix]);
		$this->assertSame(200, $status, 'the controller update answers 200');
		$afterController = $this->updatedRows(uuid: $uuid);
		$this->assertCount(count($afterMapper) + 1, $afterController, 'the controller writes one schema.updated row');
		$doorRows[] = end($afterController);
		$rows = $doorRows;

		foreach ($rows as $row) {
			$this->assertSame('administrative', $row['category'], 'a schema edit is an administrative change');
		}

		// Sealed, the chain over the three rows verifies.
		$hashes = \OC::$server->get(AuditHashService::class);
		for ($pass = 0; $pass < 50 && $hashes->sealUnsealed() > 0; $pass++) {
			// Seal the whole backlog, oldest first.
		}

		$doorIds = array_map(static fn (array $row): int => (int)$row['id'], $rows);
		$sealed = array_values(array_filter($this->updatedRows(uuid: $uuid), static fn (array $row): bool => in_array((int)$row['id'], $doorIds, true)));
		$this->assertCount(3, $sealed, 'three door rows');
		foreach ($sealed as $row) {
			$this->assertNotEmpty($row['hash'], 'row '.$row['id'].' is sealed');
		}

		$verdict = $hashes->verifyChain(from: (int)$sealed[0]['id'], to: (int)$sealed[2]['id']);
		$this->assertTrue($verdict['valid'], 'the chain over the three rows verifies: '.json_encode($verdict));
	}//end testEveryDoorWritesASealedRowOnAVerifyingChain()

	/**
	 * Every schema.updated row of one schema, oldest first.
	 *
	 * @param string $uuid The schema's uuid.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function updatedRows(string $uuid): array {
		$qb = \OC::$server->get(IDBConnection::class)->getQueryBuilder();
		$qb->select('id', 'hash', 'category', 'changed')
			->from('openregister_audit_trails')
			->where($qb->expr()->eq('schema_uuid', $qb->createNamedParameter($uuid)))
			->andWhere($qb->expr()->eq('action', $qb->createNamedParameter('schema.updated')))
			->orderBy('id', 'ASC');
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		// One row per edit (task 1.4): no shape filter, so a second writer for the same
		// event would show up as an extra row and fail the per-door counts.
		foreach ($rows as $row) {
			$this->assertArrayHasKey('fields', (array)json_decode((string)$row['changed'], true), 'row '.$row['id'].' is the edit auditor\'s');
		}

		return $rows;
	}//end updatedRows()

	/**
	 * A configuration document with one register and one schema.
	 *
	 * @param string $slug      The schema and register slug.
	 * @param int    $maxLength The title's maximum length.
	 * @param string $version   The document's version.
	 *
	 * @return array<string, mixed> The document.
	 */
	private function configurationDocument(string $slug, int $maxLength, string $version): array {
		return [
			'openapi' => '3.0.0',
			'info' => ['title' => 'Audit doors '.$this->suffix, 'version' => $version],
			'x-openregister' => ['type' => 'application', 'app' => 'audit-doors-'.$this->suffix],
			'components' => [
				'registers' => [$slug => ['slug' => $slug, 'title' => 'Audit doors '.$this->suffix, 'version' => $version, 'schemas' => [$slug]]],
				'schemas' => [$slug => ['slug' => $slug, 'title' => 'Audit doors '.$this->suffix, 'version' => $version, 'properties' => ['title' => ['type' => 'string', 'maxLength' => $maxLength]]]],
			],
		];
	}//end configurationDocument()

	/**
	 * PUT a schema through the controller route.
	 *
	 * @param int                  $id   The schema id.
	 * @param array<string, mixed> $body The update.
	 *
	 * @return int The HTTP status.
	 */
	private function putSchema(int $id, array $body): int {
		$base = (getenv('OPENREGISTER_TEST_BASE_URL') ?: 'http://localhost:8080');
		$auth = base64_encode($this->adminUser().':'.(getenv('OPENREGISTER_TEST_ADMIN_PASS') ?: 'admin'));
		$context = stream_context_create(
			[
				'http' => [
					'method' => 'PUT',
					'header' => "Authorization: Basic $auth\r\nContent-Type: application/json\r\nAccept: application/json\r\nOCS-APIRequest: true\r\n",
					'content' => json_encode($body),
					'ignore_errors' => true,
					'timeout' => 60,
				],
			]
		);
		$answer = @file_get_contents($base.'/index.php/apps/openregister/api/schemas/'.$id, false, $context);
		$this->assertNotFalse($answer, 'the web server at '.$base.' answered');
		preg_match('{HTTP/\S+ (\d{3})}', ($http_response_header[0] ?? ''), $match);

		return (int)($match[1] ?? 0);
	}//end putSchema()

	/**
	 * The administrator account the test acts as.
	 *
	 * @return string The uid.
	 */
	private function adminUser(): string {
		return (getenv('OPENREGISTER_TEST_ADMIN') ?: 'admin');
	}//end adminUser()
}//end class
