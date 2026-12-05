<?php

/**
 * Finishes the object index backfill in the background.
 *
 * Every ten minutes: when the index is not complete (new install, upgrade, or
 * a maintenance write failed), copy magic tables into it for up to four
 * minutes, continuing from the cursor. A complete index costs one config read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Service\ObjectIndexBackfill;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the object index backfill until the index is complete.
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
class ObjectIndexBackfillJob extends TimedJob {
	/**
	 * How long one run may keep starting tables, in seconds.
	 *
	 * @var float
	 */
	private const BUDGET_SECONDS = 240.0;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory       $time      Time factory for the parent class.
	 * @param ContainerInterface $container Resolves the backfill at run time.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly ContainerInterface $container,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: 600);
	}//end __construct()

	/**
	 * Continue the backfill when the index is not complete.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 */
	#[\Override]
	protected function run($argument): void {
		try {
			$backfill = $this->container->get(ObjectIndexBackfill::class);
			if ($backfill->isComplete() === true) {
				return;
			}

			$backfill->run(budgetSeconds: self::BUDGET_SECONDS);
		} catch (Throwable $e) {
			$this->container->get(LoggerInterface::class)->error('[ObjectIndexBackfillJob] ' . $e->getMessage());
		}
	}//end run()
}//end class
