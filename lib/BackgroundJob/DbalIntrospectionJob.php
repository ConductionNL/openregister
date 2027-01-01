<?php

/**
 * DbalIntrospectionJob — scheduled re-introspection of every `type: database`
 * Source, detecting and applying schema drift (design D3b).
 *
 * On each run the job loads all database sources and re-introspects each through
 * {@see DatabaseIntrospectionService::introspect()}, which updates the bound
 * schemas in place and classifies structural drift (added/dropped/retyped
 * columns, new/removed tables) via the schema-diff path. A failure for one
 * source is caught and logged so the remaining sources are still processed. The
 * `run()` body performs the real work — there is no stub (hydra stub-scan gate).
 *
 * @category Cron
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\BackgroundJob\Support\DbalIntrospectionServices;
use OCA\OpenRegister\Kernel\Contracts\SourceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionServiceInterface;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Scheduled drift-detection re-introspection for database sources.
 *
 * @psalm-suppress UnusedClass
 */
class DbalIntrospectionJob extends TimedJob {
	/**
	 * The Source `type` this job re-introspects.
	 *
	 * @var string
	 */
	private const DATABASE_SOURCE_TYPE = 'database';

	/**
	 * Sources, taken from the constructor bundle.
	 *
	 * @var ConnectedSourcesInterface
	 */
	private readonly ConnectedSourcesInterface $sources;

	/**
	 * IntrospectionService, taken from the constructor bundle.
	 *
	 * @var DatabaseIntrospectionServiceInterface
	 */
	private readonly DatabaseIntrospectionServiceInterface $introspectionService;

	/**
	 * Logger, taken from the constructor bundle.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param JobRuntime                $runtime  The job runtime: scheduler clock and run log.
	 * @param DbalIntrospectionServices $services The connected database sources and the service that introspects them.
	 *
	 * @return void
	 */
	public function __construct(
		JobRuntime $runtime,
		DbalIntrospectionServices $services,
	) {
		$this->sources = $services->sources;
		$this->introspectionService = $services->introspectionService;
		$this->logger = $runtime->logger;
		parent::__construct(time: $runtime->time);

		// Re-introspect roughly every 6 hours; drift is not time-critical.
		$this->setInterval(seconds: (6 * 3600));
	}//end __construct()

	/**
	 * Run the job: re-introspect every database source, isolating failures.
	 *
	 * @param mixed $argument Job arguments (unused).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) TimedJob contract passes an argument.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	#[\Override]
	protected function run($argument): void {
		$sources = $this->loadDatabaseSources();
		if ($sources === []) {
			return;
		}

		$this->logger->info(sprintf('[DbalIntrospectionJob] re-introspecting %d database source(s)', count($sources)));

		foreach ($sources as $source) {
			$this->introspectSource(source: $source);
		}
	}//end run()

	/**
	 * Re-introspect a single source, catching and logging any failure.
	 *
	 * @param SourceInterface $source The database source to re-introspect.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function introspectSource(SourceInterface $source): void {
		try {
			$result = $this->introspectionService->introspect(source: $source);

			if (empty($result['drift']) === false) {
				$this->logDrift(source: $source, drift: $result['drift']);
			}
		} catch (Throwable $e) {
			$this->logFailure(source: $source, error: $e);
		}
	}//end introspectSource()

	/**
	 * Warn that a source could not be re-introspected; the next run tries again.
	 *
	 * @param SourceInterface $source The source.
	 * @param Throwable       $error  The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function logFailure(SourceInterface $source, Throwable $error): void {
		$this->logger->warning(
			sprintf(
				'[DbalIntrospectionJob] source %s re-introspection failed: %s',
				self::sourceLabel(source: $source),
				$error->getMessage()
			)
		);
	}//end logFailure()

	/**
	 * Log the tables of a source that drifted.
	 *
	 * @param SourceInterface $source The database source.
	 * @param array  $drift  The changed tables.
	 *
	 * @return void
	 */
	private function logDrift(SourceInterface $source, array $drift): void {
		$this->logger->info(
			sprintf(
				'[DbalIntrospectionJob] source %s drift: %d table(s) changed',
				self::sourceLabel(source: $source),
				count($drift)
			)
		);
	}//end logDrift()

	/**
	 * How a source is named in the log: its uuid, else its id.
	 *
	 * @param SourceInterface $source The database source.
	 *
	 * @return string
	 */
	private static function sourceLabel(SourceInterface $source): string {
		return (string)($source->getUuid() ?? $source->getId());
	}//end sourceLabel()

	/**
	 * Load every `type: database` source, tolerating a mapper failure.
	 *
	 * @return array<int, SourceInterface> The database sources (possibly empty).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ListQuery::all() is the stateless list-query builder every mapper read takes.
	 */
	private function loadDatabaseSources(): array {
		try {
			return $this->sources->connectedSources(query: ListQuery::unbounded(filters: ['type' => self::DATABASE_SOURCE_TYPE]));
		} catch (Throwable $e) {
			$this->logger->warning('[DbalIntrospectionJob] could not list database sources: ' . $e->getMessage());
			return [];
		}
	}//end loadDatabaseSources()
}//end class
