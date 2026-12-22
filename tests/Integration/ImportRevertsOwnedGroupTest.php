<?php

/**
 * A configuration import reverts a tampered product-owned group's rights.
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
 * @spec openspec/changes/archive/2026-12-05-rights-administration-hardening/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Integration;

use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConfigurationService;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Imports a fixture configuration twice with a tamper between, on a real Nextcloud.
 *
 * The configuration declares the group `<app>-redactie` with update on its
 * schema. Between the imports the schema's block is edited by hand: the
 * group loses update and gains delete. The second import puts the declared
 * rights back (REQ-RAH-003): update returns, the added delete is removed,
 * and a group the configuration does not declare keeps what it was given.
 *
 * @spec openspec/changes/archive/2026-12-05-rights-administration-hardening/tasks.md
 */
class ImportRevertsOwnedGroupTest extends TestCase {

	/**
	 * A per-run suffix, so parallel or repeated runs never share a slug.
	 *
	 * @var string
	 */
	private string $suffix = '';

	/**
	 * The schema the test created, removed in tearDown.
	 *
	 * @var integer|null
	 */
	private ?int $schemaId = null;

	/**
	 * Sign in as the administrator on a real Nextcloud, or fail.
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
			$this->fail('ImportRevertsOwnedGroupTest needs a real, installed Nextcloud; it fails rather than skips without one.');
		}

		\OC::$server->get(\OCP\App\IAppManager::class)->loadApps();
		$this->suffix = substr(str_replace('-', '', Uuid::v4()->toRfc4122()), 0, 8);
		$admin        = \OC::$server->get(\OCP\IUserManager::class)->get((string)(getenv('ADMIN_USER') ?: 'admin'));
		\OC::$server->get(IUserSession::class)->setUser($admin);
	}//end setUp()

	/**
	 * Remove the schema, its register, the declared group and the app's stored declarations.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$app = $this->app();
		if ($this->schemaId !== null) {
			try {
				$mapper = \OC::$server->get(SchemaMapper::class);
				$mapper->delete($mapper->find($this->schemaId));
			} catch (\Throwable $e) {
				// Already gone.
			}
		}

		try {
			$registers = \OC::$server->get(RegisterMapper::class);
			$registers->delete($registers->find($app));
		} catch (\Throwable $e) {
			// Already gone.
		}

		$groups = \OC::$server->get(\OCP\IGroupManager::class);
		foreach ([$app.'-redactie', $app.'-extra'] as $gid) {
			$groups->get($gid)?->delete();
		}

		$config = \OC::$server->get(\OCP\IAppConfig::class);
		foreach (['declared_groups_'.$app, 'declared_group_rights_'.$app] as $key) {
			$config->deleteKey('openregister', $key);
		}

		\OC::$server->get(IUserSession::class)->setUser(null);
		parent::tearDown();
	}//end tearDown()

	/**
	 * A hand edit that takes update from the declared group and gives it delete is reverted by the next import.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-rights-administration-hardening/tasks.md
	 */
	public function testASecondImportRevertsATamperedOwnedGroup(): void {
		$app           = $this->app();
		$owned         = $app.'-redactie';
		$extra         = $app.'-extra';
		$configuration = \OC::$server->get(ConfigurationService::class);

		$configuration->importApp(import: new \OCA\OpenRegister\Kernel\Contracts\Value\AppImport(appId: $app, data: $this->document(version: '1.0.0'), version: '1.0.0', force: true));
		$mapper         = \OC::$server->get(SchemaMapper::class);
		$schema         = $mapper->find($app);
		$this->schemaId = (int)$schema->getId();
		$this->assertContains($owned, ($schema->getAuthorization()['update'] ?? []), 'the first import gives the declared group update');

		// The tamper: the declared group loses update and gains delete; a group nobody declared gets read.
		$schema->setAuthorization(['update' => [], 'delete' => [$owned], 'read' => [$extra]]);
		$mapper->update($schema);
		$this->assertSame([], ($this->storedAuthorization()['update'] ?? null), 'the tamper is stored');

		$configuration->importApp(import: new \OCA\OpenRegister\Kernel\Contracts\Value\AppImport(appId: $app, data: $this->document(version: '1.0.1'), version: '1.0.1', force: true));
		$after = $this->storedAuthorization();

		$this->assertContains($owned, ($after['update'] ?? []), 'the declared update is restored');
		$this->assertNotContains($owned, ($after['delete'] ?? []), 'the delete the declared group was given by hand is removed');
		$this->assertContains($extra, ($after['read'] ?? []), 'a group the configuration does not declare keeps its read');
	}//end testASecondImportRevertsATamperedOwnedGroup()

	/**
	 * The schema's authorization block as stored, read past the mapper's request-scoped find cache.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function storedAuthorization(): array {
		$qb = \OC::$server->get(\OCP\IDBConnection::class)->getQueryBuilder();
		$qb->select('authorization')
			->from('openregister_schemas')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($this->schemaId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)));
		$result = $qb->executeQuery();
		$raw    = $result->fetchOne();
		$result->closeCursor();

		return (array)json_decode((string)$raw, true);
	}//end storedAuthorization()

	/**
	 * The app id the fixture configuration belongs to; also its register and schema slug.
	 *
	 * @return string
	 */
	private function app(): string {
		return 'owned-group-'.$this->suffix;
	}//end app()

	/**
	 * A configuration document with one register and one schema that declares a group with update.
	 *
	 * @param string $version The document's version.
	 *
	 * @return array<string, mixed> The document.
	 */
	private function document(string $version): array {
		$app = $this->app();

		return [
			'openapi' => '3.0.0',
			'info' => ['title' => 'Owned group '.$this->suffix, 'version' => $version],
			'x-openregister' => ['type' => 'application', 'app' => $app],
			'components' => [
				'registers' => [$app => ['slug' => $app, 'title' => 'Owned group '.$this->suffix, 'version' => $version, 'schemas' => [$app]]],
				'schemas' => [
					$app => [
						'slug' => $app,
						'title' => 'Owned group '.$this->suffix,
						'version' => $version,
						'properties' => ['title' => ['type' => 'string']],
						'authorization' => ['update' => [$app.'-redactie']],
					],
				],
			],
		];
	}//end document()
}//end class
