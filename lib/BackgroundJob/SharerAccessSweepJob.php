<?php

/**
 * OpenRegister SharerAccessSweepJob
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\BackgroundJob\Support\SharerAccessSweepSources;
use OCA\OpenRegister\Kernel\Contracts\Core\ManagedFolderRootInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Rbac\SharerFolderAccess;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\BackgroundJob\TimedJob;
use OCP\Files\NotFoundException;
use OCP\Share\IShare;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Hourly: ends every sharer view whose holder may no longer share the object.
 *
 * A change of owner through OpenRegister ends the former owner's view at once.
 * Access also ends by paths OpenRegister does not see, such as a user leaving
 * the admin group or an organisation withdrawing the right to manage grants.
 * This sweep ends those views.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
class SharerAccessSweepJob extends TimedJob {

	/**
	 * Once an hour.
	 *
	 * @var int
	 */
	private const INTERVAL_SECONDS = 3600;

	/**
	 * SharerAccess, taken from the constructor bundle.
	 *
	 * @var SharerFolderAccess
	 */
	private readonly SharerFolderAccess $sharerAccess;

	/**
	 * Folders, taken from the constructor bundle.
	 *
	 * @var ManagedFolderRootInterface
	 */
	private readonly ManagedFolderRootInterface $folders;

	/**
	 * Objects, taken from the constructor bundle.
	 *
	 * @var ObjectReaderInterface
	 */
	private readonly ObjectReaderInterface $objects;

	/**
	 * Logger, taken from the constructor bundle.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param JobRuntime               $runtime The job runtime: scheduler clock and run log.
	 * @param SharerAccessSweepSources $sources The sharer folder access and the folders and objects it walks.
	 */
	public function __construct(
		JobRuntime $runtime,
		SharerAccessSweepSources $sources,
	) {
		$this->sharerAccess = $sources->sharerAccess;
		$this->folders = $sources->reads->folders;
		$this->objects = $sources->reads->objects;
		$this->logger = $runtime->logger;
		parent::__construct(time: $runtime->time);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
		$this->setTimeSensitivity(sensitivity: self::TIME_SENSITIVE);
	}//end __construct()

	/**
	 * Run the sweep. It never throws, so the job is not disabled by one bad run.
	 *
	 * @param mixed $argument The job argument (unused).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The TimedJob contract; the sweep takes no argument.
	 */
	#[\Override]
	protected function run($argument): void {
		try {
			$ended = $this->sweep();
			$this->logger->info('[SharerAccessSweepJob] Ended {count} sharer views', ['count' => $ended]);
		} catch (Throwable $e) {
			$this->logger->warning('[SharerAccessSweepJob] Sweep failed: {error}', ['error' => $e->getMessage(), 'exception' => $e]);
		}
	}//end run()

	/**
	 * End every sharer view whose holder may no longer share its object, or whose object is gone.
	 *
	 * @return int How many views were ended.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function sweep(): int {
		$owner = $this->folders->getOpenRegisterUserFolder()->getOwner()?->getUID();
		if ($owner === null) {
			return 0;
		}

		$ended = 0;
		foreach ($this->sharerAccess->allViews(owner: $owner) as $view) {
			$ended += $this->endIfStale(view: $view);
		}

		return $ended;
	}//end sweep()

	/**
	 * End one view when its sharer no longer has access.
	 *
	 * @param IShare $view The view.
	 *
	 * @return int The number of views ended: 0 or 1.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	private function endIfStale(IShare $view): int {
		try {
			$object = $this->objectOf(view: $view);
		} catch (Throwable $e) {
			// A lookup that failed says nothing about access; the next run tries again.
			return 0;
		}

		return $this->sharerAccess->endStaleViews(object: $object, views: [$view]);
	}//end endIfStale()

	/**
	 * The object whose folder a view shows, or null when the folder or the object is gone.
	 *
	 * @param IShare $view The view.
	 *
	 * @return ObjectEntity|null
	 *
	 * @throws Throwable When the lookup itself fails.
	 */
	private function objectOf(IShare $view): ?ObjectEntity {
		try {
			$name = $view->getNode()->getName();
		} catch (NotFoundException $e) {
			return null;
		}

		try {
			return $this->objects->find(identifier: $name, _rbac: false, _multitenancy: false);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end objectOf()
}//end class
