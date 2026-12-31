<?php

/**
 * The Flow link service round-trips with a live NC Flow (workflowengine).
 *
 * Runs only in the `requires-app-workflowengine` group, which the requires-app
 * CI job runs with workflowengine enabled (scripts/ci/requires-app-groups.sh).
 *
 * @group requires-app-workflowengine
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Integration\LinkServices
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/integration-flow/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Integration\LinkServices;

use OCA\OpenRegister\Db\FlowLinkMapper;
use OCA\OpenRegister\Service\FlowLinkService;
use OCA\OpenRegister\Service\LinkTarget;
use OCP\App\IAppManager;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Stores a Flow operation on a real Nextcloud, links it to an object, reads
 * the link back with the operation's live fields, and unlinks it.
 */
#[Group('requires-app-workflowengine')]
class FlowLinkServiceLiveTest extends TestCase {

	/**
	 * The object the link hangs off, a fresh uuid per run.
	 *
	 * @var string
	 */
	private string $objectUuid = '';

	/**
	 * The flow_operations row the test stored, removed in tearDown.
	 *
	 * @var integer|null
	 */
	private ?int $operationId = null;

	/**
	 * Sign in as the administrator on a real Nextcloud with workflowengine enabled, or fail.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		if (class_exists(\OC::class, false) === false || isset(\OC::$SERVERROOT) === false) {
			$this->fail(message: 'FlowLinkServiceLiveTest needs a real, installed Nextcloud.');
		}

		$admin = self::server(id: IUserManager::class)->get('admin');
		self::server(id: IUserSession::class)->setUser($admin);

		if (self::server(id: IAppManager::class)->isInstalled('workflowengine') === false) {
			$this->fail(message: 'FlowLinkServiceLiveTest needs the workflowengine app enabled.');
		}

		$this->objectUuid = Uuid::v4()->toRfc4122();
	}//end setUp()

	/**
	 * Remove the link rows and the operation.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$mapper = self::server(id: FlowLinkMapper::class);
		foreach ($mapper->findByObjectUuid($this->objectUuid) as $link) {
			$mapper->delete($link);
		}

		if ($this->operationId !== null) {
			$qb = self::server(id: IDBConnection::class)->getQueryBuilder();
			$qb->delete('flow_operations')
				->where($qb->expr()->eq('id', $qb->createNamedParameter($this->operationId, IQueryBuilder::PARAM_INT)))
				->executeStatement();
		}

		self::server(id: IUserSession::class)->setUser(null);
		parent::tearDown();
	}//end tearDown()

	/**
	 * A service from the live Nextcloud's server container.
	 *
	 * @param string $id The service id.
	 *
	 * @return mixed
	 */
	private static function server(string $id): mixed {
		return \OCP\Server::get($id);
	}//end server()

	/**
	 * Store a Flow operation the way NC Flow does and return its id.
	 *
	 * @param string $name The operation name.
	 *
	 * @return int
	 */
	private static function storeOperation(string $name): int {
		$qb = self::server(id: IDBConnection::class)->getQueryBuilder();
		$qb->insert('flow_operations')
			->values(
				[
					'class' => $qb->createNamedParameter('OCA\\WorkflowEngine\\Tests\\LiveOperation'),
					'name' => $qb->createNamedParameter($name),
					'checks' => $qb->createNamedParameter('[]'),
					'operation' => $qb->createNamedParameter('{"to":"admin"}'),
					'entity' => $qb->createNamedParameter('OCA\\WorkflowEngine\\Entity\\File'),
					'events' => $qb->createNamedParameter('["\\\\OCP\\\\Files::postCreate"]'),
				]
			)
			->executeStatement();

		return $qb->getLastInsertId();
	}//end storeOperation()

	/**
	 * A stored operation links to the object, reads back with its live fields, and unlinks.
	 *
	 * @return void
	 */
	public function testOperationLinkReadAndUnlink(): void {
		$service = self::server(id: FlowLinkService::class);
		$target  = (new LinkTarget(objectUuid: $this->objectUuid, registerId: 1))->inSchema(schemaId: 1);
		$name    = 'OR live test '.substr($this->objectUuid, 0, 8);

		$this->operationId = self::storeOperation(name: $name);

		$link = $service->linkOperation(target: $target, operationId: $this->operationId);
		$this->assertSame(expected: $name, actual: $link->getOperationName());

		$rows = $service->getLinkedOperations($this->objectUuid);
		$this->assertCount(expectedCount: 1, haystack: $rows);
		$this->assertSame(expected: $this->operationId, actual: (int)$rows[0]['operationId']);
		$this->assertTrue(condition: $rows[0]['enabled'], message: 'the operation still exists in Flow');
		$this->assertSame(expected: ['to' => 'admin'], actual: json_decode((string)$rows[0]['operation'], true));
		$this->assertSame(expected: '/index.php/settings/admin/workflow#'.$this->operationId, actual: $rows[0]['url']);

		$service->unlinkOperation($this->objectUuid, $this->operationId);
		$this->assertSame(expected: [], actual: $service->getLinkedOperations($this->objectUuid));
	}//end testOperationLinkReadAndUnlink()
}//end class
