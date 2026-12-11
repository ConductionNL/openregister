<?php

/**
 * OpenRegister Example Set Collectives Store
 *
 * The Collectives side of an example set's `collectivesPages` part: a
 * collective found by name or created (a collective is a team, so creating
 * one creates its team), the Nextcloud groups that may read it added to that
 * team, and a page found by title or created with its content. Every call
 * names the account it acts as, because Collectives answers per member.
 * The app is reached through its own services by name, so an instance
 * without Collectives loads this class and reports it unavailable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-write-collectives-pages
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCP\App\IAppManager;
use OCP\Files\Config\IMountProviderCollection;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\Mount\IMountManager;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Finds, writes and deletes the collectives and pages of an example set.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-write-collectives-pages
 */
class ExampleSetCollectivesStore {

	/**
	 * Collectives' collective service.
	 */
	private const COLLECTIVES = 'OCA\Collectives\Service\CollectiveService';

	/**
	 * Collectives' page service.
	 */
	private const PAGES = 'OCA\Collectives\Service\PageService';

	/**
	 * The Teams (Circles) manager a collective's team is reached through.
	 */
	private const CIRCLES = 'OCA\Circles\CirclesManager';

	/**
	 * The Circles member type of a Nextcloud group.
	 */
	private const GROUP_MEMBER = 2;

	/**
	 * The Circles member type of a Nextcloud account.
	 */
	private const USER_MEMBER = 1;

	/**
	 * Hands out the other app's services.
	 *
	 * @var ContainerInterface
	 */
	private readonly ContainerInterface $container;

	/**
	 * Tells whether the app is installed.
	 *
	 * @var IAppManager
	 */
	private readonly IAppManager $appManager;

	/**
	 * Resolves the account a collective's mounts are set up for.
	 *
	 * @var IUserManager
	 */
	private readonly IUserManager $users;

	/**
	 * Constructor.
	 *
	 * @param ExampleSetAppReach $reach Hands out the Collectives and Circles services, tells whether Collectives is installed.
	 */
	public function __construct(ExampleSetAppReach $reach) {
		$this->container  = $reach->container;
		$this->appManager = $reach->apps;
		$this->users      = $reach->users;
	}//end __construct()

	/**
	 * Whether Collectives is installed and its services load.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-write-collectives-pages
	 */
	public function available(): bool {
		return $this->appManager->isInstalled('collectives') === true && class_exists(self::COLLECTIVES) === true && class_exists(self::PAGES) === true;
	}//end available()

	/**
	 * The collective of this name the team's owner is in, or a new one, with the team's groups added.
	 *
	 * @param CollectiveTeam $team The owner and the groups added to the collective's team.
	 * @param string         $name The collective's name.
	 *
	 * @return array{id: int, created: bool}
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-write-collectives-pages
	 */
	public function collectiveOf(CollectiveTeam $team, string $name): array {
		$service = $this->container->get(self::COLLECTIVES);
		try {
			$found = $service->findCollectiveByName($team->owner, $name);
			$this->addGroups(team: $team, circleId: (string) $found->getCircleId());
			return ['id' => (int) $found->getId(), 'created' => false];
		} catch (Throwable) {
			$made = $service->createCollective($team->owner, 'nl', $name)[0];
		}

		$this->addGroups(team: $team, circleId: (string) $made->getCircleId());
		$this->mountCollectivesOf(uid: $team->owner);

		return ['id' => (int) $made->getId(), 'created' => true];
	}//end collectiveOf()

	/**
	 * Mount the account's collectives in this process.
	 *
	 * Collectives mounts the account's `.Collectives` folder, and each of its
	 * collectives under it, when the account's files are set up, and only for
	 * the collectives that exist at that moment. An install that wrote any
	 * file as the account earlier in the same run (an attached file, an
	 * export) set its files up before this collective existed, so the new
	 * collective has no mount, `setupFS()` is a no-op for an account already
	 * set up, and Collectives' page service answers NotFound for
	 * `/<uid>/files/.Collectives`: the first install on a fresh instance left
	 * the page unwritten while a second run wrote it. So the account's mounts
	 * are asked for again, the ones this process lacks are added, and the
	 * mount cache learns them: Collectives finds a collective's folder by its
	 * file id, which Nextcloud resolves through that cache. Only the entries
	 * of the providers asked are replaced, so the home mount stays cached.
	 *
	 * @param string $uid The account that owns the new collective.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-write-collectives-pages
	 */
	private function mountCollectivesOf(string $uid): void {
		$user = $this->users->get($uid);
		if ($user === null) {
			return;
		}

		$mounts  = $this->container->get(IMountProviderCollection::class)->getMountsForUser($user);
		$manager = $this->container->get(IMountManager::class);
		foreach ($mounts as $mount) {
			if ($manager->find($mount->getMountPoint())?->getMountPoint() !== $mount->getMountPoint()) {
				$manager->addMount($mount);
			}
		}

		$providers = array_values(array_unique(array_map(static fn ($mount): string => (string) $mount->getMountProvider(), $mounts)));
		$this->container->get(IUserMountCache::class)->registerMounts($user, $mounts, $providers);
	}//end mountCollectivesOf()

	/**
	 * The top-level page of this title in the collective, or a new one with the content.
	 *
	 * @param CollectiveSeat     $seat The collective id and the account that writes the page.
	 * @param CollectivePageText $text The page title and its Markdown.
	 *
	 * @return array{id: int, created: bool}
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-write-collectives-pages
	 */
	public function page(CollectiveSeat $seat, CollectivePageText $text): array {
		$found = $this->titledPage(seat: $seat, title: $text->title);
		if ($found !== null) {
			return ['id' => $found, 'created' => false];
		}

		$page = $this->container->get(self::PAGES)->createBase($seat->collective, 0, $text->title, null, $seat->owner, null, $text->content);

		return ['id' => (int) $page->getId(), 'created' => true];
	}//end page()

	/**
	 * The id of the collective's page of this title, as the account reads the collective, or null.
	 *
	 * @param CollectiveSeat $seat  The collective id and the account that reads it.
	 * @param string         $title The page title.
	 *
	 * @return int|null
	 */
	private function titledPage(CollectiveSeat $seat, string $title): ?int {
		foreach ($this->container->get(self::PAGES)->findAll($seat->collective, $seat->owner) as $page) {
			if ($page->getTitle() === $title) {
				return (int) $page->getId();
			}
		}

		return null;
	}//end titledPage()

	/**
	 * Whether the page is still in the collective, as the account reads it.
	 *
	 * @param CollectiveSeat $seat The collective id and the account that reads it.
	 * @param int            $page The page id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-write-collectives-pages
	 */
	public function pageFound(CollectiveSeat $seat, int $page): bool {
		try {
			$this->container->get(self::PAGES)->find($seat->collective, $page, $seat->owner);
		} catch (Throwable) {
			return false;
		}

		return true;
	}//end pageFound()

	/**
	 * Delete a page the set wrote, without passing through the trash.
	 *
	 * @param CollectiveSeat $seat The collective id and the account that deletes the page.
	 * @param int            $page The page id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-write-collectives-pages
	 */
	public function deletePage(CollectiveSeat $seat, int $page): void {
		$this->container->get(self::PAGES)->trash($seat->collective, $page, $seat->owner, true);
	}//end deletePage()

	/**
	 * Delete a collective the set wrote, with its team.
	 *
	 * @param int    $collective The collective id.
	 * @param string $owner      The account that owns it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-write-collectives-pages
	 */
	public function deleteCollective(int $collective, string $owner): void {
		$service = $this->container->get(self::COLLECTIVES);
		$service->trashCollective($collective, $owner);
		$service->deleteCollective($collective, $owner, true);
	}//end deleteCollective()

	/**
	 * Add Nextcloud groups to a collective's team; a group already in it stays.
	 *
	 * @param CollectiveTeam $team     The account that manages the team, and the group ids.
	 * @param string         $circleId The team's id.
	 *
	 * @return void
	 */
	private function addGroups(CollectiveTeam $team, string $circleId): void {
		if ($team->groups === [] || class_exists(self::CIRCLES) === false) {
			return;
		}

		$circles = $this->container->get(self::CIRCLES);
		$circles->startSession($circles->getFederatedUser($team->owner, self::USER_MEMBER));
		$add = fn (string $group): mixed => $circles->addMember($circleId, $circles->getFederatedUser($group, self::GROUP_MEMBER));
		try {
			foreach ($team->groups as $group) {
				$this->addGroup(add: $add, group: $group);
			}
		} finally {
			$circles->stopSession();
		}
	}//end addGroups()

	/**
	 * Add one group to the circle; a group Circles refuses is left out.
	 *
	 * @param callable $add   Adds a group to the circle, through the Circles manager in the owner's session.
	 * @param string   $group The group.
	 *
	 * @return void
	 */
	private function addGroup(callable $add, string $group): void {
		try {
			$add($group);
		} catch (Throwable) {
			return;
		}
	}//end addGroup()
}//end class
