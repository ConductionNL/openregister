<?php

/**
 * OpenRegister Example Set Installer
 *
 * Installs an example set gathered by ExampleSetCatalogue. First a check pass
 * resolves every placeholder and lookup, checks the cast and validates every
 * object against its real schema; when that pass refuses anything, nothing is
 * written. Then the write pass creates what the install record does not hold
 * yet, keeping the record after every step, and finally every created object
 * is read back and compared with what was sent.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Event\ExampleSetInstalledEvent;
use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallerInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\CauseFrame;
use OCA\OpenRegister\Service\OrganisationContext;
use OCA\OpenRegister\Service\WriteCause;
use OCP\EventDispatcher\IEventDispatcher;
use Throwable;

/**
 * Checks, installs and proves an example set.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One install flow: check, accounts, objects, proof.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     One install flow: check, accounts, objects, proof.
 * @SuppressWarnings(PHPMD.TooManyMethods)            Each part of a fragment has its own check and write step.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)    One collaborator per part of a fragment, each small and separately tested.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
 */
class ExampleSetInstaller implements ExampleSetInstallerInterface {
	/**
	 * The report an install starts from.
	 */
	private const EMPTY_REPORT = [
		'refusals'        => [],
		'registers'       => [],
		'users'           => [],
		'groups'          => [],
		'memberships'     => [],
		'subAdmins'       => [],
		'changes'         => [],
		'appConfig'       => [],
		'userPreferences' => [],
		'tasks'           => [],
		'views'           => [],
		'watchers'        => [],
		'parties'         => [],
		'notes'           => [],
		'readStates'      => [],
		'flows'           => [],
		'files'           => 0,
		'passwords'       => [],
		'types'           => [],
		'dropped'         => [],
		'skipped'         => [],
		'left'            => [],
		'missing'         => [],
		'lost'            => [],
		'refusedFiles'    => [],
		'ok'              => false,
	];

	/**
	 * Constructor.
	 *
	 * @param ExampleSetInstallerObjects $objects Register access, placeholders, the install record and the proof.
	 * @param ExampleSetInstallerSetup   $setup   Accounts, prerequisites, app config and user preferences.
	 * @param ExampleSetInstallerWriters $writers Changes, files, engine rows and the refresh rewriter.
	 * @param ExampleSetLock|null        $lock    One install or removal of a set at a time; null holds nothing.
	 * @param IEventDispatcher|null      $events  Announces a finished install; null announces nothing.
	 * @return void
	 */
	public function __construct(
		private readonly ExampleSetInstallerObjects $objects,
		private readonly ExampleSetInstallerSetup $setup,
		private readonly ExampleSetInstallerWriters $writers,
		private readonly ?ExampleSetLock $lock=null,
		private readonly ?IEventDispatcher $events=null,
	) {
	}//end __construct()

	/**
	 * Check a set without writing any of its accounts, groups or objects.
	 *
	 * A register the set requires that is not on the instance is imported
	 * first, because its schemas are what the objects are checked against;
	 * the import is recorded, and remove takes it away again.
	 *
	 * An account id the set creates (a cast member's or a service account's)
	 * counts as existing for a `user` format here: the accounts are written
	 * first in a real install, and no other id is let through.
	 *
	 * @param ExampleSetInstallInput $input The plan, the account ids the administrator lets the set use although it
	 *                                      did not create them, and the install day (now in the set's time zone when
	 *                                      null); the password is not used.
	 *
	 * @return array{refusals: array<int, string>, checked: array<string, int>, checkedChanges: array<string, int>, registers: array<string, string>}
	 *         Every refusal, the number of objects (`checked`) and of changes (`checkedChanges`) checked per register
	 *         and schema, counted apart as an install reports them, and per required register `imported` or `kept`.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	#[\Override]
	public function check(ExampleSetInstallInput $input): array {
		$today    = ($input->today ?? $this->today(timezone: (string) $input->plan['timezone']));
		$password = ExampleSetInstallRequest::CHECK_PASSWORD;
		return $this->checked(request: new ExampleSetInstallRequest(plan: $input->plan, adopt: $input->adopt, password: $password, today: $today));
	}//end check()

	/**
	 * Check a set as check() describes it.
	 *
	 * @param ExampleSetInstallRequest $request The plan, the adoptable account ids and the install day.
	 *
	 * @return array{refusals: array<int, string>, checked: array<string, int>, checkedChanges: array<string, int>, registers: array<string, string>}
	 *         As check() returns it.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	private function checked(ExampleSetInstallRequest $request): array {
		$plan      = $request->plan;
		$record    = $this->objects->record->read(set: (string) $plan['set']);
		$ready     = $this->setup->prerequisites->ensure(plan: $plan, record: $record);
		$run       = new ExampleSetCheckRun(plan: $plan, record: $record);
		$run->base = $this->checkBase(request: $request, run: $run);
		$vouched       = new ExampleSetVouchedAccounts(record: $run->record, adopt: $request->adopt);
		$run->refusals = array_merge($ready['refusals'], $this->setup->people->refusals(plan: $plan, vouched: $vouched));
		$run->users    = $this->setup->people->declaredUids(plan: $plan);
		foreach ($plan['fragments'] as $fragment) {
			$this->checkFragment(run: $run, fragment: $fragment);
		}

		return self::checkOutcome(run: $run, registers: $ready['registers']);
	}//end checked()

	/**
	 * The context a check's placeholders draw on: the prerequisites' context
	 * with the plan's ids, the set's values and the set's groups.
	 *
	 * @param ExampleSetInstallRequest $request The plan, the adoptable account ids and the install day.
	 * @param ExampleSetCheckRun       $run     The check run, its record read.
	 *
	 * @return array<string, mixed>
	 */
	private function checkBase(ExampleSetInstallRequest $request, ExampleSetCheckRun $run): array {
		$plan = $request->plan;
		$base = $this->withIds(plan: $plan, base: $this->setup->prerequisites->context(plan: $plan, today: $request->today));
		// Only app config values may quote the run password (configContext()).
		$base['setValues'] = $request->setValues();
		$base['setGroups'] = $this->setup->people->groupsOfSet(plan: $plan, record: $run->record);
		return $base;
	}//end checkBase()

	/**
	 * What a check run found: its refusals, what it skipped and checked, and the registers ready for it.
	 *
	 * @param ExampleSetCheckRun $run       The finished check run.
	 * @param array              $registers The registers the prerequisites made ready.
	 *
	 * @return array<string, mixed>
	 */
	private static function checkOutcome(ExampleSetCheckRun $run, array $registers): array {
		return [
			'refusals'       => $run->refusals,
			'skipped'        => $run->skipped,
			'checked'        => $run->checked,
			'checkedChanges' => $run->checkedChanges,
			'registers'      => $registers,
		];
	}//end checkOutcome()

	/**
	 * Check one fragment: its objects, then its changes, app config, user preferences and engine rows.
	 *
	 * @param ExampleSetCheckRun   $run      The check; its refusals and counts grow.
	 * @param array<string, mixed> $fragment The fragment.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	private function checkFragment(ExampleSetCheckRun $run, array $fragment): void {
		$run->fragment = $fragment;
		$run->objects  = [];
		$run->files    = [];
		foreach ($fragment['objects'] as $object) {
			$this->checkObject(run: $run, object: $object);
		}

		$run->refusals = array_merge($run->refusals, $this->fragmentRefusals(run: $run, context: $this->checkContext(run: $run)));
	}//end checkFragment()

	/**
	 * The context a fragment's rows are checked in: its planned objects and files, its flows and access links.
	 *
	 * @param ExampleSetCheckRun $run The check run, its objects checked.
	 *
	 * @return array<string, mixed>
	 */
	private function checkContext(ExampleSetCheckRun $run): array {
		return [
			'objects'     => $run->objects,
			'files'       => $run->files,
			'flows'       => $this->objects->values->flowsOf(fragment: $run->fragment, record: null),
			'accessLinks' => $this->engineRows()->accessLinksOf(fragment: $run->fragment, record: null),
		] + $run->base;
	}//end checkContext()

	/**
	 * Why a fragment's changes, app config, user preferences and engine rows would be refused.
	 *
	 * @param ExampleSetCheckRun   $run     The check run.
	 * @param array<string, mixed> $context The fragment's check context.
	 *
	 * @return list<string>
	 */
	private function fragmentRefusals(ExampleSetCheckRun $run, array $context): array {
		$fragment = $run->fragment;
		$views    = $this->objects->values->viewsOf(fragment: $fragment, record: null);
		return array_merge(
			$this->checkChanges(run: $run, context: ($context + ['planned' => $run->planned])),
			$this->checkAppConfig(fragment: $fragment, context: $context),
			$this->checkUserPreferences(run: $run, context: ($context + ['views' => $views])),
			$this->engineRows()->check(
				write: new ExampleSetFragmentWrite(fragment: $fragment, context: $context, values: $this->objects->values),
				users: $run->users
			)
		);
	}//end fragmentRefusals()

	/**
	 * The engine row kinds; none when the installer has no engine writers.
	 *
	 * @return ExampleSetEngineKinds
	 */
	private function engineRows(): ExampleSetEngineKinds {
		return ($this->writers->engineRows ?? new ExampleSetEngineKinds());
	}//end engineRows()

	/**
	 * Check one declared object: it resolves, and what it would send is valid with its files.
	 *
	 * @param ExampleSetCheckRun   $run    The check; its refusals, counts and objects so far grow.
	 * @param array<string, mixed> $object The declared object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	private function checkObject(ExampleSetCheckRun $run, array $object): void {
		$type = $object['register'].' '.$object['schema'];
		$run->checked[$type] = (($run->checked[$type] ?? 0) + 1);
		$resolved = $this->resolve(object: $object, scope: $this->checkScope(run: $run));
		if (($resolved['skippable'] ?? false) === true) {
			// An optional entry whose lookup found nothing (its app is not
			// installed, or the row is not there) is left out, not refused.
			$run->skipped[] = $this->objectWhere(run: $run, object: $object).': '.$resolved['refusal'];
			return;
		}

		if ($resolved['refusal'] !== '') {
			$run->refusals[] = $this->objectWhere(run: $run, object: $object).': '.$resolved['refusal'];
			$run->objects[$object['key']] = $this->standIn(name: $run->fragment['app'].'/'.$object['key'], data: []);
			return;
		}

		$this->planObject(run: $run, declared: new ExampleSetResolvedObject(object: $object, resolved: $resolved));
	}//end checkObject()

	/**
	 * The scope a check resolves an object in: the check's object context and the ids it plans.
	 *
	 * @param ExampleSetCheckRun $run The check.
	 *
	 * @return ExampleSetResolveScope The resolve scope.
	 */
	private function checkScope(ExampleSetCheckRun $run): ExampleSetResolveScope {
		return new ExampleSetResolveScope(context: $run->objectContext(), planned: $run->planned);
	}//end checkScope()

	/**
	 * Validate a resolved object and its files, and let it stand in for the objects declared after it.
	 *
	 * @param ExampleSetCheckRun       $run      The check; its refusals, planned objects and objects so far grow.
	 * @param ExampleSetResolvedObject $declared The declared object and its resolution.
	 *
	 * @return void
	 */
	private function planObject(ExampleSetCheckRun $run, ExampleSetResolvedObject $declared): void {
		$object = $declared->object;
		foreach ($this->plannedObjectRefusals(run: $run, declared: $declared) as $message) {
			$run->refusals[] = $this->objectWhere(run: $run, object: $object).': '.$message;
		}

		$name         = $run->fragment['app'].'/'.$object['key'];
		$standIn      = $this->standIn(name: $name, data: $declared->resolved['data']);
		$run->planned[] = ['register' => $object['register'], 'schema' => $object['schema'], 'row' => $standIn];
		$kept         = $this->kept(record: $run->record, name: $name)['row'];
		$run->objects[$object['key']] = ($kept ?? $standIn);
		$run->files[$object['key']]   = $this->plannedFileIds(run: $run, object: $object);
	}//end planObject()

	/**
	 * What the object store and the file writer would refuse in a declared object.
	 *
	 * @param ExampleSetCheckRun       $run      The check run.
	 * @param ExampleSetResolvedObject $declared The object and how it resolved.
	 *
	 * @return list<string>
	 */
	private function plannedObjectRefusals(ExampleSetCheckRun $run, ExampleSetResolvedObject $declared): array {
		$object = $declared->object;
		return array_merge(
			$this->objects->store->refusalsFor(
				table: new RegisterSchemaRef(register: $object['register'], schema: $object['schema']),
				check: new ObjectCheck(object: $declared->resolved['sent'], plannedUsers: $run->users)
			),
			$this->writers->files->refusals(dir: (string) $run->fragment['dir'], object: $object)
		);
	}//end plannedObjectRefusals()

	/**
	 * Where a check names a declared object: the fragment file, the key, the register and schema.
	 *
	 * @param ExampleSetCheckRun   $run    The check.
	 * @param array<string, mixed> $object The declared object.
	 *
	 * @return string
	 */
	private function objectWhere(ExampleSetCheckRun $run, array $object): string {
		return $run->fragment['file'].': object "'.$object['key'].'" ('.$object['register'].' '.$object['schema'].')';
	}//end objectWhere()

	/**
	 * Install a set: check, then write what the record lacks, then prove it.
	 *
	 * @param ExampleSetInstallInput $input The plan, the account ids the administrator lets the set use, one password
	 *                                      for every new account ('' makes one per account) and the install day (now
	 *                                      in the set's time zone when null).
	 *
	 * @return array<string, mixed> `refusals` (non-empty: none of the set's accounts or objects was written),
	 *                              `registers`, `users`, `groups`, `memberships` and `changes` (each name to
	 *                              `imported`, `created`, `adopted` or `kept`), `passwords` (uid to a password this
	 *                              run made), `types`, `dropped`, `missing`, `lost` and `ok`.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
	 */
	#[\Override]
	public function install(ExampleSetInstallInput $input): array {
		$today   = ($input->today ?? $this->today(timezone: (string) $input->plan['timezone']));
		$request = new ExampleSetInstallRequest(plan: $input->plan, adopt: $input->adopt, password: $input->password, today: $today);
		return $this->installRequested(request: $request);
	}//end install()

	/**
	 * Install a set as install() describes it, one run of a set at a time.
	 *
	 * @param ExampleSetInstallRequest $request The plan, the adopted account ids, the password and the install day.
	 *
	 * @return array<string, mixed> As install() returns it.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->runAs() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function installRequested(ExampleSetInstallRequest $request): array {
		$report = self::EMPTY_REPORT;
		$set    = (string) $request->plan['set'];
		if ($this->lock !== null && $this->lock->hold(set: $set) === false) {
			$report['refusals'] = [$this->lock->busy(set: $set)];
			return $report;
		}

		try {
			$report = $this->installAsImport(request: $request, report: $report);
		} finally {
			$this->lock?->release(set: $set);
		}

		$this->announce(plan: $request->plan, report: $report);

		return $report;
	}//end installRequested()

	/**
	 * Install a held set, every write of it recorded as the set's import.
	 *
	 * @param ExampleSetInstallRequest $request The install request, its set held.
	 * @param array<string, mixed>     $report  The empty report.
	 *
	 * @return array<string, mixed> The report.
	 */
	private function installAsImport(ExampleSetInstallRequest $request, array $report): array {
		// Before an adopted account's files are set up, or the set's files raise no file events.
		$this->writers->files->setUpOwnAccountFirst();
		// Every write of the run is the set's import, its run the set, so a history can leave the set's upkeep
		// out and the trail can find one load. A row the set declares with its own cause keeps that cause.
		return (new WriteCause())->runAs(
			frame: new CauseFrame(cause: WriteCause::IMPORT, run: 'example-set:'.(string) $request->plan['set']),
			operation: fn (): array => $this->installHeld(request: $request, report: $report)
		);
	}//end installAsImport()

	/**
	 * Tell the apps a set was written, once, after the whole install.
	 *
	 * The set's rows raise no lifecycle events (they are written as a system
	 * operation), so this is the one moment an app hears of them. A refused
	 * install wrote nothing and is not announced. A listener that fails never
	 * fails the install: the set is written either way.
	 *
	 * @param array<string, mixed> $plan   The set's plan.
	 * @param array<string, mixed> $report The finished report.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-hears-that-a-set-was-installed-req-exs-025
	 */
	private function announce(array $plan, array $report): void {
		if ($this->events === null || ($report['refusals'] ?? []) !== []) {
			return;
		}

		$apps = array_values(
			array_map(static fn (array $fragment): string => (string) ($fragment['app'] ?? ''), (array) ($plan['fragments'] ?? []))
		);

		try {
			$this->events->dispatchTyped(new ExampleSetInstalledEvent(set: (string) $plan['set'], apps: $apps, ok: (($report['ok'] ?? false) === true)));
		} catch (Throwable) {
			// The set is written; an app that could not catch up says so in its own log.
			return;
		}
	}//end announce()

	/**
	 * Install a set this run holds: check, then write what the record lacks, then prove it.
	 *
	 * @param ExampleSetInstallRequest $request The plan, the adopted account ids, the password and the install day.
	 * @param array<string, mixed>     $report  The empty report.
	 *
	 * @return array<string, mixed> The report, as install() returns it.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
	 */
	private function installHeld(ExampleSetInstallRequest $request, array $report): array {
		$plan                = $request->plan;
		$checked             = $this->checked(request: $request);
		$report['refusals']  = $checked['refusals'];
		$report['registers'] = $checked['registers'];
		if ($report['refusals'] !== []) {
			return $report;
		}

		$run = $this->startedRun(request: $request, report: $report);
		foreach ($plan['fragments'] as $fragment) {
			$this->installFragment(run: $run, fragment: $fragment);
		}

		return $this->proven(run: $run);
	}//end installHeld()

	/**
	 * A started install run: its record read, its people installed (not on a refresh) and its base context.
	 *
	 * @param ExampleSetInstallRequest $request The install request.
	 * @param array<string, mixed>     $report  The report so far, its check passed.
	 *
	 * @return ExampleSetInstallRun
	 */
	private function startedRun(ExampleSetInstallRequest $request, array $report): ExampleSetInstallRun {
		$plan        = $request->plan;
		$run         = new ExampleSetInstallRun(plan: $plan, record: $this->objects->record->read(set: (string) $plan['set']));
		$run->report = $report;
		// A refresh (`--refresh`, the daily refresh) rewrites the set's data only.
		// Accounts, groups, memberships and sub-admin rights are made on install;
		// re-making them here would hand back what an admin took away since.
		// What is gone is reported under `missing` (proven()).
		if ($run->refresh() === false) {
			$run->report = $this->withPeople(request: $request, run: $run, report: $report);
		}

		$run->base = $this->baseContext(request: $request, run: $run);
		return $run;
	}//end startedRun()

	/**
	 * The report with the set's accounts, groups, memberships and sub-admin rights installed.
	 *
	 * @param ExampleSetInstallRequest $request The install request.
	 * @param ExampleSetInstallRun     $run     The run, its record read.
	 * @param array<string, mixed>     $report  The report so far.
	 *
	 * @return array<string, mixed> The report.
	 */
	private function withPeople(ExampleSetInstallRequest $request, ExampleSetInstallRun $run, array $report): array {
		$terms    = new ExampleSetAccountTerms(set: $run->set(), adopt: $request->adopt, password: $request->password);
		$accounts = new ExampleSetAccountsInstall(plan: $run->plan, terms: $terms);
		return array_merge($report, $this->setup->people->install(install: $accounts, record: $run->record));
	}//end withPeople()

	/**
	 * The run's base context: ids by slug, the set's config values and the groups the set created.
	 *
	 * @param ExampleSetInstallRequest $request The install request.
	 * @param ExampleSetInstallRun     $run     The run, its record read.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function baseContext(ExampleSetInstallRequest $request, ExampleSetInstallRun $run): array {
		$base = $this->withIds(plan: $run->plan, base: $this->setup->prerequisites->context(plan: $run->plan, today: $request->today));
		// Only app config values may quote the run password (configContext()).
		$base['setValues'] = $request->setValues();
		// A grant goes only to a group this set created (ExampleSetGrants).
		$base['setGroups'] = $run->record['groups'];
		return $base;
	}//end baseContext()

	/**
	 * The context with the database id of every register and schema the set names by slug.
	 *
	 * Asked after the required registers are imported, so their ids are there
	 * in a check too. A slug the instance does not have gets no id, and its
	 * placeholder refuses the set.
	 *
	 * @param array<string, mixed> $plan The plan.
	 * @param array<string, mixed> $base The context so far.
	 *
	 * @return array<string, mixed> The context with `registers` (id by slug) and `schemas` (id by `register/schema`).
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-register-or-schema-is-named-by-slug-and-written-as-its-id-req-exs-021
	 */
	private function withIds(array $plan, array $base): array {
		$text              = (string) json_encode($plan['fragments'], (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		$base['registers'] = [];
		$base['schemas']   = [];
		preg_match_all('/\{\{\s*register:\s*([^{}\s]+)\s*\}\}/', $text, $registers);
		foreach (array_unique($registers[1]) as $slug) {
			$base['registers'][$slug] = $this->objects->store->registerId(register: $slug);
		}

		preg_match_all('/\{\{\s*schema:\s*([^{}\s\/]+)\/([^{}\s]+)\s*\}\}/', $text, $schemas, PREG_SET_ORDER);
		foreach ($schemas as $match) {
			$base['schemas'][$match[1].'/'.$match[2]] = $this->objects->store->schemaId(register: $match[1], schema: $match[2]);
		}

		return $base;
	}//end withIds()
	/**
	 * Check the changes of one fragment: each resolves, finds its object, and leaves it valid.
	 *
	 * The changed object is validated as it would be written, so a field kept
	 * as JSON text is validated as text, as when the object was created.
	 *
	 * @param ExampleSetCheckRun   $run     The check: the fragment, the account ids the set creates (valid for a
	 *                                      `user` format), and the counts of changes per register and schema.
	 * @param array<string, mixed> $context `cast`, `objects`, `today`, and `planned`: the objects the set
	 *                                      declares up to here, so a change may name an object an earlier
	 *                                      fragment of the same install writes.
	 *
	 * @return array<int, string> Refusals.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-field-a-schema-keeps-as-json-text-is-sent-as-text-req-exs-012
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	private function checkChanges(ExampleSetCheckRun $run, array $context): array {
		$refusals = [];
		foreach ($run->fragment['changes'] as $change) {
			$change   = $this->withObjectJsonFields(change: $change, fragment: $run->fragment);
			$resolved = $this->resolvedChange(change: $change, scope: new ExampleSetResolveScope(context: $context, planned: $run->planned));
			$refusals = array_merge(
				$refusals,
				$this->checkChange(run: $run, change: new ExampleSetResolvedObject(object: $change, resolved: $resolved))
			);
		}

		return $refusals;
	}//end checkChanges()

	/**
	 * Count one resolved change and return why it would be refused; an optional change whose object
	 * is not there (its app is not installed) is left out instead.
	 *
	 * @param ExampleSetCheckRun       $run    The check run.
	 * @param ExampleSetResolvedObject $change The change and how it resolved.
	 *
	 * @return list<string> The refusals.
	 */
	private function checkChange(ExampleSetCheckRun $run, ExampleSetResolvedObject $change): array {
		$declared = $change->object;
		$type     = $declared['register'].' '.$declared['schema'];
		$run->checkedChanges[$type] = (($run->checkedChanges[$type] ?? 0) + 1);
		$where    = $run->fragment['file'].': change "'.$declared['key'].'" ('.$type.')';
		if (($change->resolved['skippable'] ?? false) === true) {
			$run->skipped[] = $where.': '.$change->resolved['refusal'];
			return [];
		}

		$messages = [$change->resolved['refusal']];
		if ($change->resolved['refusal'] === '') {
			$messages = $this->changedObjectRefusals(run: $run, change: $change);
		}

		return array_map(static fn (string $message): string => $where.': '.$message, $messages);
	}//end checkChange()

	/**
	 * What the object store would refuse in the object a change leaves behind.
	 *
	 * @param ExampleSetCheckRun       $run    The check run (for the planned users).
	 * @param ExampleSetResolvedObject $change The change and its merged object.
	 *
	 * @return list<string> The store's refusals.
	 */
	private function changedObjectRefusals(ExampleSetCheckRun $run, ExampleSetResolvedObject $change): array {
		$merged = $change->resolved['merged'];
		unset($merged['@self'], $merged['id']);
		return $this->objects->store->refusalsFor(
			table: new RegisterSchemaRef(register: $change->object['register'], schema: $change->object['schema']),
			check: new ObjectCheck(object: $merged, plannedUsers: $run->users)
		);
	}//end changedObjectRefusals()

	/**
	 * Write the objects and changes of one fragment that the record does not hold.
	 *
	 * @param ExampleSetInstallRun $run      The install; its report, record and what it sent grow.
	 * @param array<string, mixed> $fragment The fragment.
	 *
	 * @return void
	 */
	private function installFragment(ExampleSetInstallRun $run, array $fragment): void {
		$run->fragment = $fragment;
		$run->objects  = [];
		$run->files    = [];
		foreach ($fragment['objects'] as $object) {
			$this->installObject(run: $run, object: $object);
		}

		$run->context = (['objects' => $run->objects, 'files' => $run->files] + $run->base);
		// A refresh updates the flows too, so it is known before they are written.
		$run->context['refresh'] = $run->refresh();
		$this->installFragmentRows(run: $run);
	}//end installFragment()

	/**
	 * Write one declared object the record does not hold, or keep (and refresh) the one it holds.
	 *
	 * @param ExampleSetInstallRun $run    The install; its report, record and objects so far grow.
	 * @param array<string, mixed> $object The declared object.
	 *
	 * @return void
	 */
	private function installObject(ExampleSetInstallRun $run, array $object): void {
		$name = $run->fragment['app'].'/'.$object['key'];
		$this->countDeclared(run: $run, type: $object['register'].' '.$object['schema']);

		$held = $this->kept(record: $run->record, name: $name);
		if ($held['error'] !== '') {
			// A read that failed proves nothing about the object: writing it again would leave two copies and
			// forget the original, so nothing is written and the recorded id stays.
			$run->report['dropped'][] = $this->installWhere(run: $run, object: $object).': the object the record holds could not be read ('.$held['error'].')';
			$run->objects[$object['key']] = ['id' => (string) $run->record['objects'][$name]['id']];
			return;
		}

		if ($held['row'] !== null) {
			$this->keepObject(run: $run, held: new ExampleSetKeptObject(object: $object, row: $held['row'], context: []));
			return;
		}

		$this->createObject(run: $run, object: $object);
	}//end installObject()

	/**
	 * Count one more declared object of a type in the install report, opening the type's counters on first sight.
	 *
	 * @param ExampleSetInstallRun $run  The install; its report's `types` grows.
	 * @param string               $type The object's `register schema`.
	 *
	 * @return void
	 */
	private function countDeclared(ExampleSetInstallRun $run, string $type): void {
		$run->report['types'][$type] ??= ['declared' => 0, 'created' => 0, 'kept' => 0, 'arrived' => 0];
		$run->report['types'][$type]['declared']++;
	}//end countDeclared()

	/**
	 * Where an install message about a declared object points: its fragment file and object key.
	 *
	 * @param ExampleSetInstallRun $run    The install; its current fragment.
	 * @param array<string, mixed> $object The declared object.
	 *
	 * @return string The message prefix.
	 */
	private function installWhere(ExampleSetInstallRun $run, array $object): string {
		return $run->fragment['file'].': object "'.$object['key'].'"';
	}//end installWhere()

	/**
	 * Keep an object an earlier run wrote: attach the files declared after it, then refresh its references or, on
	 * `--refresh`, rewrite it.
	 *
	 * @param ExampleSetInstallRun $run  The install; its report, record and objects so far grow.
	 * @param ExampleSetKeptObject $held The declared object and the object as stored.
	 *
	 * @return void
	 */
	private function keepObject(ExampleSetInstallRun $run, ExampleSetKeptObject $held): void {
		$object = $held->object;
		$name   = $run->fragment['app'].'/'.$object['key'];
		$run->report['types'][$object['register'].' '.$object['schema']]['kept']++;
		if (isset($run->record['files'][$name]) === false) {
			$this->attachFiles(run: $run, object: $object);
		}

		$run->files[$object['key']] = $this->heldFileIds(record: $run->record, name: $name);
		$held = new ExampleSetKeptObject(object: $object, row: $held->row, context: $run->objectContext());
		$run->objects[$object['key']] = $this->refreshedOrRewritten(run: $run, held: $held);
		$this->followRewrite(run: $run, name: $name);
	}//end keepObject()

	/**
	 * Follow a kept object the run rewrote in the record, and save the record when it changed.
	 *
	 * @param ExampleSetInstallRun $run  The install run.
	 * @param string               $name The object's record name.
	 *
	 * @return void
	 */
	private function followRewrite(ExampleSetInstallRun $run, string $name): void {
		if (isset($run->written[$name]) === false) {
			return;
		}

		$rewritten = new RewrittenObject(name: $name, data: $run->written[$name]);
		if ($this->writers->rewriter->follow(record: $run->record, object: $rewritten) === true) {
			$this->objects->record->write(set: $run->set(), record: $run->record);
		}
	}//end followRewrite()

	/**
	 * A kept object after this run: with its references refreshed, or rewritten on `--refresh`.
	 *
	 * @param ExampleSetInstallRun $run  The install; its report and what it sent grow.
	 * @param ExampleSetKeptObject $held The declared object, the object as stored and the context its placeholders draw on.
	 *
	 * @return array<string, mixed> The object as stored now.
	 */
	private function refreshedOrRewritten(ExampleSetInstallRun $run, ExampleSetKeptObject $held): array {
		if ($run->refresh() === false) {
			return $this->refreshReferences(run: $run, held: $held);
		}

		return $this->writers->rewriter->rewrite(
			rewrite: new KeptObjectRewrite(
				kept: ['store' => $this->objects->store, 'fragment' => $run->fragment, 'object' => $held->object, 'row' => $held->row],
				resolved: $this->resolve(object: $held->object, scope: new ExampleSetResolveScope(context: $held->context))
			),
			tally: new RewriteTally(report: $run->report, written: $run->written)
		);
	}//end refreshedOrRewritten()

	/**
	 * Write a declared object the record does not hold, and record it.
	 *
	 * @param ExampleSetInstallRun $run    The install; its report, record, what it sent and objects so far grow.
	 * @param array<string, mixed> $object The declared object.
	 *
	 * @return void
	 */
	private function createObject(ExampleSetInstallRun $run, array $object): void {
		$resolved = $this->resolvedOrSkipped(run: $run, object: $object);
		if ($resolved === null) {
			return;
		}

		$created = new ExampleSetResolvedObject(object: $object, resolved: $resolved);
		$made    = $this->writeObject(run: $run, declared: $created);
		if ($made['id'] === '') {
			$run->report['dropped'][] = $run->fragment['file'].': object "'.$object['key'].'": '.$made['error'];
			return;
		}

		$this->rememberObject(run: $run, object: array_merge($object, ['id' => $made['id']]));
		$this->recordCreated(run: $run, created: $created);
	}//end createObject()

	/**
	 * How a declared object resolves, or null when it may be skipped, in which
	 * case the report names it as skipped and why.
	 *
	 * @param ExampleSetInstallRun $run    The install; its report grows on a skip.
	 * @param array<string, mixed> $object The declared object.
	 *
	 * @return array<string, mixed>|null
	 */
	private function resolvedOrSkipped(ExampleSetInstallRun $run, array $object): ?array {
		$resolved = $this->resolve(object: $object, scope: new ExampleSetResolveScope(context: $run->objectContext()));
		if (($resolved['skippable'] ?? false) === true) {
			$run->report['skipped'][] = $run->fragment['file'].': object "'.$object['key'].'": '.$resolved['refusal'];
			return null;
		}

		return $resolved;
	}//end resolvedOrSkipped()

	/**
	 * Note a written object in the set's record, under its fragment's app and its key.
	 *
	 * @param ExampleSetInstallRun $run    The install; its record grows.
	 * @param array<string, mixed> $object The declared object with the `id` it was written as.
	 *
	 * @return void
	 */
	private function rememberObject(ExampleSetInstallRun $run, array $object): void {
		$name = $run->fragment['app'].'/'.$object['key'];
		$run->record['objects'][$name] = ['register' => $object['register'], 'schema' => $object['schema'], 'id' => $object['id']];
	}//end rememberObject()

	/**
	 * Create a resolved object as the set's organisation; a refused one is not written.
	 *
	 * @param ExampleSetInstallRun     $run      The install run.
	 * @param ExampleSetResolvedObject $declared The object and how it resolved.
	 *
	 * @return array{id: string, error: string} The created id, or '' and why not.
	 */
	private function writeObject(ExampleSetInstallRun $run, ExampleSetResolvedObject $declared): array {
		if ($declared->resolved['refusal'] !== '') {
			return ['id' => '', 'error' => $declared->resolved['refusal']];
		}

		return $this->forSetOrganisation(run: $run, write: fn (): array => $this->storeCreated(declared: $declared));
	}//end writeObject()

	/**
	 * Create a resolved object in the store, as what it resolved to send and
	 * the owner it resolved to.
	 *
	 * @param ExampleSetResolvedObject $declared The object and how it resolved.
	 *
	 * @return array{id: string, error: string} The created id, or '' and why not.
	 */
	private function storeCreated(ExampleSetResolvedObject $declared): array {
		return $this->objects->store->create(
			table: new RegisterSchemaRef(register: $declared->object['register'], schema: $declared->object['schema']),
			data: $declared->resolved['sent'],
			owner: $declared->resolved['owner']
		);
	}//end storeCreated()

	/**
	 * The organisation a set's objects belong to: the one whose slug is the set's id (Gemeente Zuiddrecht for the
	 * set `zuiddrecht`), or '' when the instance has none, so the object keeps the default organisation as before.
	 *
	 * @param ExampleSetInstallRun $run The install.
	 *
	 * @return string The organisation's uuid, or ''.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-sets-objects-belong-to-the-organisation-named-after-the-set
	 */
	private function setOrganisation(ExampleSetInstallRun $run): string {
		return (string) ($run->base['organisations'][$run->set()] ?? '');
	}//end setOrganisation()

	/**
	 * Run a write acting for the set's organisation, so OpenRegister stamps that organisation on the new row; without
	 * one the write runs as before.
	 *
	 * @param ExampleSetInstallRun                     $run   The install.
	 * @param callable(): array{id: string, error: string} $write The write.
	 *
	 * @return array{id: string, error: string} What the write answered.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-sets-objects-belong-to-the-organisation-named-after-the-set
	 */
	private function forSetOrganisation(ExampleSetInstallRun $run, callable $write): array {
		$organisation = $this->setOrganisation(run: $run);
		if ($organisation === '') {
			return $write();
		}

		return (new OrganisationContext())->run($organisation, $write);
	}//end forSetOrganisation()

	/**
	 * Record a just-written object: the references it was written with, what was sent, its files, and the row as
	 * stored (a later object may quote a field the register made itself, such as a case number).
	 *
	 * @param ExampleSetInstallRun     $run     The install; the record holds the object's id.
	 * @param ExampleSetResolvedObject $created The declared object and its resolution.
	 *
	 * @return void
	 */
	private function recordCreated(ExampleSetInstallRun $run, ExampleSetResolvedObject $created): void {
		$object = $created->object;
		$name   = $run->fragment['app'].'/'.$object['key'];
		$run->report['types'][$object['register'].' '.$object['schema']]['created']++;
		$data   = $created->resolved['data'];
		$refs   = array_intersect_key($data, array_flip($this->referenceFields(object: $object)));
		if ($refs !== []) {
			$run->record['objects'][$name]['refs'] = $refs;
		}

		$this->written(run: $run);
		$run->written[$name] = $data;
		$this->attachFiles(run: $run, object: $object);
		$run->files[$object['key']] = $this->heldFileIds(record: $run->record, name: $name);
		$run->objects[$object['key']] = $this->createdRow(run: $run, object: $object);
	}//end recordCreated()

	/**
	 * The stored row of an object the run just created, or only its id when it cannot be read back.
	 *
	 * @param ExampleSetInstallRun $run    The install run, which recorded the object.
	 * @param array<string, mixed> $object The declared object.
	 *
	 * @return array<string, mixed>
	 */
	private function createdRow(ExampleSetInstallRun $run, array $object): array {
		$id  = (string) $run->record['objects'][$run->fragment['app'].'/'.$object['key']]['id'];
		$ref = new ObjectRef(register: $object['register'], schema: $object['schema'], id: $id);
		return ($this->objects->store->row(ref: $ref) ?? ['id' => $id]);
	}//end createdRow()

	/**
	 * Write the record as the run holds it now.
	 *
	 * @param ExampleSetInstallRun $run The install.
	 *
	 * @return void
	 */
	private function written(ExampleSetInstallRun $run): void {
		$this->objects->record->write(set: $run->set(), record: $run->record);
	}//end written()

	/**
	 * Write the rows of one fragment after its objects: the engine rows a change may quote, the changes, the app
	 * config, the other engine rows, and the user preferences (after the views, which a preference may quote).
	 *
	 * @param ExampleSetInstallRun $run The install; its context holds the fragment's objects.
	 *
	 * @return void
	 */
	private function installFragmentRows(ExampleSetInstallRun $run): void {
		$fragment = $run->fragment;
		// Before the changes, so a change can quote a flow or an access link (`{{flow:key.uuid}}`, `{{accessLink:key.url}}`).
		$this->installEngineRowsBeforeChanges(run: $run);

		$run->context['flows']       = $this->objects->values->flowsOf(fragment: $fragment, record: $run->record);
		$run->context['accessLinks'] = ($this->writers->engineRows?->accessLinksOf(fragment: $fragment, record: $run->record) ?? []);
		$this->installChanges(run: $run);
		$this->installAppConfig(run: $run);
		$this->installEngineRows(run: $run);

		// After the views, so a preference can quote one (`{{view:key.uuid}}`).
		$run->context['views'] = $this->objects->values->viewsOf(fragment: $fragment, record: $run->record);
		$this->installUserPreferences(run: $run);
	}//end installFragmentRows()

	/**
	 * Install the engine rows a change may quote (flows, access links), before the changes.
	 *
	 * @param ExampleSetInstallRun $run The install run.
	 *
	 * @return void
	 */
	private function installEngineRowsBeforeChanges(ExampleSetInstallRun $run): void {
		$write  = new ExampleSetFragmentWrite(fragment: $run->fragment, context: $run->context, values: $this->objects->values);
		$ledger = new RecordLedger(report: $run->report, record: $run->record);
		if ($this->writers->engineRows?->installBeforeChanges(write: $write, ledger: $ledger) === true) {
			$this->written(run: $run);
		}
	}//end installEngineRowsBeforeChanges()

	/**
	 * Install the remaining engine rows, after the changes and the app config.
	 *
	 * @param ExampleSetInstallRun $run The install run.
	 *
	 * @return void
	 */
	private function installEngineRows(ExampleSetInstallRun $run): void {
		$write  = new ExampleSetFragmentWrite(fragment: $run->fragment, context: $run->context, values: $this->objects->values);
		$ledger = new RecordLedger(report: $run->report, record: $run->record);
		if ($this->writers->engineRows?->install(write: $write, ledger: $ledger) === true) {
			$this->written(run: $run);
		}
	}//end installEngineRows()

	/**
	 * Point a kept object at the objects its declaration references now.
	 *
	 * An object from an earlier run is kept, but an object it references may
	 * have been removed and written again with a new id since (a partial
	 * remove). Every top-level field whose declared value holds an
	 * `{{object:}}` or `{{lookup:}}` placeholder is resolved again; a field
	 * that differs from what is stored is written, recorded as the change
	 * `<app>/<key>#references`, so the proof checks it and remove stays exact.
	 * The first recorded old value of a field is kept over later refreshes.
	 *
	 * @param ExampleSetInstallRun $run  The install; the report gains the outcome under `changes`, the record the refresh.
	 * @param ExampleSetKeptObject $held The declared object, the object as stored and the context its placeholders draw on.
	 *
	 * @return array<string, mixed> The object as stored after the refresh.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-kept-object-follows-the-objects-it-references-req-exs-023
	 */
	private function refreshReferences(ExampleSetInstallRun $run, ExampleSetKeptObject $held): array {
		$object = $held->object;
		if ($this->referenceFields(object: $object) === []) {
			return $held->row;
		}

		$entry = $this->refreshedEntry(run: $run, held: $held);
		if ($entry === null) {
			return $held->row;
		}

		$name = $run->fragment['app'].'/'.$object['key'].'#references';
		$this->recordReferences(run: $run, refreshed: new ExampleSetRecordedObject(name: $name, entry: $entry));

		$ref = new ObjectRef(register: $object['register'], schema: $object['schema'], id: (string) $entry['id']);

		return ($this->objects->store->row(ref: $ref) ?? $held->row);
	}//end refreshReferences()

	/**
	 * Refresh a kept object's references and report the outcome: the fields left as somebody changed them, and a
	 * failed refresh as dropped and `failed` under `changes`.
	 *
	 * @param ExampleSetInstallRun $run  The install; the report gains what is left and what failed.
	 * @param ExampleSetKeptObject $held The declared object, the object as stored and the context its placeholders draw on.
	 *
	 * @return array<string, mixed>|null The change entry the refresh made, or null when it made none or failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-kept-object-follows-the-objects-it-references-req-exs-023
	 */
	private function refreshedEntry(ExampleSetInstallRun $run, ExampleSetKeptObject $held): ?array {
		$where = $this->installWhere(run: $run, object: $held->object);
		$made  = $this->refreshedReferences(run: $run, held: $held);
		foreach (($made['left'] ?? []) as $field) {
			$run->report['left'][] = $where.': field "'.$field.'" was changed after the install and is left as it is';
		}

		if ($made['error'] === '') {
			return $made['entry'];
		}

		$run->report['dropped'][] = $where.': its references cannot be refreshed: '.$made['error'];
		$run->report['changes'][$run->fragment['app'].'/'.$held->object['key'].'#references'] = 'failed';
		return null;
	}//end refreshedEntry()

	/**
	 * Resolve a kept object's reference fields again and write the ones that differ; the fields somebody changed
	 * since the install are left, and named under `left` in the result.
	 *
	 * @param ExampleSetInstallRun $run  The install; its fragment and record.
	 * @param ExampleSetKeptObject $held The declared object, the object as stored and the context its placeholders draw on.
	 *
	 * @return array{entry: array<string, mixed>|null, error: string, left?: array<int, string>} The change entry the
	 *         refresh made and the fields it left, or why it failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-kept-object-follows-the-objects-it-references-req-exs-023
	 */
	private function refreshedReferences(ExampleSetInstallRun $run, ExampleSetKeptObject $held): array {
		$object   = $held->object;
		$resolved = $this->resolve(object: $object, scope: new ExampleSetResolveScope(context: $held->context));
		if ($resolved['refusal'] !== '') {
			return ['entry' => null, 'error' => $resolved['refusal']];
		}

		return $this->writers->changes->refresh(
			object: $object,
			row: $held->row,
			values: array_intersect_key($resolved['data'], array_flip($this->referenceFields(object: $object))),
			written: $this->writers->changes->writtenReferences(record: $run->record, key: $run->fragment['app'].'/'.$object['key'])
		);
	}//end refreshedReferences()

	/**
	 * Record a references refresh, merged per field with the one an earlier run recorded.
	 *
	 * A field refreshed in an earlier run and not in this one keeps its entry (its newest `new` is what the install
	 * last wrote, so a later run does not read it as edited by somebody), and a field refreshed again keeps the old
	 * value it was first replaced from.
	 *
	 * @param ExampleSetInstallRun     $run       The install; its record and report gain the refresh.
	 * @param ExampleSetRecordedObject $refreshed The change's record key and the entry this run made.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-kept-object-follows-the-objects-it-references-req-exs-023
	 */
	private function recordReferences(ExampleSetInstallRun $run, ExampleSetRecordedObject $refreshed): void {
		$name         = $refreshed->name;
		$entry        = $refreshed->entry;
		$entry['set'] = self::mergedSets(earlier: (array) ($run->record['changes'][$name]['set'] ?? []), sets: $entry['set']);
		$run->record['changes'][$name] = $entry;
		$run->report['changes'][$name] = 'refreshed';
		$this->written(run: $run);
	}//end recordReferences()

	/**
	 * The recorded sets of a refreshed change: each path once, a refreshed path keeping what it had before the install.
	 *
	 * @param array<int, array<string, mixed>> $earlier The sets recorded before.
	 * @param array<int, array<string, mixed>> $sets    The sets of the refresh.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function mergedSets(array $earlier, array $sets): array {
		$merged = [];
		foreach ($earlier as $set) {
			$merged[(string) $set['path']] = $set;
		}

		foreach ($sets as $set) {
			$before = ($merged[(string) $set['path']] ?? null);
			if ($before !== null) {
				$set = array_merge($set, ['had' => $before['had'], 'old' => $before['old'], 'from' => $before['from']]);
			}

			$merged[(string) $set['path']] = $set;
		}

		return array_values($merged);
	}//end mergedSets()

	/**
	 * The top-level fields of an object whose declared value references another object.
	 *
	 * @param array<string, mixed> $object The declared object.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-kept-object-follows-the-objects-it-references-req-exs-023
	 */
	private function referenceFields(array $object): array {
		$fields = [];
		foreach ((array) ($object['data'] ?? []) as $field => $value) {
			$text = (string) json_encode($value, (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
			if (str_contains((string) $field, '.') === false && preg_match('/\{\{\s*(object|lookup):/', $text) === 1) {
				$fields[] = (string) $field;
			}
		}

		return $fields;
	}//end referenceFields()
	/**
	 * Make the changes of one fragment that the record does not hold, and let go of the held ones it no longer
	 * declares.
	 *
	 * @param ExampleSetInstallRun $run The install: the fragment and the context (`cast`, `objects`, `today`); its
	 *                                  report and record grow, and the record is kept after every change.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-field-a-schema-keeps-as-json-text-is-sent-as-text-req-exs-012
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-record-lets-go-of-a-held-entry-the-set-no-longer-declares
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExampleSetRecord::letGoUndeclared() is a pure function of its arguments, shared by every part.
	 */
	private function installChanges(ExampleSetInstallRun $run): void {
		foreach ($run->fragment['changes'] as $change) {
			$this->installChange(run: $run, change: $change);
		}

		$declaring = new FragmentPart(fragment: $run->fragment, part: self::changesPart());
		if (ExampleSetRecord::letGoUndeclared(declaring: $declaring, ledger: new RecordLedger(report: $run->report, record: $run->record)) === true) {
			$this->written(run: $run);
		}
	}//end installChanges()

	/**
	 * Make one declared change the record does not hold, or follow the one it holds.
	 *
	 * @param ExampleSetInstallRun $run    The install; its report and record grow.
	 * @param array<string, mixed> $change The declared change.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-field-a-schema-keeps-as-json-text-is-sent-as-text-req-exs-012
	 */
	private function installChange(ExampleSetInstallRun $run, array $change): void {
		$change = $this->withObjectJsonFields(change: $change, fragment: $run->fragment);
		$name   = $run->fragment['app'].'/'.$change['key'];
		$run->report['changes'][$name] = 'kept';
		if (isset($run->record['changes'][$name]) === true) {
			$context = $this->withLookups(object: $change, scope: new ExampleSetResolveScope(context: $run->context))['context'];
			$made    = $this->writers->changes->follow(change: $change, entry: $run->record['changes'][$name], context: $context, refresh: $run->refresh());
			$this->hold(run: $run, followed: new ExampleSetFollowedEntry(part: 'changes', name: $name, made: $made));
			return;
		}

		$this->applyChange(run: $run, change: $change);
	}//end installChange()

	/**
	 * Resolve a change with its lookups found first, so its `where`, `set` and `append` may quote `{{lookup:<name>}}`.
	 *
	 * A lookup that finds nothing refuses the change; when the change is marked `optional: true` and no row
	 * matched, the refusal is skippable, as for an optional object.
	 *
	 * @param array<string, mixed>   $change The declared change.
	 * @param ExampleSetResolveScope $scope  The context and the objects a check declared earlier.
	 *
	 * @return array<string, mixed> What ExampleSetChanges::resolve() answers.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
	 */
	private function resolvedChange(array $change, ExampleSetResolveScope $scope): array {
		$lookups = $this->withLookups(object: $change, scope: $scope);
		if ($lookups['refused'] !== null) {
			$refused = ['refusal' => $lookups['refused']['refusal'], 'row' => [], 'merged' => [], 'set' => [], 'append' => []];
			if ($lookups['refused']['skippable'] === true) {
				$refused['skippable'] = true;
			}

			return $refused;
		}

		return $this->writers->changes->resolve(change: $change, context: $lookups['context']);
	}//end resolvedChange()

	/**
	 * Resolve and apply a change the record does not hold yet; an optional change whose object is
	 * not there is skipped, a refused or failed one dropped.
	 *
	 * @param ExampleSetInstallRun $run    The install run.
	 * @param array<string, mixed> $change The change, with its object JSON fields.
	 *
	 * @return void
	 */
	private function applyChange(ExampleSetInstallRun $run, array $change): void {
		$name     = $run->fragment['app'].'/'.$change['key'];
		$resolved = $this->resolvedChange(change: $change, scope: new ExampleSetResolveScope(context: $run->context));
		if (($resolved['skippable'] ?? false) === true) {
			unset($run->report['changes'][$name]);
			$run->report['skipped'][] = $run->fragment['file'].': change "'.$change['key'].'": '.$resolved['refusal'];
			return;
		}

		$made = $this->appliedChange(change: $change, resolved: $resolved);
		if ($this->recordMade(run: $run, made: new ExampleSetMadeEntry(part: 'changes', name: $name, made: $made)) === false) {
			$run->report['dropped'][] = $run->fragment['file'].': change "'.$change['key'].'": '.$made['error'];
		}
	}//end applyChange()

	/**
	 * Apply a resolved change; a refused one is not applied.
	 *
	 * @param array<string, mixed> $change   The change.
	 * @param array<string, mixed> $resolved How it resolved.
	 *
	 * @return array{error: string, entry: mixed} The applied entry, or null and why not.
	 */
	private function appliedChange(array $change, array $resolved): array {
		if ($resolved['refusal'] !== '') {
			return ['error' => $resolved['refusal'], 'entry' => null];
		}

		return $this->writers->changes->apply(change: $change, resolved: $resolved);
	}//end appliedChange()

	/**
	 * Keep a held entry the declaration still names, as the record's hold() follows it.
	 *
	 * @param ExampleSetInstallRun    $run      The install; its report and record follow the entry.
	 * @param ExampleSetFollowedEntry $followed The record part, the entry's name and what following it made.
	 *
	 * @return void
	 */
	private function hold(ExampleSetInstallRun $run, ExampleSetFollowedEntry $followed): void {
		if ($this->objects->record->hold(followed: $followed, ledger: new RecordLedger(report: $run->report, record: $run->record)) === true) {
			$this->objects->record->write(set: $run->set(), record: $run->record);
		}
	}//end hold()

	/**
	 * Record what writing one entry made: `failed` (false; the caller names why under `dropped`), or `created` and
	 * the entry kept in the record. A write that made no entry leaves it `kept`.
	 *
	 * @param ExampleSetInstallRun $run  The install; its report and record grow.
	 * @param ExampleSetMadeEntry  $made The record part, the entry's name and what the write made (`error`, `entry`).
	 *
	 * @return bool
	 */
	private function recordMade(ExampleSetInstallRun $run, ExampleSetMadeEntry $made): bool {
		if ($made->made['error'] !== '') {
			$run->report[$made->part][$made->name] = 'failed';
			return false;
		}

		if ($made->made['entry'] !== null) {
			$run->record[$made->part][$made->name] = $made->made['entry'];
			$run->report[$made->part][$made->name] = 'created';
			$this->written(run: $run);
		}

		return true;
	}//end recordMade()

	/**
	 * A change on an object of the same fragment, with that object's `jsonFields` added to its own.
	 *
	 * The object was sent with those fields as JSON text, so the change reads,
	 * validates and writes them the same way.
	 *
	 * @param array<string, mixed> $change   The declared change.
	 * @param array<string, mixed> $fragment The fragment.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-field-a-schema-keeps-as-json-text-is-sent-as-text-req-exs-012
	 */
	private function withObjectJsonFields(array $change, array $fragment): array {
		if (is_string($change['object'] ?? null) === false) {
			return $change;
		}

		foreach ($fragment['objects'] as $object) {
			if (($object['key'] ?? null) === $change['object']) {
				$change['jsonFields'] = array_values(
					array_unique(array_merge((array) ($change['jsonFields'] ?? []), (array) ($object['jsonFields'] ?? [])))
				);
				break;
			}
		}

		return $change;
	}//end withObjectJsonFields()
	/**
	 * Resolve an object's lookups and fill its data.
	 *
	 * A field named in `jsonFields` is sent as JSON text, for a schema that
	 * keeps it as text; `data` keeps the list, which is what a read hands back.
	 *
	 * @param array<string, mixed>   $object The declared object.
	 * @param ExampleSetResolveScope $scope  The context (`cast`, `objects`, `today`) and the objects a check declared
	 *                                       earlier, for lookups.
	 *
	 * An object marked `optional: true` whose lookup finds nothing, because the
	 * app that holds the row is not installed or the row is not there, comes
	 * back `skippable`: the caller leaves it out with a note instead of
	 * refusing the set. So does an optional object whose own register and
	 * schema this instance does not have (the app that holds them is not
	 * installed). Every other refusal stands, optional or not.
	 *
	 * @return array{data: array<string, mixed>, sent: array<string, mixed>, refusal: string, owner?: string|null, skippable?: bool}
	 *         The filled data, what to send and the declared owner, or why it cannot be filled.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	private function resolve(array $object, ExampleSetResolveScope $scope): array {
		$unoffered = $this->unofferedRefusal(object: $object);
		if ($unoffered !== null) {
			return $unoffered;
		}

		$lookups = $this->withLookups(object: $object, scope: $scope);
		if ($lookups['refused'] !== null) {
			return $lookups['refused'];
		}

		return $this->filled(object: $object, context: $lookups['context']);
	}//end resolve()

	/**
	 * The skippable refusal of an optional object whose register and schema this instance does not offer.
	 *
	 * @param array<string, mixed> $object The declared object.
	 *
	 * @return array{data: array, sent: array, refusal: string, skippable: true}|null Null when the object can be resolved.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	private function unofferedRefusal(array $object): ?array {
		if (($object['optional'] ?? false) !== true
			|| $this->objects->store->offers(register: (string) $object['register'], schema: (string) $object['schema']) !== false
		) {
			return null;
		}

		return [
			'data'      => [],
			'sent'      => [],
			'refusal'   => 'this instance has no schema "'.$object['schema'].'" in a register "'.$object['register'].'"',
			'skippable' => true,
		];
	}//end unofferedRefusal()

	/**
	 * The context with every lookup of the object found, or the refusal of the first lookup that finds no one row.
	 *
	 * @param array<string, mixed>   $object The declared object.
	 * @param ExampleSetResolveScope $scope  The context and the objects a check declared earlier.
	 *
	 * @return array{context: array<string, mixed>, refused: array<string, mixed>|null} The context, or why not.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	private function withLookups(array $object, ExampleSetResolveScope $scope): array {
		$context = $scope->context;
		$context['lookups'] = [];
		foreach ((array) ($object['lookups'] ?? []) as $name => $lookup) {
			$lookup = (array) $lookup;
			$lookup['register'] ??= (string) $object['register'];
			$found  = $this->lookedUp(scope: new ExampleSetResolveScope(context: $context, planned: $scope->planned), lookup: $lookup);
			if ($found['id'] === '') {
				$refused = self::lookupRefused(object: $object, found: $found + ['name' => (string) $name]);
				return ['context' => $context, 'refused' => $refused];
			}

			$context['lookups'][(string) $name] = $found['id'];
		}

		return ['context' => $context, 'refused' => null];
	}//end withLookups()

	/**
	 * The resolution of an object whose lookup found nothing: refused, or skippable when the object is optional and the row is missing.
	 *
	 * @param array<string, mixed>                                           $object The declared object.
	 * @param array{name: string, reason: string, missing: bool, id: string} $found  The failed lookup, with its name.
	 *
	 * @return array<string, mixed>
	 */
	private static function lookupRefused(array $object, array $found): array {
		return [
			'data'      => [],
			'sent'      => [],
			'refusal'   => 'lookup "'.$found['name'].'" found '.$found['reason'],
			'skippable' => (($object['optional'] ?? false) === true && $found['missing'] === true),
		];
	}//end lookupRefused()

	/**
	 * Fill an object's data from a context whose lookups are found, with what to send and the declared owner.
	 *
	 * @param array<string, mixed> $object  The declared object.
	 * @param array<string, mixed> $context The context, with `lookups`.
	 *
	 * @return array{data: array<string, mixed>, sent: array<string, mixed>, refusal: string, owner?: string|null}
	 *         The filled data, or why it cannot be filled.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	private function filled(array $object, array $context): array {
		$gaps = [];
		$data = $this->objects->values->fillObject(object: $object, scope: new ExampleSetFillScope(context: $context, gaps: $gaps));
		if ($gaps !== []) {
			return ['data' => [], 'sent' => [], 'refusal' => 'cannot resolve '.implode(', ', array_unique($gaps))];
		}

		$owner = $this->objects->values->ownerOf(object: $object, context: $context);
		$sent  = $this->writers->changes->asSent(row: $data, fields: (array) ($object['jsonFields'] ?? []));

		return ['data' => $data, 'sent' => $sent, 'refusal' => $owner['refusal'], 'owner' => $owner['owner']];
	}//end filled()

	/**
	 * The id of the one row a lookup by business key describes.
	 *
	 * The match is checked as well: a register that does not filter on a
	 * property hands over every row, and the first of those is not the one
	 * that was asked for. Two rows that match (two organisations may share a
	 * business key) refuse the lookup, naming the count.
	 *
	 * @param ExampleSetResolveScope $scope  The cast, the lookups found so far and the day; the objects a check
	 *                                       declared earlier.
	 * @param array<string, mixed>   $lookup `register` (the object's own unless it names another), `schema` and `where`.
	 *
	 * @return array{id: string, reason: string, missing: bool} `missing` is true only when nothing matched.
	 */
	private function lookedUp(ExampleSetResolveScope $scope, array $lookup): array {
		[$where, $gaps] = $this->filledWhere(scope: $scope, lookup: $lookup);
		$schema = (string) ($lookup['schema'] ?? '');
		$from   = (string) $lookup['register'];
		if ($gaps !== []) {
			return ['id' => '', 'reason' => 'an unresolvable '.implode(', ', array_unique($gaps)), 'missing' => false];
		}

		if ($where === [] || $schema === '') {
			return ['id' => '', 'reason' => 'nothing: a lookup needs a schema and a where', 'missing' => false];
		}

		return $this->matchedRow(planned: $scope->planned, query: ['register' => $from, 'schema' => $schema, 'where' => $where]);
	}//end lookedUp()

	/**
	 * A lookup's `where` with its placeholders filled, and the placeholders
	 * that could not be filled.
	 *
	 * @param ExampleSetResolveScope $scope  The context placeholders draw on.
	 * @param array<string, mixed>   $lookup The lookup, with its `where`.
	 *
	 * @return array{0: array<string, mixed>, 1: array<int, string>}
	 */
	private function filledWhere(ExampleSetResolveScope $scope, array $lookup): array {
		$gaps  = [];
		$where = (array) $this->objects->values->fill(
			value: (array) ($lookup['where'] ?? []),
			scope: new ExampleSetFillScope(context: $scope->context, gaps: $gaps)
		);
		return [$where, $gaps];
	}//end filledWhere()

	/**
	 * The id of the one stored row a filled lookup matches, else of the one object a check declared earlier.
	 *
	 * @param array<int, array<string, mixed>>                                  $planned The objects a check declared earlier.
	 * @param array{register: string, schema: string, where: array<string, mixed>} $query   The table and the asked values.
	 *
	 * @return array{id: string, reason: string, missing: bool} `missing` is true only when nothing matched.
	 */
	private function matchedRow(array $planned, array $query): array {
		['register' => $from, 'schema' => $schema, 'where' => $where] = $query;
		$rows = $this->objects->store->rowsMatching(table: new RegisterSchemaRef(register: $from, schema: $schema), where: $where);
		if (count($rows) > 1) {
			return [
				'id'      => '',
				'reason'  => count($rows).' '.$from.' '.$schema.' rows with '.$this->asWords(where: $where).'; a lookup needs exactly one',
				'missing' => false,
			];
		}

		if ($rows !== []) {
			return ['id' => $this->objects->store->idOf(row: $rows[0]), 'reason' => '', 'missing' => false];
		}

		return $this->plannedOrMissing(planned: $planned, query: $query);
	}//end matchedRow()

	/**
	 * The id of the object a check declared earlier that a lookup matches, or the refusal naming what is missing.
	 *
	 * @param array<int, array<string, mixed>>                                  $planned The objects a check declared earlier.
	 * @param array{register: string, schema: string, where: array<string, mixed>} $query   The table and the asked values.
	 *
	 * @return array{id: string, reason: string, missing: bool} `missing` is true only when nothing matched.
	 */
	private function plannedOrMissing(array $planned, array $query): array {
		['register' => $from, 'schema' => $schema, 'where' => $where] = $query;
		$planned = array_filter($planned, static fn (array $object): bool => $object['register'] === $from && $object['schema'] === $schema);
		$id      = $this->plannedMatch(planned: $planned, where: $where);
		if ($id !== '') {
			return ['id' => $id, 'reason' => '', 'missing' => false];
		}

		return ['id' => '', 'reason' => 'no '.$from.' '.$schema.' with '.$this->asWords(where: $where), 'missing' => true];
	}//end plannedOrMissing()

	/**
	 * The asked values as words for a refusal.
	 *
	 * @param array<string, mixed> $where The asked values, by field.
	 *
	 * @return string
	 */
	private function asWords(array $where): string {
		$words = [];
		foreach ($where as $field => $value) {
			$words[] = $field.' '.json_encode($value, JSON_UNESCAPED_UNICODE);
		}

		return implode(' and ', $words);
	}//end asWords()
	/**
	 * The stand-in id of an object declared earlier in the set that a lookup describes, or ''.
	 *
	 * @param array<int, array<string, mixed>> $planned Objects a check pass declared earlier, in the register and
	 *                                                  schema looked in.
	 * @param array<string, mixed>             $where   The asked values.
	 *
	 * @return string
	 */
	private function plannedMatch(array $planned, array $where): string {
		foreach ($planned as $object) {
			if ($this->objects->store->rowMatches(row: $object['row'], where: $where) === true) {
				return (string) $object['row']['id'];
			}
		}

		return '';
	}//end plannedMatch()

	/**
	 * The row the record holds for an object, when it is still there.
	 *
	 * A read that failed is not "it is gone": the error comes back and the caller must not write the object again.
	 *
	 * @param array<string, mixed> $record The record.
	 * @param string               $name   The object's record key (`app/key`).
	 *
	 * @return array{row: array<string, mixed>|null, error: string} The row; null with '' when the record holds none or the
	 *                                                              instance lost it; null with why when the read failed.
	 */
	private function kept(array $record, string $name): array {
		$held = ($record['objects'][$name] ?? null);
		if ($held === null) {
			return ['row' => null, 'error' => ''];
		}

		return $this->objects->store->readRow(ref: new ObjectRef(register: $held['register'], schema: $held['schema'], id: $held['id']));
	}//end kept()

	/**
	 * A row that stands in for an object a check does not write.
	 *
	 * @param string               $name The object's record key (`app/key`).
	 * @param array<string, mixed> $data Its filled data, or [] when it could not be filled.
	 *
	 * @return array<string, mixed>
	 */
	private function standIn(string $name, array $data): array {
		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only derives a stable identifier, not a security value.
		$hash = md5($name);
		$id   = sprintf(
			'%s-%s-4%s-8%s-%s',
			substr($hash, 0, 8),
			substr($hash, 8, 4),
			substr($hash, 13, 3),
			substr($hash, 17, 3),
			substr($hash, 20, 12)
		);

		return array_merge($data, ['id' => $id, 'uuid' => $id, ExampleSetValues::PLANNED => true]);
	}//end standIn()

	/**
	 * The ids of the files the set attached to one object, in the order the
	 * fragment declares them, for `{{file:key.n}}`.
	 *
	 * @param array<string, mixed> $record The record.
	 * @param string               $name   The object's record key (`app/key`).
	 *
	 * @return array<int, int> The file ids.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	private function heldFileIds(array $record, string $name): array {
		return array_map(
			static fn (array $file): int => (int) ($file['id'] ?? 0),
			array_values((array) ($record['files'][$name] ?? []))
		);
	}//end heldFileIds()
	/**
	 * The file ids `check` stands in for an object's declared files: the ids an
	 * earlier install attached, else 1..n, so a field that holds a file id is
	 * validated as the integer it will be. Nothing is written by a check.
	 *
	 * @param ExampleSetCheckRun   $run    The check: the record and the fragment's app.
	 * @param array<string, mixed> $object The declared object.
	 *
	 * @return array<int, int> The file ids.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	private function plannedFileIds(ExampleSetCheckRun $run, array $object): array {
		$held = $this->heldFileIds(record: $run->record, name: $run->fragment['app'].'/'.$object['key']);
		if ($held !== []) {
			return $held;
		}

		$count = count((array) ($object['files'] ?? []));
		if ($count === 0) {
			return [];
		}

		return range(1, $count);
	}//end plannedFileIds()

	/**
	 * Read the instance back and fill in what is missing and what was not kept.
	 *
	 * An object from an earlier run is counted, not compared: somebody may have
	 * changed it since, and that is not a loss. An object whose read fails is
	 * reported missing with the read's error, not as simply absent.
	 *
	 * @param ExampleSetInstallRun $run The install: the report so far, the record as written and what this run sent.
	 *
	 * @return array<string, mixed> The finished report.
	 */
	private function proven(ExampleSetInstallRun $run): array {
		$report            = $this->provenParts(report: $this->provenObjects(run: $run), record: $run->record);
		$report['missing'] = array_merge($report['missing'], $this->setup->people->missing(record: $run->record));
		$report['ok']      = self::nothingWentWrong(report: $report);

		return $report;
	}//end proven()

	/**
	 * The report so far with every recorded object read back: missing ones under `missing`, arrivals counted per
	 * type, and the declared values that were not kept under `lost`.
	 *
	 * @param ExampleSetInstallRun $run The install: the report so far, the record as written and what this run sent.
	 *
	 * @return array<string, mixed> The report with the objects proven.
	 */
	private function provenObjects(ExampleSetInstallRun $run): array {
		$report = $run->report;
		foreach (array_keys($run->record['objects']) as $name) {
			$proof             = $this->provenObject(run: $run, name: (string) $name);
			$report['missing'] = array_merge($report['missing'], $proof['missing']);
			$report['lost']    = array_merge($report['lost'], $proof['lost']);
			if ($proof['arrived'] !== null && isset($report['types'][$proof['arrived']]) === true) {
				$report['types'][$proof['arrived']]['arrived']++;
			}
		}

		return $report;
	}//end provenObjects()

	/**
	 * Read one recorded object back.
	 *
	 * @param ExampleSetInstallRun $run  The install: the record as written and what this run sent.
	 * @param string               $name The object's record key (`app/key`).
	 *
	 * @return array{missing: array<int, mixed>, lost: array<int, string>, arrived: string|null} What is missing, what
	 *         was not kept, and the type that arrived (null when the object is missing).
	 */
	private function provenObject(ExampleSetInstallRun $run, string $name): array {
		$held = $run->record['objects'][$name];
		$type = $held['register'].' '.$held['schema'];
		$read = $this->kept(record: $run->record, name: $name);
		if ($read['row'] === null) {
			return ['missing' => [self::missingObject(label: $type.' '.$name, error: $read['error'])], 'lost' => [], 'arrived' => null];
		}

		$lost = $this->objects->proof->lostPaths(declared: ($run->written[$name] ?? []), stored: $read['row']);
		$lost = self::notChangedLater(lost: $lost, changed: self::changedPaths(record: $run->record, id: (string) ($held['id'] ?? '')));

		return ['missing' => [], 'lost' => array_map(static fn ($path): string => $type.' '.$name.': '.$path, $lost), 'arrived' => $type];
	}//end provenObject()

	/**
	 * The paths that the recorded changes wrote on the object with this id.
	 *
	 * A set may create an object and move it on with a change of its own, such as activating a contract that
	 * its lifecycle creates as a draft. The change's own read-back proves the value it wrote.
	 *
	 * @param array<string, mixed> $record The record as written.
	 * @param string               $id     The object's id; '' matches nothing.
	 *
	 * @return array<int, string> Dot paths.
	 *
	 * @spec openspec/changes/example-set-proof-skips-changed-paths/specs/example-sets/spec.md#requirement-the-read-back-leaves-a-field-to-the-change-that-wrote-it-req-exs-006a
	 */
	private static function changedPaths(array $record, string $id): array {
		$paths = [];
		if ($id === '') {
			return $paths;
		}

		foreach ((array) ($record['changes'] ?? []) as $entry) {
			if ((string) ($entry['id'] ?? '') !== $id) {
				continue;
			}

			$rows  = array_merge((array) ($entry['set'] ?? []), (array) ($entry['append'] ?? []));
			$paths = array_merge($paths, array_map(static fn ($row): string => (string) ($row['path'] ?? ''), $rows));
		}

		return array_values(array_filter(array_unique($paths), static fn (string $path): bool => $path !== ''));
	}//end changedPaths()

	/**
	 * The lost paths that no change wrote, at that path or above it.
	 *
	 * @param array<int, string> $lost    The declared paths the stored object does not hold.
	 * @param array<int, string> $changed The paths the changes wrote.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/example-set-proof-skips-changed-paths/specs/example-sets/spec.md#requirement-the-read-back-leaves-a-field-to-the-change-that-wrote-it-req-exs-006a
	 */
	private static function notChangedLater(array $lost, array $changed): array {
		$kept = [];
		foreach ($lost as $path) {
			$under = array_filter($changed, static fn (string $done): bool => $path === $done || str_starts_with($path, $done.'.'));
			if ($under === []) {
				$kept[] = $path;
			}
		}

		return $kept;
	}//end notChangedLater()

	/**
	 * How a missing object is reported: a read that failed is not "not there", so it names why,
	 * and the cause can be found.
	 *
	 * @param string $label The object's register, schema and name.
	 * @param string $error The read's error, empty when the read found nothing.
	 *
	 * @return string The missing line.
	 */
	private static function missingObject(string $label, string $error): string {
		if ($error === '') {
			return $label;
		}

		return $label.' (the read failed: '.$error.')';
	}//end missingObject()

	/**
	 * Whether the finished report has nothing dropped, missing, lost or refused.
	 *
	 * @param array<string, mixed> $report The finished report.
	 *
	 * @return bool True when the install is proven whole.
	 */
	private static function nothingWentWrong(array $report): bool {
		return $report['dropped'] === [] && $report['missing'] === [] && $report['lost'] === []
			&& ($report['refusedFiles'] ?? []) === [];
	}//end nothingWentWrong()

	/**
	 * Read back the changes, files and app config the record holds.
	 *
	 * @param array<string, mixed> $report The report so far.
	 * @param array<string, mixed> $record The record as written.
	 *
	 * @return array<string, mixed> The report with what is missing or not kept.
	 */
	private function provenParts(array $report, array $record): array {
		$report['lost']    = array_merge($report['lost'], $this->lostChanges(record: $record));
		$report['missing'] = array_merge($report['missing'], $this->missingFiles(record: $record));
		$report['lost']    = array_merge($report['lost'], $this->lostSettings(record: $record));

		return ($this->writers->engineRows ?? new ExampleSetEngineKinds())->prove(report: $report, record: $record);
	}//end provenParts()

	/**
	 * The paths of the recorded changes that were not kept.
	 *
	 * @param array<string, mixed> $record The record as written.
	 *
	 * @return array<int, string> One line per lost path.
	 */
	private function lostChanges(array $record): array {
		$lost = [];
		foreach ($record['changes'] as $name => $entry) {
			foreach ($this->writers->changes->lost(entry: $entry) as $path) {
				$lost[] = 'change '.$name.': '.$path;
			}
		}

		return $lost;
	}//end lostChanges()

	/**
	 * The recorded files no longer on their object.
	 *
	 * @param array<string, mixed> $record The record as written.
	 *
	 * @return array<int, string> One line per missing file.
	 */
	private function missingFiles(array $record): array {
		$missing = [];
		foreach ($record['files'] as $name => $files) {
			$present = $this->writers->files->names(objectId: (string) ($record['objects'][$name]['id'] ?? ''));
			$gone    = array_filter($files, fn (array $file): bool => $this->writers->files->present(file: $file, names: $present) === false);
			foreach ($gone as $file) {
				$missing[] = 'file '.$file['name'].' on '.$name;
			}
		}

		return $missing;
	}//end missingFiles()

	/**
	 * The recorded app config and user preferences that were not kept.
	 *
	 * @param array<string, mixed> $record The record as written.
	 *
	 * @return array<int, string> One line per lost setting.
	 */
	private function lostSettings(array $record): array {
		$appConfig = $this->setup->appConfig;
		$lost      = [];
		foreach (array_filter($record['appConfig'], fn (array $entry): bool => $appConfig->lost(entry: $entry) === true) as $name => $entry) {
			$lost[] = 'app config '.$entry['app'].' '.$entry['key'].' ('.$name.')';
		}

		$preferences = $this->setup->userPreferences;
		foreach (array_keys(array_filter($record['userPreferences'], fn (array $entry): bool => $preferences->lost(entry: $entry))) as $name) {
			$lost[] = 'user preference '.$name;
		}

		return $lost;
	}//end lostSettings()
	/**
	 * Check the app config of one fragment: each key may be written and each value resolves.
	 *
	 * @param array<string, mixed> $fragment The fragment.
	 * @param array<string, mixed> $context  The context placeholders draw on.
	 *
	 * @return array<int, string> Refusals; never a value.
	 */
	private function checkAppConfig(array $fragment, array $context): array {
		$refusals = [];
		foreach (($fragment['appConfig'] ?? []) as $entry) {
			$where   = $fragment['file'].': app config "'.$entry['key'].'"';
			$at      = new ExampleSetConfigKey(app: self::entryApp(fragment: $fragment, entry: $entry), key: $entry['key']);
			$refusal = $this->setup->appConfig->refusal(at: $at, generate: $entry['generate']);
			if ($refusal === '') {
				$refusal = $this->configValueRefusal(entry: $entry, context: $context);
			}

			if ($refusal !== '') {
				$refusals[] = $where.': '.$refusal;
			}
		}

		return $refusals;
	}//end checkAppConfig()

	/**
	 * Why an app config entry's value cannot be written: the placeholders it
	 * quotes that cannot be filled, unless the value is generated; '' when
	 * it can.
	 *
	 * @param array<string, mixed> $entry   The declared entry.
	 * @param array<string, mixed> $context The context placeholders draw on.
	 *
	 * @return string
	 */
	private function configValueRefusal(array $entry, array $context): string {
		$gaps = [];
		$this->objects->values->fill(
			value: (string) $entry['value'],
			scope: new ExampleSetFillScope(context: self::configContext(context: $context), gaps: $gaps)
		);
		if ($entry['generate'] !== false || $gaps === []) {
			return '';
		}

		return 'cannot resolve '.implode(', ', array_unique($gaps));
	}//end configValueRefusal()
	/**
	 * Write the app config of one fragment that the record does not hold.
	 *
	 * @param ExampleSetInstallRun $run The install: the fragment and the context placeholders draw on; its report
	 *                                  (keys, never values) and record grow.
	 *
	 * @return void
	 */
	private function installAppConfig(ExampleSetInstallRun $run): void {
		foreach (($run->fragment['appConfig'] ?? []) as $entry) {
			$this->installConfigEntry(run: $run, entry: $entry);
		}
	}//end installAppConfig()

	/**
	 * Write one app config entry the record does not hold, or raise a recorded floor.
	 *
	 * @param ExampleSetInstallRun $run   The install; its report and record grow.
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return void
	 */
	private function installConfigEntry(ExampleSetInstallRun $run, array $entry): void {
		$fragment = $run->fragment;
		$name     = self::entryApp(fragment: $fragment, entry: $entry).'/'.$entry['key'];
		$run->report['appConfig'][$name] = 'kept';
		$target = $this->configTarget(run: $run, entry: $entry);
		if (isset($run->record['appConfig'][$name]) === true) {
			$run->report['appConfig'][$name] = $this->keepRecordedEntry(run: $run, entry: $entry, target: $target);
			return;
		}

		$made = $this->setup->appConfig->apply(target: $target);
		if ($this->recordMade(run: $run, made: new ExampleSetMadeEntry(part: 'appConfig', name: $name, made: $made)) === false) {
			$run->report['dropped'][] = $fragment['file'].': app config "'.$entry['key'].'": '.$made['error'];
		}
	}//end installConfigEntry()

	/**
	 * Keep an app config entry the record already holds: raise its floor when it declares one, and follow its secret.
	 *
	 * @param ExampleSetInstallRun  $run    The install; its record holds the entry.
	 * @param array<string, mixed>  $entry  The declared entry.
	 * @param ExampleSetConfigValue $target The key and the value the entry declares, filled.
	 *
	 * @return string The report of the entry: `kept`, or the outcome of raising its floor.
	 */
	private function keepRecordedEntry(ExampleSetInstallRun $run, array $entry, ExampleSetConfigValue $target): string {
		$outcome = 'kept';
		if (($entry['atLeast'] ?? false) === true) {
			$outcome = $this->raiseRecordedFloor(run: $run, floor: $target);
		}

		$this->followRecordedSecret(run: $run, target: $target);
		return $outcome;
	}//end keepRecordedEntry()

	/**
	 * The app config value an entry declares, its placeholders filled in from the run's context.
	 *
	 * @param ExampleSetInstallRun $run   The install run.
	 * @param array<string, mixed> $entry The app config entry.
	 *
	 * @return ExampleSetConfigValue
	 */
	private function configTarget(ExampleSetInstallRun $run, array $entry): ExampleSetConfigValue {
		$gaps  = [];
		$scope = new ExampleSetFillScope(context: self::configContext(context: $run->context), gaps: $gaps);
		return new ExampleSetConfigValue(
			at: new ExampleSetConfigKey(app: self::entryApp(fragment: $run->fragment, entry: $entry), key: $entry['key']),
			value: (string) $this->objects->values->fill(value: (string) $entry['value'], scope: $scope),
			type: (string) ($entry['type'] ?? 'string'),
			kind: ExampleSetConfigValue::kindOf(entry: $entry)
		);
	}//end configTarget()

	/**
	 * The context an app config value is filled from: the run's, plus the set values (`{{set:password}}`), which
	 * no other part of a set may quote.
	 *
	 * @param array<string, mixed> $context The run's context.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-config-value-may-name-the-run-password
	 */
	private static function configContext(array $context): array {
		return $context + ['set' => (array) ($context['setValues'] ?? [])];
	}//end configContext()

	/**
	 * Rewrite a recorded app config entry that quotes the run password when this run's password differs.
	 *
	 * @param ExampleSetInstallRun  $run    The install; its record and report are updated when the key is written.
	 * @param ExampleSetConfigValue $target The key and its value, filled with this run's password.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-config-value-may-name-the-run-password
	 */
	private function followRecordedSecret(ExampleSetInstallRun $run, ExampleSetConfigValue $target): void {
		$name     = $target->app.'/'.$target->key;
		$follow   = new ExampleSetSecretFollow(store: $this->setup->appConfig->store);
		$followed = $follow->follow(entry: $run->record['appConfig'][$name], target: $target);
		if ($followed['entry'] === null) {
			return;
		}

		$run->record['appConfig'][$name] = $followed['entry'];
		$run->report['appConfig'][$name] = 'rewritten';
		$this->written(run: $run);
	}//end followRecordedSecret()

	/**
	 * Bring a recorded app config entry up to the floor its declaration now names: an entry recorded before it was a
	 * floor, or with a lower one. The key is raised when it holds less; the record learns the floor, so the read-back
	 * uses it, and keeps what was there before the set for remove.
	 *
	 * @param ExampleSetInstallRun  $run   The install; its record is updated when the entry changes.
	 * @param ExampleSetConfigValue $floor The key and the declared floor, filled.
	 *
	 * @return string `raised` when the key was written, `kept` otherwise.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-recorded-app-config-entry-follows-a-floor-declared-later
	 */
	private function raiseRecordedFloor(ExampleSetInstallRun $run, ExampleSetConfigValue $floor): string {
		$name   = $floor->app.'/'.$floor->key;
		$raised = $this->setup->appConfig->raise(entry: $run->record['appConfig'][$name], value: $floor->value);
		if ($raised['entry'] === null) {
			return 'kept';
		}

		$run->record['appConfig'][$name] = $raised['entry'];
		$this->written(run: $run);
		if ($raised['written'] === true) {
			return 'raised';
		}

		return 'kept';
	}//end raiseRecordedFloor()

	/**
	 * Check the user preferences of one fragment: each account fills and is the set's own, and each key may be written.
	 *
	 * @param ExampleSetCheckRun   $run     The check: the fragment and the account ids the set creates or adopts.
	 * @param array<string, mixed> $context The context placeholders draw on.
	 *
	 * @return array<int, string> Refusals.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-preferences-for-the-sets-own-accounts-req-exs-024
	 */
	private function checkUserPreferences(ExampleSetCheckRun $run, array $context): array {
		$fragment = $run->fragment;
		$refusals = [];
		foreach (self::preferenceEntries(declared: (array) ($fragment['userPreferences'] ?? []), users: $run->users) as $entry) {
			$filled  = $this->filledPreference(entry: $entry, context: $context);
			$filled += ['key' => $entry['key'], 'app' => self::entryApp(fragment: $fragment, entry: $entry)];
			$refusal = $this->filledPreferenceRefusal(run: $run, filled: $filled);
			if ($refusal !== '') {
				$refusals[] = $fragment['file'].': user preference "'.$entry['key'].'": '.$refusal;
			}
		}

		return $refusals;
	}//end checkUserPreferences()

	/**
	 * Why one filled user preference may not be written: a placeholder that did not resolve, or an account or key the
	 * set may not write.
	 *
	 * @param ExampleSetCheckRun   $run    The check: the fragment and the account ids the set creates or adopts.
	 * @param array<string, mixed> $filled The filled preference: `uid`, `gaps` and the preference `key`.
	 *
	 * @return string The refusal, or '' when the preference may be written.
	 */
	private function filledPreferenceRefusal(ExampleSetCheckRun $run, array $filled): string {
		if ($filled['gaps'] !== []) {
			return 'cannot resolve '.implode(', ', array_unique($filled['gaps']));
		}

		return $this->setup->userPreferences->refusal(
			preference: new UserPreferenceKey(entry: ['user' => $filled['uid'], 'app' => $filled['app'], 'key' => $filled['key']]),
			users: $run->users
		);
	}//end filledPreferenceRefusal()

	/**
	 * A user preference's user, filled in, and the placeholders its user and value leave unresolved.
	 *
	 * @param array<string, mixed> $entry   The user preference entry.
	 * @param array<string, mixed> $context The check context.
	 *
	 * @return array{uid: mixed, gaps: list<string>}
	 */
	private function filledPreference(array $entry, array $context): array {
		$gaps = [];
		$uid  = $this->objects->values->fill(value: $entry['user'], scope: new ExampleSetFillScope(context: $context, gaps: $gaps));
		$this->objects->values->fill(value: $entry['value'], scope: new ExampleSetFillScope(context: $context, gaps: $gaps));
		if (is_string($uid) === false) {
			$gaps[] = (string) $entry['user'];
		}

		return ['uid' => $uid, 'gaps' => $gaps];
	}//end filledPreference()

	/**
	 * The app an app config or preference entry writes: the listed Nextcloud app it names, else the fragment's own.
	 *
	 * @param array<string, mixed> $fragment The fragment.
	 * @param array<string, mixed> $entry    The shaped entry.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-the-sets-own-file-may-set-a-fixed-list-of-nextclouds-own-settings-req-exs-029
	 */
	private static function entryApp(array $fragment, array $entry): string {
		return (string) ($entry['app'] ?? $fragment['app']);
	}//end entryApp()

	/**
	 * The declared preferences with each `everyone` entry made into one entry per account of the set.
	 *
	 * @param array<int|string, mixed> $declared The shaped preferences.
	 * @param array<int, string>       $users    The account ids the set creates or adopts.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/example-set-nextcloud-settings/specs/example-sets/spec.md#requirement-a-user-preference-may-be-for-every-account-of-the-set-req-exs-030
	 */
	private static function preferenceEntries(array $declared, array $users): array {
		$entries = [];
		foreach ($declared as $entry) {
			if (($entry['everyone'] ?? false) !== true) {
				$entries[] = $entry;
				continue;
			}

			foreach ($users as $uid) {
				$entries[] = array_merge($entry, ['user' => $uid, 'everyone' => false]);
			}
		}

		return $entries;
	}//end preferenceEntries()

	/**
	 * Write the user preferences of one fragment that the record does not hold, for the set's own accounts only.
	 *
	 * @param ExampleSetInstallRun $run The install: the fragment and the context placeholders draw on; its report and
	 *                                  record grow.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-preferences-for-the-sets-own-accounts-req-exs-024
	 */
	private function installUserPreferences(ExampleSetInstallRun $run): void {
		$users = array_map('strval', array_keys($run->record['users']));
		foreach (self::preferenceEntries(declared: (array) ($run->fragment['userPreferences'] ?? []), users: $users) as $entry) {
			$this->installPreference(run: $run, entry: $entry);
		}
	}//end installUserPreferences()

	/**
	 * Write one user preference the record does not hold, or follow the one it holds.
	 *
	 * @param ExampleSetInstallRun $run   The install; its report and record grow.
	 * @param array<string, mixed> $entry The declared preference.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-preferences-for-the-sets-own-accounts-req-exs-024
	 */
	private function installPreference(ExampleSetInstallRun $run, array $entry): void {
		$preference = $this->declaredPreference(run: $run, entry: $entry);
		$run->report['userPreferences'][$preference->name()] = 'kept';
		if (isset($run->record['userPreferences'][$preference->name()]) === true) {
			$this->followPreference(run: $run, preference: $preference);
			return;
		}

		$this->writePreference(run: $run, preference: $preference);
	}//end installPreference()

	/**
	 * The preference an entry declares for the fragment's app, its account and value filled in.
	 *
	 * @param ExampleSetInstallRun $run   The install: the fragment and the context lookups resolve in.
	 * @param array<string, mixed> $entry The declared preference.
	 *
	 * @return ExampleSetDeclaredPreference The preference, with what did not resolve.
	 */
	private function declaredPreference(ExampleSetInstallRun $run, array $entry): ExampleSetDeclaredPreference {
		$gaps  = [];
		$uid   = (string) $this->objects->values->fill(value: $entry['user'], scope: new ExampleSetFillScope(context: $run->context, gaps: $gaps));
		$value = (string) $this->objects->values->fill(value: $entry['value'], scope: new ExampleSetFillScope(context: $run->context, gaps: $gaps));

		return new ExampleSetDeclaredPreference(
			key: new UserPreferenceKey(entry: ['user' => $uid, 'app' => self::entryApp(fragment: $run->fragment, entry: $entry), 'key' => $entry['key']]),
			value: $value,
			gaps: $gaps
		);
	}//end declaredPreference()

	/**
	 * Keep the preference the record holds, or, on a refresh that resolves, follow its declaration.
	 *
	 * @param ExampleSetInstallRun         $run        The install; its report and record grow.
	 * @param ExampleSetDeclaredPreference $preference The declared preference the record holds.
	 *
	 * @return void
	 */
	private function followPreference(ExampleSetInstallRun $run, ExampleSetDeclaredPreference $preference): void {
		$held = $run->record['userPreferences'][$preference->name()];
		$made = $this->setup->userPreferences->kept(entry: $held);
		if ($run->refresh() === true && $preference->resolved() === true) {
			$made = $this->setup->userPreferences->follow(entry: $held, value: $preference->value);
		}

		$this->hold(run: $run, followed: new ExampleSetFollowedEntry(part: 'userPreferences', name: $preference->name(), made: $made));
	}//end followPreference()

	/**
	 * Write a preference the record does not hold, or report why it was dropped.
	 *
	 * Checked again against the record: only an account this set created or adopted.
	 *
	 * @param ExampleSetInstallRun         $run        The install; its report and record grow.
	 * @param ExampleSetDeclaredPreference $preference The declared preference.
	 *
	 * @return void
	 */
	private function writePreference(ExampleSetInstallRun $run, ExampleSetDeclaredPreference $preference): void {
		$why = $this->setup->userPreferences->refusal(preference: $preference->key, users: array_keys($run->record['users']));
		if ($why === '' && $preference->resolved() === false) {
			$why = 'cannot resolve '.implode(', ', $preference->gaps);
		}

		$made = ['error' => $why, 'entry' => null];
		if ($why === '') {
			$made = $this->setup->userPreferences->apply(preference: $preference->key, value: $preference->value);
		}

		if ($this->recordMade(run: $run, made: new ExampleSetMadeEntry(part: 'userPreferences', name: $preference->name(), made: $made)) === false) {
			$run->report['dropped'][] = $run->fragment['file'].': user preference "'.$preference->key->key.'" for '.$preference->key->uid.': '.$made['error'];
		}
	}//end writePreference()

	/**
	 * Attach the files of a just-written object and record them. A kept object gets the files declared after it was
	 * written, once. The object's id is the one the record holds for it.
	 *
	 * @param ExampleSetInstallRun $run    The install; the record holds the object's id and gains the files.
	 * @param array<string, mixed> $object The declared object.
	 *
	 * @return void
	 */
	private function attachFiles(ExampleSetInstallRun $run, array $object): void {
		if (($object['files'] ?? []) === []) {
			return;
		}

		$attached = $this->attachAndRecord(run: $run, object: $object);

		// A refused file is its own report part, so the install names each one and fails (REQ-EXS-013).
		$run->report['files'] += count($attached['files']);
		foreach ($attached['errors'] as $error) {
			$run->report['refusedFiles'][] = $run->fragment['file'].': object "'.$object['key'].'": '.$error;
		}
	}//end attachFiles()

	/**
	 * Attach a declared object's files to the object the record holds, and record the ones attached.
	 *
	 * @param ExampleSetInstallRun $run    The install; the record holds the object's id and gains the files.
	 * @param array<string, mixed> $object The declared object, with files.
	 *
	 * @return array{files: array<int, array{id: string, name: string, shared: bool}>, errors: array<int, string>} The attached files and the refusals.
	 */
	private function attachAndRecord(ExampleSetInstallRun $run, array $object): array {
		$fragment = $run->fragment;
		$name     = $fragment['app'].'/'.$object['key'];
		$objectId = (string) $run->record['objects'][$name]['id'];
		$attached = $this->writers->files->attach(dir: (string) $fragment['dir'], object: $object, objectId: $objectId);
		if ($attached['files'] !== []) {
			$run->record['files'][$name] = $attached['files'];
			$this->written(run: $run);
		}

		return $attached;
	}//end attachAndRecord()

	/**
	 * This moment in the set's time zone, so "09:12" is a quarter past nine where the set takes place.
	 *
	 * @param string $timezone The set's time zone.
	 *
	 * @return DateTimeImmutable
	 */
	private function today(string $timezone): DateTimeImmutable {
		try {
			return new DateTimeImmutable('now', new DateTimeZone($timezone));
		} catch (Throwable) {
			return new DateTimeImmutable('now');
		}
	}//end today()
	/**
	 * The record part of the changes a set makes to objects it did not create.
	 *
	 * @return ExampleSetRecordPart
	 */
	private static function changesPart(): ExampleSetRecordPart {
		return new ExampleSetRecordPart(part: 'changes', noun: 'change');
	}//end changesPart()

}//end class
