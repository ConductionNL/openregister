<?php

/**
 * OpenRegister Example Set Config Trigger
 *
 * Installs the example sets the system config value `openregister.example_sets`
 * names, through the same service the setup wizards call. It queues a set
 * again only when its entry changed since its last finished run, so a demo
 * tenant gets its data from one config line, without occ or a shell.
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
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-system-config-names-the-example-sets-to-install
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\IAppConfig;
use OCP\IConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Compares the configured sets with what was applied and queues the changed ones.
 *
 * The applied record holds per set `{fingerprint, state, at}`. `queued` waits
 * for the run to finish; a run that failed is forgotten so the next tick tries
 * again; a refusal or an unknown set keeps its fingerprint until the line changes,
 * except that a refused set that is not installed is queued again once the apps
 * that ship it change (an app the platform enables after the first tick).
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-system-config-names-the-example-sets-to-install
 */
class ExampleSetConfigTrigger {
	/**
	 * The system config key that names the sets.
	 *
	 * @var string
	 */
	public const SYSTEM_KEY = 'openregister.example_sets';

	/**
	 * The app config key of what was applied.
	 *
	 * @var string
	 */
	public const APPLIED_KEY = 'example_set_config_applied';

	/**
	 * Seconds after which a queued or running run that never finished counts as abandoned.
	 *
	 * A run whose PHP process died (out of memory, a pod restart, an upgrade) keeps
	 * state `running` for ever; without this the set never finishes or retries.
	 * Thirty minutes is several times the longest run seen (a first Zuiddrecht
	 * install takes minutes), so a dead run is retried within one demo session
	 * instead of two hours later.
	 */
	public const ABANDONED_AFTER = 1800;

	/**
	 * Tells a live run from an abandoned one and marks the abandoned one failed.
	 *
	 * @var ExampleSetAbandonedRun
	 */
	private readonly ExampleSetAbandonedRun $abandoned;

	/**
	 * Constructor.
	 *
	 * @param IConfig                         $config    Reads the system config.
	 * @param IAppConfig                      $appConfig Keeps the applied record.
	 * @param ExampleSetAdminServiceInterface $service   The wizard's service, which queues and runs the install.
	 * @param LoggerInterface                 $logger    Names a set that cannot be installed.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly IAppConfig $appConfig,
		private readonly ExampleSetAdminServiceInterface $service,
		private readonly LoggerInterface $logger,
	) {
		$this->abandoned = new ExampleSetAbandonedRun(appConfig: $appConfig, service: $service);
	}//end __construct()

	/**
	 * Settle the finished runs, then queue every set whose entry changed.
	 *
	 * @return array<string, string> What happened per set this tick: `queued`, `busy`, `done`, `refused`, `retry` or `skipped`.
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-system-config-names-the-example-sets-to-install
	 */
	public function tick(): array {
		$applied = $this->readApplied();
		$before  = $applied;
		$report  = $this->settle(applied: $applied);

		foreach ($this->configuredEntries() as $set => $entry) {
			$outcome = $this->queueChanged(set: (string) $set, entry: $entry, applied: $applied);
			if ($outcome !== null) {
				$report[$set] = $outcome;
			}
		}

		if ($applied !== $before) {
			$this->appConfig->setValueString(AppIdentity::APP_ID, self::APPLIED_KEY, json_encode($applied, JSON_THROW_ON_ERROR));
		}

		return $report;
	}//end tick()

	/**
	 * The entries of system config `openregister.example_sets`, by set id; an entry that is not a map counts as an empty one.
	 *
	 * @return array<string, array<mixed>>
	 */
	private function configuredEntries(): array {
		$entries = $this->config->getSystemValue(self::SYSTEM_KEY, []);
		if (is_array($entries) === false) {
			return [];
		}

		$configured = [];
		foreach ($entries as $set => $entry) {
			$configured[$set] = [];
			if (is_array($entry) === true) {
				$configured[$set] = $entry;
			}
		}

		return $configured;
	}//end configuredEntries()

	/**
	 * Queue one set when its entry changed (or a refusal may be retried), and record the attempt.
	 *
	 * @param string                              $set     The set id.
	 * @param array<mixed>                        $entry   Its options.
	 * @param array<string, array<string, mixed>> $applied The applied record, updated in place.
	 *
	 * @return string|null The outcome of the queue, or null when the entry did not change.
	 */
	private function queueChanged(string $set, array $entry, array &$applied): ?string {
		$fingerprint = self::fingerprint(entry: $entry);
		if (($applied[$set]['fingerprint'] ?? null) === $fingerprint && $this->retries(set: $set, applied: $applied[$set]) === false) {
			return null;
		}

		$outcome = $this->queueReclaiming(set: $set, entry: $entry);
		if ($outcome !== 'busy') {
			$applied[$set] = ['fingerprint' => $fingerprint, 'state' => $outcome, 'at' => time()];
		}

		return $outcome;
	}//end queueChanged()

	/**
	 * Queue one set; a busy answer from an abandoned run marks that run failed and queues once more.
	 *
	 * A busy answer without an active run (another process holds the set's lock) is left for the next tick.
	 *
	 * Settling only looks at sets the applied record holds as queued. A run left
	 * `running` by a dead process under any other record (the record was cleared by
	 * hand, or written by an older release) answered busy on every tick for ever.
	 *
	 * @param string       $set   The set id.
	 * @param array<mixed> $entry Its options.
	 *
	 * @return string `queued`, `busy` or `skipped`.
	 *
	 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-an-abandoned-run-does-not-block-the-config-line
	 */
	private function queueReclaiming(string $set, array $entry): string {
		$outcome = $this->queue(set: $set, entry: $entry);
		if ($outcome === 'busy' && $this->abandoned->reclaims(set: $set) === true) {
			$this->logger->warning(
				'[ExampleSetConfigTrigger] An abandoned example-set run was marked failed and is queued again',
				['app' => AppIdentity::APP_ID, 'set' => $set]
			);
			$outcome = $this->queue(set: $set, entry: $entry);
		}

		return $outcome;
	}//end queueReclaiming()

	/**
	 * A stable fingerprint of one entry; key order does not matter.
	 *
	 * @param array<mixed> $entry The entry of one set.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-system-config-names-the-example-sets-to-install
	 */
	public static function fingerprint(array $entry): string {
		return hash('sha256', json_encode(self::sorted(value: $entry), JSON_THROW_ON_ERROR));
	}//end fingerprint()

	/**
	 * A value with every map sorted by key, lists kept in order.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private static function sorted(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		if (array_is_list($value) === false) {
			ksort($value);
		}

		return array_map(static fn (mixed $item): mixed => self::sorted(value: $item), $value);
	}//end sorted()

	/**
	 * Queue the install of one set; never throws, so one bad entry cannot stall cron.
	 *
	 * @param string       $set   The set id.
	 * @param array<mixed> $entry Its options.
	 *
	 * @return string `queued`, `busy` or `skipped`.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) A named constructor of the run options value object.
	 */
	private function queue(string $set, array $entry): string {
		try {
			$options = ExampleSetRunOptions::fromConfigEntry(entry: $entry);
			$started = $this->service->start(action: 'install', set: $set, adopt: self::adopted(entry: $entry), options: $options);
		} catch (Throwable $e) {
			$this->logger->error(
				'[ExampleSetConfigTrigger] The configured example set could not be queued',
				['app' => AppIdentity::APP_ID, 'set' => $set, 'exception' => $e->getMessage()]
			);
			return 'skipped';
		}

		return $this->outcomeOf(set: $set, started: $started);
	}//end queue()

	/**
	 * The account ids an entry lets the install adopt.
	 *
	 * @param array<mixed> $entry The entry of one set.
	 *
	 * @return array<int, string>
	 */
	private static function adopted(array $entry): array {
		if (is_array($entry['adopt'] ?? null) === false) {
			return [];
		}

		return array_values(array_filter($entry['adopt'], 'is_string'));
	}//end adopted()

	/**
	 * What a start of the admin service means for this tick; a refusal is logged.
	 *
	 * @param string               $set     The set id.
	 * @param array<string, mixed> $started The service's answer.
	 *
	 * @return string `queued`, `busy` or `skipped`.
	 */
	private function outcomeOf(string $set, array $started): string {
		if ($started['outcome'] === 'queued' || $started['outcome'] === 'busy') {
			return $started['outcome'];
		}

		$this->logger->warning(
			'[ExampleSetConfigTrigger] The configured example set was not queued: '.$started['message'],
			['app' => AppIdentity::APP_ID, 'set' => $set]
		);
		return 'skipped';
	}//end outcomeOf()

	/**
	 * Fold the outcome of every finished queued run into the applied record.
	 *
	 * @param array<string, array<string, mixed>> $applied The applied record, updated in place.
	 *
	 * @return array<string, string> `done`, `refused` or `retry` per settled set.
	 */
	private function settle(array &$applied): array {
		$report = [];
		$runs   = null;
		foreach ($applied as $set => $entry) {
			if (($entry['state'] ?? '') !== 'queued' || $this->abandoned->stillActive(set: (string) $set) === true) {
				continue;
			}

			$runs ??= array_column($this->service->sets(), 'run', 'id');
			$report[$set] = $this->settleRun(set: (string) $set, run: ($runs[$set] ?? null), applied: $applied);
		}

		return $report;
	}//end settle()

	/**
	 * Fold one finished run into the applied record.
	 *
	 * @param string                              $set     The set id.
	 * @param mixed                               $run     The set's last run, as the admin service lists it.
	 * @param array<string, array<string, mixed>> $applied The applied record, updated in place.
	 *
	 * @return string `done`, `refused` or `retry`.
	 */
	private function settleRun(string $set, mixed $run, array &$applied): string {
		if (is_array($run) === false || ($run['state'] ?? '') !== 'done') {
			// The run failed or vanished: forget the fingerprint so the next tick queues it again.
			unset($applied[$set]);
			return 'retry';
		}

		$state = 'refused';
		if (($run['ok'] ?? false) === true) {
			$state = 'done';
		}

		$applied[$set]['state'] = $state;
		$applied[$set]['apps']  = $this->shippingApps(set: $set);
		return $state;
	}//end settleRun()

	/**
	 * Whether an unchanged line should be queued again: a refusal or a skip the shipping apps have since resolved.
	 *
	 * @param string               $set     The set id.
	 * @param array<string, mixed> $applied Its applied record.
	 *
	 * @return bool
	 */
	private function retries(string $set, array $applied): bool {
		return $this->retriesRefusal(set: $set, applied: $applied) === true || $this->retriesSkip(set: $set, applied: $applied) === true;
	}//end retries()

	/**
	 * Whether a refused, uninstalled set should be queued again: the apps that ship it changed since.
	 *
	 * @param string               $set     The set id.
	 * @param array<string, mixed> $applied Its applied record.
	 *
	 * @return bool
	 */
	private function retriesRefusal(string $set, array $applied): bool {
		if (($applied['state'] ?? '') !== 'refused' || is_array($applied['apps'] ?? null) === false) {
			return false;
		}

		$current = $this->shippingSet(set: $set);
		if ($current === null || $current['loaded'] === true) {
			return false;
		}

		return $this->sortedApps(apps: $current['apps']) !== $applied['apps'];
	}//end retriesRefusal()

	/**
	 * Whether a skipped set should be queued again: an enabled app ships it now.
	 *
	 * A set is skipped when no enabled app shipped it at that tick, or queueing
	 * it threw. That happens in the middle of an upgrade, when the shipping app
	 * is disabled or not yet migrated. Recording the fingerprint then made the
	 * skip permanent: the config line never changed again, so the set never
	 * installed (zuiddrecht-prod, 24 Dec 2026).
	 *
	 * @param string               $set     The set id.
	 * @param array<string, mixed> $applied Its applied record.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-an-abandoned-run-does-not-block-the-config-line
	 */
	private function retriesSkip(string $set, array $applied): bool {
		if (($applied['state'] ?? '') !== 'skipped') {
			return false;
		}

		$current = $this->shippingSet(set: $set);
		return $current !== null && $current['loaded'] === false;
	}//end retriesSkip()

	/**
	 * The sorted ids of the apps that ship one set now.
	 *
	 * @param string $set The set id.
	 *
	 * @return array<int, string>
	 */
	private function shippingApps(string $set): array {
		return $this->sortedApps(apps: $this->shippingSet(set: $set)['apps'] ?? []);
	}//end shippingApps()

	/**
	 * One set as the service lists it, or null when no enabled app ships it.
	 *
	 * @param string $set The set id.
	 *
	 * @return array{id: string, apps: array<int, string>, loaded: bool, run: array<string, mixed>|null}|null
	 */
	private function shippingSet(string $set): ?array {
		foreach ($this->service->sets() as $listed) {
			if ($listed['id'] === $set) {
				return $listed;
			}
		}

		return null;
	}//end shippingSet()

	/**
	 * App ids, sorted, without duplicates.
	 *
	 * @param array<int, string> $apps The app ids.
	 *
	 * @return array<int, string>
	 */
	private function sortedApps(array $apps): array {
		$apps = array_values(array_unique($apps));
		sort($apps);
		return $apps;
	}//end sortedApps()

	/**
	 * The applied record.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function readApplied(): array {
		$decoded = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, self::APPLIED_KEY, '{}'), true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_filter($decoded, 'is_array');
	}//end readApplied()
}//end class
