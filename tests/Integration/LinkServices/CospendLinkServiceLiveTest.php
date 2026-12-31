<?php

/**
 * The Cospend link service round-trips with a live NC Cospend.
 *
 * Runs only in the `requires-app-cospend` group, which the requires-app CI
 * job runs with Cospend installed (scripts/ci/requires-app-groups.sh).
 *
 * @group requires-app-cospend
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
 * @spec openspec/changes/integration-cospend/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Integration\LinkServices;

use OCA\OpenRegister\Db\CospendLinkMapper;
use OCA\OpenRegister\Service\CospendLinkService;
use OCA\OpenRegister\Service\CospendProjectDraft;
use OCA\OpenRegister\Service\LinkTarget;
use OCP\App\IAppManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Creates a Cospend project and bill on a real Nextcloud, links both to an
 * object, reads the links back and unlinks them.
 */
#[Group('requires-app-cospend')]
class CospendLinkServiceLiveTest extends TestCase {

	private const COSPEND_SERVICE = 'OCA\\Cospend\\Service\\LocalProjectService';

	/**
	 * The object the links hang off, a fresh uuid per run.
	 *
	 * @var string
	 */
	private string $objectUuid = '';

	/**
	 * The Cospend project the test created, removed in tearDown.
	 *
	 * @var string|null
	 */
	private ?string $projectId = null;

	/**
	 * Sign in as the administrator on a real Nextcloud with Cospend enabled, or fail.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		if (class_exists(\OC::class, false) === false || isset(\OC::$SERVERROOT) === false) {
			$this->fail(message: 'CospendLinkServiceLiveTest needs a real, installed Nextcloud.');
		}

		$admin = self::server(id: IUserManager::class)->get('admin');
		self::server(id: IUserSession::class)->setUser($admin);

		$apps = self::server(id: IAppManager::class);
		$apps->loadApps();
		if ($apps->isEnabledForUser('cospend') === false || class_exists(self::COSPEND_SERVICE) === false) {
			$this->fail(message: 'CospendLinkServiceLiveTest needs the cospend app enabled.');
		}

		$this->objectUuid = Uuid::v4()->toRfc4122();
	}//end setUp()

	/**
	 * Remove the link rows and the Cospend project.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$mapper = self::server(id: CospendLinkMapper::class);
		foreach ($mapper->findByObjectUuid($this->objectUuid) as $link) {
			$mapper->delete($link);
		}

		if ($this->projectId !== null) {
			try {
				self::server(id: self::COSPEND_SERVICE)->deleteProject($this->projectId);
			} catch (\Throwable $e) {
				// Already gone.
			}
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
	 * A created project and a bill in it link to the object, read back, and unlink.
	 *
	 * @return void
	 */
	public function testProjectAndBillLinkReadAndUnlink(): void {
		$service = self::server(id: CospendLinkService::class);
		$target  = (new LinkTarget(objectUuid: $this->objectUuid, registerId: 1))->inSchema(schemaId: 1);

		$projectLink     = $service->createAndLinkProject(
			target: $target,
			draft: new CospendProjectDraft(name: 'OR live test '.substr($this->objectUuid, 0, 8), currency: 'EUR')
		);
		$this->projectId = $projectLink->getProjectId();

		$cospend = self::server(id: self::COSPEND_SERVICE);
		$this->assertNotNull(actual: $cospend->getProjectInfo($this->projectId), message: 'the project exists in Cospend');

		$member = $cospend->createMember($this->projectId, 'Payer');
		$billId = $cospend->createBill(
			$this->projectId,
			'2026-12-31',
			'Coffee',
			(int)$member['id'],
			(string)$member['id'],
			12.5,
			'n'
		);

		$billLink = $service->linkBill(target: $target, projectId: $this->projectId, billId: $billId);
		$this->assertSame(expected: 'Coffee', actual: $billLink->getName());
		$this->assertEqualsWithDelta(expected: 12.5, actual: (float)$billLink->getAmount(), delta: 0.001);

		$entries = $service->getLinkedEntries($this->objectUuid);
		$this->assertSame(
			expected: [['project', $this->projectId, null], ['bill', $this->projectId, $billId]],
			actual: array_map(
				static fn (array $row): array => [$row['entryType'], $row['projectId'], $row['billId']],
				$entries
			)
		);
		$this->assertSame(expected: '/apps/cospend/p/'.rawurlencode($this->projectId).'/b/'.$billId, actual: $entries[1]['url']);

		$service->unlink($this->objectUuid, (int)$billLink->getId());
		$service->unlink($this->objectUuid, (int)$projectLink->getId());

		$this->assertSame(expected: [], actual: $service->getLinkedEntries($this->objectUuid));
		$this->assertNotNull(actual: $cospend->getProjectInfo($this->projectId), message: 'unlinking leaves the project in Cospend');
	}//end testProjectAndBillLinkReadAndUnlink()
}//end class
