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
	}//end __construct()

	/**
	 * Settle the finished runs, then queue every set whose entry changed.
	 *
	 * @return array<string, string> What happened per set this tick: `queued`, `busy`, `done`, `refused`, `retry` or `skipped`.
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-system-config-names-the-example-sets-to-install
	 */
	public function tick(): array {
		$entries = $this->config->getSystemValue(self::SYSTEM_KEY, []);
		$applied = $this->readApplied();
		$before  = $applied;
		$report  = $this->settle(applied: $applied);

		if (is_array($entries) === false) {
			$entries = [];
		}

		foreach ($entries as $set => $entry) {
			$set = (string) $set;
			if (is_array($entry) === false) {
				$entry = [];
			}

			$fingerprint = self::fingerprint(entry: $entry);
			if (($applied[$set]['fingerprint'] ?? null) === $fingerprint && $this->retriesRefusal(set: $set, applied: $applied[$set]) === false) {
				continue;
			}

			$outcome = $this->queue(set: $set, entry: $entry);
			$report[$set] = $outcome;
			if ($outcome === 'busy') {
				continue;
			}

			$applied[$set] = ['fingerprint' => $fingerprint, 'state' => $outcome, 'at' => time()];
		}

		if ($applied !== $before) {
			$this->appConfig->setValueString(AppIdentity::APP_ID, self::APPLIED_KEY, json_encode($applied, JSON_THROW_ON_ERROR));
		}

		return $report;
	}//end tick()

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
		$adopt = [];
		if (is_array($entry['adopt'] ?? null) === true) {
			$adopt = array_values(array_filter($entry['adopt'], 'is_string'));
		}

		try {
			$options = ExampleSetRunOptions::fromConfigEntry(entry: $entry);
			$started = $this->service->start(action: 'install', set: $set, adopt: $adopt, options: $options);
		} catch (Throwable $e) {
			$this->logger->error(
				'[ExampleSetConfigTrigger] The configured example set could not be queued',
				['app' => AppIdentity::APP_ID, 'set' => $set, 'exception' => $e->getMessage()]
			);
			return 'skipped';
		}

		if ($started['outcome'] === 'queued' || $started['outcome'] === 'busy') {
			return $started['outcome'];
		}

		$this->logger->warning(
			'[ExampleSetConfigTrigger] The configured example set was not queued: '.$started['message'],
			['app' => AppIdentity::APP_ID, 'set' => $set]
		);
		return 'skipped';
	}//end queue()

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
			if (($entry['state'] ?? '') !== 'queued' || $this->service->activeRun(set: (string) $set) !== null) {
				continue;
			}

			$runs ??= array_column($this->service->sets(), 'run', 'id');
			$run    = $runs[$set] ?? null;
			if (is_array($run) === false || ($run['state'] ?? '') !== 'done') {
				// The run failed or vanished: forget the fingerprint so the next tick queues it again.
				unset($applied[$set]);
				$report[$set] = 'retry';
				continue;
			}

			$state = 'refused';
			if (($run['ok'] ?? false) === true) {
				$state = 'done';
			}

			$applied[$set]['state'] = $state;
			$applied[$set]['apps']  = $this->shippingApps(set: (string) $set);
			$report[$set]           = $state;
		}

		return $report;
	}//end settle()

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
