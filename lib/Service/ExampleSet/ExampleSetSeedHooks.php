<?php

/**
 * OpenRegister Example Set Seed Hooks
 *
 * Runs the seed hooks a set's fragments name: content an app keeps in its own
 * tables (launchpad's boards) is applied after an install that was not
 * refused, and reverted when the set is removed. What each call created is
 * recorded in OpenRegister's app config per set.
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
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Applies and reverts the seed hooks of one set.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
 */
class ExampleSetSeedHooks {
	/**
	 * App config key prefix (OpenRegister's) of what the hooks recorded per set.
	 *
	 * @var string
	 */
	public const RECORD_PREFIX = 'example_set_seed_';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $appConfig Keeps the records.
	 * @param ContainerInterface $container Resolves a hook by its class name.
	 * @param LoggerInterface    $logger    Logs a hook that fails.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Apply every hook the plan's fragments name.
	 *
	 * @param string               $set      The set id.
	 * @param array<string, mixed> $plan     The gathered plan.
	 * @param string               $password The run password, '' for none; handed to the hook as option
	 *                                       `password` for the accounts its seed creates, never recorded.
	 *
	 * @return array<string, string> Per app: `applied`, or why it failed.
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
	 */
	public function apply(string $set, array $plan, string $password=''): array {
		$records = $this->records(set: $set);
		$outcome = [];
		$base    = ['set' => $set, 'accounts' => self::accounts(plan: $plan), 'password' => $password];
		foreach (self::seeded(plan: $plan) as $fragment) {
			$app           = (string) ($fragment['app'] ?? '');
			$ran           = $this->run(fragment: $fragment, base: $base);
			$outcome[$app] = $ran['outcome'];
			if (array_key_exists('made', $ran) === true) {
				$records[$app] = self::kept(entry: ($records[$app] ?? []), ran: $ran);
			}
		}

		$this->store(set: $set, records: $records);
		return $outcome;
	}//end apply()

	/**
	 * The plan's fragments that name a seed hook.
	 *
	 * @param array<string, mixed> $plan The gathered set.
	 *
	 * @return array<int|string, array<string, mixed>>
	 */
	private static function seeded(array $plan): array {
		return array_filter(
			(array) ($plan['fragments'] ?? []),
			static fn (mixed $fragment): bool => is_array($fragment) === true && (array) ($fragment['seed'] ?? []) !== []
		);
	}//end seeded()

	/**
	 * The options one hook gets: the set's accounts, the seed's own options, and the run password when one was chosen.
	 *
	 * @param array<string, mixed> $seed The fragment's seed block.
	 * @param array<string, mixed> $base The `accounts` and `password` of the run ('' is no password); its `set` is not passed on.
	 *
	 * @return array<string, mixed>
	 */
	private static function options(array $seed, array $base): array {
		$options = ['accounts' => $base['accounts']] + (array) ($seed['options'] ?? []);
		if ($base['password'] !== '') {
			$options['password'] = $base['password'];
		}

		return $options;
	}//end options()

	/**
	 * Run the seed hook one fragment names; a failure is logged and named, so one bad hook cannot stop the others.
	 *
	 * @param array<string, mixed> $fragment The fragment, with its seed block.
	 * @param array<string, mixed> $base     The `set`, `accounts` and `password` of the run; the set id is only logged.
	 *
	 * @return array{seed: array<string, mixed>, outcome: string, made?: mixed} `applied` with what the hook made, or `failed: <reason>`.
	 */
	private function run(array $fragment, array $base): array {
		$seed = (array) $fragment['seed'];
		try {
			$hook = $this->hook(name: (string) $seed['hook']);
			$made = $hook->apply((string) $seed['seed'], self::options(seed: $seed, base: $base));
		} catch (Throwable $e) {
			$this->logger->warning(
				'[ExampleSetSeedHooks] A seed hook failed',
				['app' => AppIdentity::APP_ID, 'set' => $base['set'], 'hook' => $seed['hook'], 'exception' => $e->getMessage()]
			);
			return ['seed' => $seed, 'outcome' => 'failed: '.$e->getMessage()];
		}

		return ['seed' => $seed, 'outcome' => 'applied', 'made' => $made];
	}//end run()

	/**
	 * Why the plan's hooks would be refused: each one that cannot be resolved or lacks a method.
	 *
	 * @param array<string, mixed> $plan The gathered plan.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
	 */
	public function refusals(array $plan): array {
		$refusals = [];
		foreach ((array) ($plan['fragments'] ?? []) as $fragment) {
			if (is_array($fragment) === false || (array) ($fragment['seed'] ?? []) === []) {
				continue;
			}

			try {
				$this->hook(name: (string) $fragment['seed']['hook']);
			} catch (Throwable $e) {
				$where      = (string) ($fragment['file'] ?? $fragment['app'] ?? '');
				$refusals[] = $where.': seed hook '.$fragment['seed']['hook'].' cannot be used: '.$e->getMessage();
			}
		}

		return $refusals;
	}//end refusals()

	/**
	 * Revert everything the hooks recorded for a set, newest first, and forget the record.
	 *
	 * @param string $set The set id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
	 */
	public function revert(string $set): void {
		foreach ($this->records(set: $set) as $app => $entry) {
			try {
				$this->revertEntry(entry: $entry);
			} catch (Throwable $e) {
				$this->logger->warning(
					'[ExampleSetSeedHooks] A seed hook could not revert',
					['app' => AppIdentity::APP_ID, 'set' => $set, 'seedApp' => $app, 'exception' => $e->getMessage()]
				);
			}
		}

		$this->appConfig->deleteKey(AppIdentity::APP_ID, self::RECORD_PREFIX.$set);
	}//end revert()

	/**
	 * Revert, newest first, what one app's seed hook made.
	 *
	 * @param array<string, mixed> $entry The app's record: its hook, seed and what it made.
	 *
	 * @return void
	 */
	private function revertEntry(array $entry): void {
		$hook = $this->hook(name: (string) ($entry['hook'] ?? ''));
		foreach (array_reverse((array) ($entry['made'] ?? [])) as $made) {
			$hook->revert((string) ($entry['seed'] ?? ''), (array) $made);
		}
	}//end revertEntry()

	/**
	 * The set's people as cast key to account id.
	 *
	 * @param array<string, mixed> $plan The gathered plan.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
	 */
	public static function accounts(array $plan): array {
		$accounts = [];
		foreach ((array) ($plan['cast']['people'] ?? []) as $index => $person) {
			$uid = (string) ($person['uid'] ?? '');
			if (is_array($person) === true && $uid !== '') {
				$accounts[(string) ($person['key'] ?? $index)] = $uid;
			}
		}

		return $accounts;
	}//end accounts()

	/**
	 * One app's record with a new call's result added: empty and repeated results are not kept.
	 *
	 * @param array<string, mixed>                                 $entry The app's record so far.
	 * @param array{seed: array<string, mixed>, made: array<mixed>} $ran   The applied run: the fragment's seed block and what the call returned.
	 *
	 * @return array{hook: string, seed: string, made: list<array<string, mixed>>}
	 */
	private static function kept(array $entry, array $ran): array {
		$made = self::madeBy(ran: $ran);
		$kept = array_values(array_filter((array) ($entry['made'] ?? []), 'is_array'));
		if ($made !== [] && in_array($made, $kept, true) === false) {
			$kept[] = $made;
		}

		return ['hook' => (string) $ran['seed']['hook'], 'seed' => (string) $ran['seed']['seed'], 'made' => $kept];
	}//end kept()

	/**
	 * What an applied hook made, refused with a TypeError when the hook returned no array.
	 *
	 * @param array{made: array<mixed>} $ran The applied run.
	 *
	 * @return array<mixed> What the call returned.
	 */
	private static function madeBy(array $ran): array {
		return $ran['made'];
	}//end madeBy()

	/**
	 * Resolve a hook from the server container; it must have apply() and revert().
	 *
	 * @param string $name The hook's class name.
	 *
	 * @return object
	 *
	 * @throws ExampleSetException When it cannot be resolved or lacks a method.
	 */
	private function hook(string $name): object {
		$hook = $this->container->get($name);
		if (is_object($hook) === false || method_exists($hook, 'apply') === false || method_exists($hook, 'revert') === false) {
			throw new ExampleSetException($name.' is not a seed hook: it needs apply() and revert().');
		}

		return $hook;
	}//end hook()

	/**
	 * The records of a set, per app.
	 *
	 * @param string $set The set id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function records(string $set): array {
		$decoded = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, self::RECORD_PREFIX.$set, '{}'), true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_filter($decoded, 'is_array');
	}//end records()

	/**
	 * Store the records of a set; nothing recorded deletes the key.
	 *
	 * @param string                              $set     The set id.
	 * @param array<string, array<string, mixed>> $records The records per app.
	 *
	 * @return void
	 */
	private function store(string $set, array $records): void {
		if ($records === []) {
			$this->appConfig->deleteKey(AppIdentity::APP_ID, self::RECORD_PREFIX.$set);
			return;
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, self::RECORD_PREFIX.$set, json_encode($records, JSON_THROW_ON_ERROR));
	}//end store()
}//end class
