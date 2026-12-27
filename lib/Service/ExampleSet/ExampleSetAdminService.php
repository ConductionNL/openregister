<?php

/**
 * OpenRegister Example Set Admin Service
 *
 * Starts a check, install or removal of an example set as a background run and
 * reports its state. The installer acts as cast accounts only from occ or a
 * background job, and a web request has a signed-in admin, so a run never
 * happens inside the request that asked for it.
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
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\BackgroundJob\ExampleSetRunJob;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallerInterface;
use Throwable;

/**
 * One run record per set in app config; at most one run of a set is queued or running.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The service joins the catalogue, installer, remover, lock and job list by design.
 */
class ExampleSetAdminService implements ExampleSetAdminServiceInterface {
	/**
	 * App-config key prefix of a set's run record.
	 *
	 * @var string
	 */
	public const RUN_KEY_PREFIX = 'example_set_run_';

	/**
	 * Run states that hold the set.
	 *
	 * @var array<int, string>
	 */
	private const ACTIVE = ['queued', 'running'];

	/**
	 * Marks a run done and shapes the view a caller sees.
	 *
	 * @var ExampleSetRunRecord
	 */
	private readonly ExampleSetRunRecord $runRecord;

	/**
	 * Constructor.
	 *
	 * @param ExampleSetCatalogueInterface $catalogue Lists the sets and gathers a plan.
	 * @param ExampleSetRecordInterface    $record    Says whether a set is loaded.
	 * @param ExampleSetInstallerInterface $installer Checks and installs a plan.
	 * @param ExampleSetRemoverInterface   $remover   Removes a set.
	 * @param ExampleSetAdminRuntime             $runtime   App config, job list, lock, crypto, clock and logger.
	 * @param ExampleSetDailyMarksInterface|null $daily     Marks a set for the daily refresh when a run asks for it.
	 * @param ExampleSetHardening|null           $hardening Records the platform administrators and keeps group admin to them.
	 * @param ExampleSetRegistration|null        $signUp    Routes self-registered accounts to the group the set names.
	 * @param ExampleSetSeedHooks|null           $seeds     Applies and reverts the apps' seed hooks the fragments name.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ExampleSetCatalogueInterface $catalogue,
		private readonly ExampleSetRecordInterface $record,
		private readonly ExampleSetInstallerInterface $installer,
		private readonly ExampleSetRemoverInterface $remover,
		private readonly ExampleSetAdminRuntime $runtime,
		private readonly ?ExampleSetDailyMarksInterface $daily=null,
		private readonly ?ExampleSetHardening $hardening=null,
		private readonly ?ExampleSetRegistration $signUp=null,
		private readonly ?ExampleSetSeedHooks $seeds=null,
	) {
		$this->runRecord = new ExampleSetRunRecord();
	}//end __construct()

	/**
	 * Every set an enabled app ships, with its apps, whether it is loaded and its last run.
	 *
	 * @return array<int, array{id: string, apps: array<int, string>, loaded: bool, run: array<string, mixed>|null}>
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	#[\Override]
	public function sets(): array {
		$sets = [];
		foreach ($this->catalogue->sets() as $set => $apps) {
			$set    = (string) $set;
			$sets[] = [
				'id'     => $set,
				'apps'   => $apps,
				'loaded' => ($this->record->isEmpty(record: $this->record->read(set: $set)) === false),
				'run'    => $this->runRecord->forCaller(run: $this->readRun(set: $set)),
			];
		}

		return $sets;
	}//end sets()

	/**
	 * Queue one run of one set, unless a run of that set is queued or running.
	 *
	 * The set's lock is held while the record is read and written, so two
	 * requests at once cannot both queue, and an occ run that holds the set
	 * makes this one busy.
	 *
	 * @param string             $action One of ACTIONS.
	 * @param string             $set    The set id.
	 * @param array<int, string>        $adopt   Existing account ids an install may use (install and check only).
	 * @param ExampleSetRunOptions|null $options The password and daily mark of an install.
	 *
	 * @return array{outcome: string, message: string, run: array<string, mixed>|null}
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-one-run-of-a-set-at-a-time-over-http
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-the-wizard-and-the-config-line-run-one-code-path
	 */
	#[\Override]
	public function start(string $action, string $set, array $adopt=[], ?ExampleSetRunOptions $options=null): array {
		return $this->begin(
			request: ['action' => $action, 'set' => $set, 'adopt' => $adopt, 'refresh' => false],
			options: ($options ?? new ExampleSetRunOptions())
		);
	}//end start()

	/**
	 * Queue an install of one set that rewrites the objects the set already holds (occ --refresh).
	 *
	 * @param string             $set   The set id.
	 * @param array<int, string> $adopt Existing account ids the install may use.
	 *
	 * @return array{outcome: string, message: string, run: array<string, mixed>|null}
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-one-run-of-a-set-at-a-time-over-http
	 */
	#[\Override]
	public function startRefreshingInstall(string $set, array $adopt=[]): array {
		return $this->begin(request: ['action' => 'install', 'set' => $set, 'adopt' => $adopt, 'refresh' => true], options: new ExampleSetRunOptions());
	}//end startRefreshingInstall()

	/**
	 * Queue one run under the set's lock.
	 *
	 * @param array<string, mixed> $request The run: `action` (one of ACTIONS), `set`, `adopt` and `refresh`.
	 * @param ExampleSetRunOptions $options The password, daily mark and hardening of an install.
	 *
	 * @return array{outcome: string, message: string, run: array<string, mixed>|null}
	 */
	private function begin(array $request, ExampleSetRunOptions $options): array {
		$set     = (string) $request['set'];
		$refusal = $this->refusalOf(request: $request);
		if ($refusal !== null) {
			return $refusal;
		}

		if ($this->runtime->lock->hold(set: $set) === false) {
			return $this->busyAnswer(set: $set);
		}

		try {
			return $this->queue(request: $request, options: $options);
		} finally {
			$this->runtime->lock->release(set: $set);
		}
	}//end begin()

	/**
	 * The answer for a run that names no known action or no enabled set, or null when it is fine.
	 *
	 * @param array<string, mixed> $request The run, as begin() takes it.
	 *
	 * @return array{outcome: string, message: string, run: null}|null The refusal, or null.
	 */
	private function refusalOf(array $request): ?array {
		$action = (string) $request['action'];
		$set    = (string) $request['set'];
		if (in_array($action, self::ACTIONS, true) === false) {
			return ['outcome' => 'unknown-action', 'message' => 'No example-set run is called "'.$action.'".', 'run' => null];
		}

		if (array_key_exists($set, $this->catalogue->sets()) === false) {
			return ['outcome' => 'unknown-set', 'message' => 'No enabled app ships an example set "'.$set.'".', 'run' => null];
		}

		return null;
	}//end refusalOf()

	/**
	 * The answer for a set that another run holds.
	 *
	 * @param string $set The set.
	 *
	 * @return array{outcome: string, message: string, run: array<string, mixed>|null} The answer.
	 */
	private function busyAnswer(string $set): array {
		return [
			'outcome' => 'busy',
			'message' => $this->runtime->lock->busy(set: $set),
			'run'     => $this->runRecord->forCaller(run: $this->readRun(set: $set)),
		];
	}//end busyAnswer()

	/**
	 * Write the queued record and add the job, the set held.
	 *
	 * @param array<string, mixed> $request The run, as begin() takes it.
	 * @param ExampleSetRunOptions $options The password (sealed until the run starts), daily mark and hardening.
	 *
	 * @return array{outcome: string, message: string, run: array<string, mixed>|null}
	 */
	private function queue(array $request, ExampleSetRunOptions $options): array {
		$held = $this->heldAnswer(set: (string) $request['set']);
		if ($held !== null) {
			return $held;
		}

		$run = $this->queuedRun(request: $request, options: $options);
		if ($options->password !== '') {
			$run['password'] = $this->runtime->crypto->encrypt($options->password);
		}

		$this->writeRun(run: $run);
		$this->runtime->jobs->add(ExampleSetRunJob::class, ['set' => $run['set']]);

		$message = 'The '.$run['action'].' of set "'.$run['set'].'" is queued.';

		return ['outcome' => 'queued', 'message' => $message, 'run' => $this->runRecord->forCaller(run: $run)];
	}//end queue()

	/**
	 * The busy answer when a run of the set is still active, else null.
	 *
	 * @param string $set The set.
	 *
	 * @return array{outcome: string, message: string, run: array<string, mixed>|null}|null
	 */
	private function heldAnswer(string $set): ?array {
		$held = $this->readRun(set: $set);
		if ($held === null || in_array(($held['state'] ?? ''), self::ACTIVE, true) === false) {
			return null;
		}

		return [
			'outcome' => 'busy',
			'message' => 'A '.$held['action'].' of set "'.$set.'" is '.$held['state'].', so this one was not started.',
			'run'     => $this->runRecord->forCaller(run: $held),
		];
	}//end heldAnswer()

	/**
	 * The queued run record, without the password.
	 *
	 * @param array<string, mixed> $request The run, as begin() takes it.
	 * @param ExampleSetRunOptions $options The daily mark and hardening.
	 *
	 * @return array<string, mixed>
	 */
	private function queuedRun(array $request, ExampleSetRunOptions $options): array {
		return [
			'set'       => (string) $request['set'],
			'action'    => (string) $request['action'],
			'state'     => 'queued',
			'adopt'     => array_values(array_filter(array_map('strval', (array) $request['adopt']), static fn (string $uid): bool => $uid !== '')),
			'refresh'   => ($request['refresh'] === true),
			'queuedAt'  => $this->runtime->time->getTime(),
			'daily'     => $options->daily,
			'hardening' => $options->hardening,
		];
	}//end queuedRun()

	/**
	 * The last run of a set; the first read after an install hands out its new passwords and forgets them.
	 *
	 * @param string $set The set id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-new-passwords-are-shown-once
	 */
	#[\Override]
	public function status(string $set): ?array {
		$run = $this->readRun(set: $set);
		if ($run === null) {
			return null;
		}

		$public = $this->runRecord->forCaller(run: $run);
		if (isset($run['passwords']) === true) {
			$public['passwords'] = $this->decryptPasswords(sealed: (string) $run['passwords']);
			unset($run['passwords']);
			$this->writeRun(run: $run);
		}

		return $public;
	}//end status()

	/**
	 * The queued or running run of a set, or null when none is active; never hands out passwords.
	 *
	 * @param string $set The set id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-the-occ-commands-share-the-admin-runs
	 */
	#[\Override]
	public function activeRun(string $set): ?array {
		$run = $this->readRun(set: $set);
		if ($run === null || in_array(($run['state'] ?? ''), self::ACTIVE, true) === false) {
			return null;
		}

		return $this->runRecord->forCaller(run: $run);
	}//end activeRun()

	/**
	 * Perform the queued run of a set; the background job calls this.
	 *
	 * @param string $set The set id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 * @spec openspec/changes/example-set-abandoned-run/specs/example-sets/spec.md#requirement-a-finished-run-records-the-memory-it-used
	 */
	#[\Override]
	public function runQueued(string $set): void {
		$run = $this->readRun(set: $set);
		if ($run === null || ($run['state'] ?? '') !== 'queued') {
			return;
		}

		$password = $this->takePassword(run: $run);
		$run      = $this->markRunning(run: $run);

		try {
			$run = $this->perform(run: $run, password: $password);
		} catch (Throwable $e) {
			$run = $this->failedRun(run: $run, error: $e);
		}

		$this->finishRun(run: $run);
	}//end runQueued()

	/**
	 * Drop the stored password from the record, mark it running and save it.
	 *
	 * @param array<string, mixed> $run The queued record.
	 *
	 * @return array<string, mixed> The running record.
	 */
	private function markRunning(array $run): array {
		unset($run['password']);
		$run['state']     = 'running';
		$run['startedAt'] = $this->runtime->time->getTime();
		$this->writeRun(run: $run);
		return $run;
	}//end markRunning()

	/**
	 * Log a run that threw and mark its record failed with the reason.
	 *
	 * @param array<string, mixed> $run   The running record.
	 * @param Throwable            $error What the run threw.
	 *
	 * @return array<string, mixed> The failed record.
	 */
	private function failedRun(array $run, Throwable $error): array {
		$this->runtime->logger->error(
			'[ExampleSetAdminService] The '.$run['action'].' of an example set failed',
			['app' => AppIdentity::APP_ID, 'set' => $run['set'], 'exception' => $error->getMessage()]
		);
		$run['state']   = 'failed';
		$run['ok']      = false;
		$run['message'] = $error->getMessage();
		return $run;
	}//end failedRun()

	/**
	 * Stamp the end time and what the run cost, so an operator can compare it with the cron
	 * memory_limit, and save the record.
	 *
	 * @param array<string, mixed> $run The finished or failed record.
	 *
	 * @return void
	 */
	private function finishRun(array $run): void {
		$run['finishedAt']  = $this->runtime->time->getTime();
		$run['peakMemory']  = memory_get_peak_usage(true);
		$run['memoryLimit'] = (string) ini_get('memory_limit');
		$this->writeRun(run: $run);
	}//end finishRun()

	/**
	 * Run the check, install or removal and fold its result into the run.
	 *
	 * @param array<string, mixed> $run      The running record.
	 * @param string               $password The run password, '' for one per new account.
	 *
	 * @return array<string, mixed> The finished record.
	 */
	private function perform(array $run, string $password=''): array {
		if ($run['action'] === 'remove') {
			return $this->performRemove(run: $run);
		}

		$plan  = $this->catalogue->gather(set: (string) $run['set']);
		$hooks = ($this->seeds?->refusals(plan: $plan) ?? []);
		if ($run['action'] === 'check') {
			return $this->performCheck(run: $run, check: ['plan' => $plan, 'hooks' => $hooks]);
		}

		if ($hooks !== []) {
			return $this->runRecord->finished(run: $run, result: ['refusals' => $hooks], ok: false);
		}

		return $this->performInstall(run: $run, install: ['plan' => $plan, 'password' => $password]);
	}//end perform()

	/**
	 * Check whether the set can be installed, adding what the seed hooks refuse.
	 *
	 * @param array<string, mixed> $run   The running record.
	 * @param array<string, mixed> $check The gathered `plan` and the seed hooks' `hooks` refusals.
	 *
	 * @return array<string, mixed> The finished record.
	 */
	private function performCheck(array $run, array $check): array {
		$input  = new ExampleSetInstallInput(plan: $check['plan'], adopt: (array) ($run['adopt'] ?? []));
		$result = $this->installer->check(input: $input);
		$result['refusals'] = array_merge($result['refusals'], $check['hooks']);
		return $this->runRecord->finished(run: $run, result: $result, ok: ($result['refusals'] === []));
	}//end performCheck()

	/**
	 * Remove the set and undo its hardening, registration and seed hooks.
	 *
	 * @param array<string, mixed> $run The running record.
	 *
	 * @return array<string, mixed> The finished record.
	 */
	private function performRemove(array $run): array {
		$set    = (string) $run['set'];
		$result = $this->remover->remove(set: $set);
		$this->hardening?->restore(set: $set);
		$this->signUp?->revert(set: $set);
		$this->seeds?->revert(set: $set);
		return $this->runRecord->finished(run: $run, result: $result, ok: ($result['failed'] === []));
	}//end performRemove()

	/**
	 * Install the set, run the hooks an unrefused install asks for and hand out the made passwords.
	 *
	 * @param array<string, mixed>                                $run     The running record.
	 * @param array{plan: array<string, mixed>, password: string} $install The gathered set, and the run password ('' for one per new account).
	 *
	 * @return array<string, mixed> The finished record.
	 */
	private function performInstall(array $run, array $install): array {
		['plan' => $plan, 'password' => $password] = $install;
		$this->hardening?->recordPlatformAdmins();
		$plan['refresh'] = (($run['refresh'] ?? false) === true);
		$adopt           = (array) ($run['adopt'] ?? []);
		$result          = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, adopt: $adopt, password: $password));
		$passwords       = (array) ($result['passwords'] ?? []);
		unset($result['passwords']);
		$run = $this->runRecord->finished(run: $run, result: $result, ok: ($result['refusals'] === [] && ($result['ok'] ?? false) === true));
		if ($result['refusals'] === []) {
			$run = $this->afterInstall(run: $run, plan: $plan, password: $password);
		}

		// A run password is the one the caller chose; only made ones are handed out.
		return $this->withNewAccounts(run: $run, passwords: $this->handedOut(made: $passwords, chosen: $password));
	}//end performInstall()

	/**
	 * The made passwords to hand out: none when the caller chose the run password.
	 *
	 * @param array<mixed> $made   The made passwords by account name.
	 * @param string       $chosen The run password the caller chose, '' when none.
	 *
	 * @return array<mixed> The passwords to seal in the record.
	 */
	private function handedOut(array $made, string $chosen): array {
		if ($chosen !== '') {
			return [];
		}

		return $made;
	}//end handedOut()

	/**
	 * The record with the made passwords sealed in it and the new account names listed.
	 *
	 * @param array<string, mixed> $run       The finished record.
	 * @param array<mixed>         $passwords The made passwords by account name.
	 *
	 * @return array<string, mixed> The record, unchanged when no password was made.
	 */
	private function withNewAccounts(array $run, array $passwords): array {
		if ($passwords === []) {
			return $run;
		}

		$run['passwords']   = $this->runtime->crypto->encrypt(json_encode($passwords, JSON_THROW_ON_ERROR));
		$run['newAccounts'] = array_keys($passwords);
		return $run;
	}//end withNewAccounts()

	/**
	 * The daily mark, hardening, registration and seed hooks an install that was not refused asks for.
	 *
	 * @param array<string, mixed> $run      The finished record.
	 * @param array<string, mixed> $plan     The gathered set.
	 * @param string               $password The run password, '' for none.
	 *
	 * @return array<string, mixed> The record, its result naming the registration and seed hook outcomes.
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-hardening-keeps-only-the-platform-administrators
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-set-may-route-self-registered-accounts-to-its-own-group
	 */
	private function afterInstall(array $run, array $plan, string $password): array {
		$set = (string) $run['set'];
		if (($run['daily'] ?? false) === true) {
			$this->daily?->mark(set: $set, daily: true);
		}

		// Before hardening: a seed may add its own accounts to group admin.
		if ($this->seeds !== null) {
			$run['result']['seeds'] = $this->seeds->apply(set: $set, plan: $plan, password: $password);
		}

		if (($run['hardening'] ?? false) === true) {
			$this->hardening?->harden(set: $set);
		}

		if ($this->signUp !== null) {
			$run['result']['registration'] = $this->signUp->apply(set: $set, block: $this->signUp->declared(plan: $plan));
		}

		return $run;
	}//end afterInstall()

	/**
	 * The run password, unsealed; '' when the run has none or it cannot be read.
	 *
	 * @param array<string, mixed> $run The queued record.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-run-password-is-given-to-the-sets-own-accounts-and-never-recorded
	 */
	private function takePassword(array $run): string {
		if (is_string($run['password'] ?? null) === false || $run['password'] === '') {
			return '';
		}

		try {
			return $this->runtime->crypto->decrypt($run['password']);
		} catch (Throwable $e) {
			$this->runtime->logger->warning(
				'[ExampleSetAdminService] The run password of an example set could not be read; new accounts get one each',
				['app' => AppIdentity::APP_ID, 'set' => (string) ($run['set'] ?? ''), 'exception' => $e->getMessage()]
			);
			return '';
		}
	}//end takePassword()

	/**
	 * Decrypt the sealed passwords; a password that cannot be read is reported as lost, never guessed.
	 *
	 * @param string $sealed The ICrypto ciphertext.
	 *
	 * @return array<string, string> Password by account id.
	 */
	private function decryptPasswords(string $sealed): array {
		try {
			$passwords = json_decode($this->runtime->crypto->decrypt($sealed), true, 4, JSON_THROW_ON_ERROR);
		} catch (Throwable $e) {
			$this->runtime->logger->warning(
				'[ExampleSetAdminService] The new passwords of an example set could not be read',
				['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()]
			);
			return [];
		}

		return array_map('strval', (array) $passwords);
	}//end decryptPasswords()

	/**
	 * The stored run of a set.
	 *
	 * @param string $set The set id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readRun(string $set): ?array {
		$raw = $this->runtime->appConfig->getValueString(AppIdentity::APP_ID, self::RUN_KEY_PREFIX.$set, '');
		if ($raw === '') {
			return null;
		}

		$run = json_decode($raw, true);
		if (is_array($run) === false) {
			return null;
		}

		return $run;
	}//end readRun()

	/**
	 * Store the run of a set.
	 *
	 * @param array<string, mixed> $run The run.
	 *
	 * @return void
	 */
	private function writeRun(array $run): void {
		$this->runtime->appConfig->setValueString(
			AppIdentity::APP_ID,
			self::RUN_KEY_PREFIX.$run['set'],
			json_encode($run, JSON_THROW_ON_ERROR)
		);
	}//end writeRun()
}//end class
