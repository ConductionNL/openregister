<?php

/**
 * OpenRegister ScheduledNotificationJob
 *
 * 60s TimedJob that fires `x-openregister-notifications` entries whose
 * trigger.type === 'scheduled'. Each entry has a `trigger.intervalSec`
 * (>= 60) that controls how often it fires.
 *
 * For each due notification, the job iterates the schema's objects
 * (optionally filtered by `trigger.filter`) and calls the existing
 * AnnotationNotificationDispatcher with trigger='scheduled'. All
 * channel logic (nc-notification, email, activity, webhook, talk) is
 * reused unchanged.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\BackgroundJob;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\ICache;
use OCP\ICacheFactory;

/**
 * Scheduled notification background job.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class ScheduledNotificationJob extends TimedJob {

	/**
	 * One scan pass over every schema's scheduled rules.
	 *
	 * @var ScheduledScanPass
	 */
	private readonly ScheduledScanPass $scanPass;

	/**
	 * Wire collaborators and configure the timed-job interval.
	 *
	 * @param ITimeFactory                  $time         Nextcloud time factory.
	 * @param ScheduledObjectSources        $sources      Schemas, objects and the filter evaluator.
	 * @param ScheduledNotificationDelivery $delivery     Dispatcher, dedup state, app config and logger.
	 * @param ICacheFactory                 $cacheFactory Distributed cache factory.
	 *
	 * @return void
	 */
	public function __construct(
		ITimeFactory $time,
		ScheduledObjectSources $sources,
		ScheduledNotificationDelivery $delivery,
		ICacheFactory $cacheFactory,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: 60);

		$this->scanPass = new ScheduledScanPass(
			sources: $sources,
			delivery: $delivery,
			ruleRun: self::ruleRun(sources: $sources, delivery: $delivery),
			stateCache: self::stateCache(cacheFactory: $cacheFactory)
		);
	}//end __construct()

	/**
	 * The pass that evaluates one rule and dispatches its due notifications once.
	 *
	 * @param ScheduledObjectSources        $sources  Schemas, objects and the filter evaluator.
	 * @param ScheduledNotificationDelivery $delivery Dispatcher, dedup state, app config and logger.
	 *
	 * @return ScheduledRuleRun The rule run.
	 */
	private static function ruleRun(ScheduledObjectSources $sources, ScheduledNotificationDelivery $delivery): ScheduledRuleRun {
		return new ScheduledRuleRun(
			sources: $sources,
			delivery: $delivery,
			fingerprints: new ScheduledFireFingerprint(),
			dispatch: new ScheduledDedupedDispatch(delivery: $delivery)
		);
	}//end ruleRun()

	/**
	 * The distributed cache that remembers the scan state, or null when none is available.
	 *
	 * @param ICacheFactory $cacheFactory Distributed cache factory.
	 *
	 * @return ICache|null The cache, or null when the factory cannot make one.
	 */
	private static function stateCache(ICacheFactory $cacheFactory): ?ICache {
		try {
			return $cacheFactory->createDistributed('openregister_scheduled_notifs');
		} catch (\Throwable $e) {
			return null;
		}
	}//end stateCache()

	/**
	 * Iterate every schema and fire any due scheduled notifications.
	 *
	 * @param mixed $argument Background-job argument (unused).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	#[\Override]
	protected function run($argument): void {
		$this->scanPass->scan();
	}//end run()
}//end class
