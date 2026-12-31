<?php

/**
 * The Photos link service round-trips with a live NC Photos.
 *
 * Runs only in the `requires-app-photos` group, which the requires-app CI
 * job runs with Photos installed (scripts/ci/requires-app-groups.sh).
 *
 * @group requires-app-photos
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
 * @spec openspec/changes/integration-photos/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Integration\LinkServices;

use OCA\OpenRegister\Db\PhotoLinkMapper;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Service\PhotoLinkService;
use OCP\App\IAppManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Creates a Photos album on a real Nextcloud through the link service, reads
 * the link back, unlinks it, links the existing album again and unlinks that.
 */
#[Group('requires-app-photos')]
class PhotoLinkServiceLiveTest extends TestCase {

	private const ALBUM_MAPPER = 'OCA\\Photos\\Album\\AlbumMapper';

	/**
	 * The object the links hang off, a fresh uuid per run.
	 *
	 * @var string
	 */
	private string $objectUuid = '';

	/**
	 * The Photos album the test created, removed in tearDown.
	 *
	 * @var integer|null
	 */
	private ?int $albumId = null;

	/**
	 * Sign in as the administrator on a real Nextcloud with Photos enabled, or fail.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		if (class_exists(\OC::class, false) === false || isset(\OC::$SERVERROOT) === false) {
			$this->fail(message: 'PhotoLinkServiceLiveTest needs a real, installed Nextcloud.');
		}

		$admin = self::server(id: IUserManager::class)->get('admin');
		self::server(id: IUserSession::class)->setUser($admin);

		$apps = self::server(id: IAppManager::class);
		$apps->loadApps();
		if ($apps->isEnabledForUser('photos') === false || class_exists(self::ALBUM_MAPPER) === false) {
			$this->fail(message: 'PhotoLinkServiceLiveTest needs the photos app enabled.');
		}

		$this->objectUuid = Uuid::v4()->toRfc4122();
	}//end setUp()

	/**
	 * Remove the link rows and the album.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$mapper = self::server(id: PhotoLinkMapper::class);
		foreach ($mapper->findByObjectUuid($this->objectUuid) as $link) {
			$mapper->delete($link);
		}

		if ($this->albumId !== null) {
			self::server(id: self::ALBUM_MAPPER)->delete($this->albumId);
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
	 * A created album links to the object, reads back, unlinks, and links again as an existing album.
	 *
	 * @return void
	 */
	public function testAlbumLinkReadAndUnlink(): void {
		$service = self::server(id: PhotoLinkService::class);
		$target  = (new LinkTarget(objectUuid: $this->objectUuid, registerId: 1))->inSchema(schemaId: 1);
		$name    = 'OR live test '.substr($this->objectUuid, 0, 8);

		$link          = $service->createAndLinkAlbum(target: $target, name: $name);
		$this->albumId = $link->getAlbumId();
		$album         = self::server(id: self::ALBUM_MAPPER)->get($this->albumId);
		$this->assertSame(expected: $name, actual: $album?->getTitle(), message: 'the album exists in Photos');

		$rows = $service->getLinkedAlbums($this->objectUuid);
		$this->assertSame(expected: [[$this->albumId, $name]], actual: self::idsAndNames(rows: $rows));

		$service->unlinkAlbum($this->objectUuid, $this->albumId);
		$this->assertSame(expected: [], actual: $service->getLinkedAlbums($this->objectUuid));

		$service->linkAlbum(target: $target, albumId: $this->albumId);
		$this->assertSame(
			expected: [[$this->albumId, $name]],
			actual: self::idsAndNames(rows: $service->getLinkedAlbums($this->objectUuid))
		);

		$service->unlinkAlbum($this->objectUuid, $this->albumId);
		$this->assertSame(expected: [], actual: $service->getLinkedAlbums($this->objectUuid));
		$this->assertNotNull(actual: self::server(id: self::ALBUM_MAPPER)->get($this->albumId), message: 'unlinking leaves the album in Photos');
	}//end testAlbumLinkReadAndUnlink()

	/**
	 * The album id and name of each linked row.
	 *
	 * @param array<int, array<string, mixed>> $rows The linked rows.
	 *
	 * @return array<int, array{0: mixed, 1: mixed}>
	 */
	private static function idsAndNames(array $rows): array {
		return array_map(
			static fn (array $row): array => [$row['albumId'], $row['albumName']],
			$rows
		);
	}//end idsAndNames()
}//end class
