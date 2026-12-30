<?php

/**
 * Backfills the quality envelope of objects scored before it existed, once.
 *
 * Daily until it has run to the end once: every register's annotated schemas get the
 * stored body score copied into their objects' empty `@self.quality` envelopes, so the
 * quality statistics report counts them. After one full sweep it costs one config read.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Quality\QualityEnvelopeBackfillSweep;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the quality envelope sweep until it has finished once.
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
class QualityEnvelopeBackfillJob extends TimedJob {
	/**
	 * The config key set once a sweep has run to the end.
	 *
	 * @var string
	 */
	public const DONE = 'quality_envelope_backfill_done';

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory       $time      The clock.
	 * @param IAppConfig         $appConfig Holds the done flag.
	 * @param ContainerInterface $container Builds the sweep only when it runs.
	 *
	 * @return void
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: 86400);
	}//end __construct()

	/**
	 * Sweep once; a failed sweep is logged and tried again the next day.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) TimedJob::run() requires the argument.
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	#[\Override]
	protected function run($argument): void {
		if ($this->appConfig->getValueBool('openregister', self::DONE, false) === true) {
			return;
		}

		try {
			$written = $this->container->get(QualityEnvelopeBackfillSweep::class)->all(now: new DateTimeImmutable());
			$this->appConfig->setValueBool('openregister', self::DONE, true);
			$this->container->get(LoggerInterface::class)->info('[QualityEnvelopeBackfillJob] filled '.$written.' quality envelopes');
		} catch (Throwable $e) {
			$this->container->get(LoggerInterface::class)->error('[QualityEnvelopeBackfillJob] '.$e->getMessage());
		}
	}//end run()
}//end class
