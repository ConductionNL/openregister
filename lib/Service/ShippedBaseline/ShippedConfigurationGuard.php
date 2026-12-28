<?php

/**
 * The one place an app-shipped descriptor meets a diverged instance.
 *
 * ADR-022: the guard belongs to the import machinery, so every app that ships a
 * descriptor gets it without writing a repair step of its own. ADR-012: this
 * generalises `specs/schema-import`'s existing requirement — "Imported schemas
 * MUST record provenance and support guarded update-from-source", which already
 * specifies the diff preview, the preserved local additions and the reported
 * conflicts for STANDARDS-imported schemas — to the app-shipped path, rather
 * than writing a second answer to the same question.
 *
 * 🔴 THE FIRST IMPORT AFTER THIS SHIPS CHANGES NOTHING. No instance has a
 * baseline yet, and inventing one from the incoming descriptor would declare
 * every local edit ever made to be upstream, then overwrite it on the next
 * release — the exact failure, arriving through the fix. So a subject with no
 * baseline is imported the way it is imported today and the baseline is
 * recorded for next time. The guard starts guarding one release later, and it
 * says so rather than appearing to work immediately.
 *
 * 🔴 AND IT NEVER THROWS. `occ upgrade` runs unattended; a guard that can fail
 * an upgrade is worse than the problem it solves.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ShippedBaseline;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Guards an app-shipped schema update against local changes.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One guard for every shipped definition kind: baseline read, merge,
 * audit of each authorization change and the fail-closed fallback share one definition of what "shipped" means.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
class ShippedConfigurationGuard implements ShippedConfigurationGuardInterface {

	/**
	 * The audit action a deliberate reset carries.
	 *
	 * @var string
	 */
	public const ACTION_RESET = ShippedAuditTrail::ACTION_RESET;

	/**
	 * The audit action an accepted conflict carries.
	 *
	 * @var string
	 */
	public const ACTION_DECIDED = ShippedAuditTrail::ACTION_DECIDED;

	/**
	 * The guard's answer, after the definition, when the guard could not run: unguarded and recording nothing.
	 *
	 * @var array{baseline: null, guarded: false, applied: array{}, preserved: array{}, conflicts: array{}}
	 */
	private const UNGUARDED_ANSWER = [
		'baseline' => null,
		'guarded' => false,
		'applied' => [],
		'preserved' => [],
		'conflicts' => [],
	];

	/**
	 * The divergence answer for a schema with no shipped baseline recorded.
	 *
	 * @var array{baseline: false, app: '', appVersion: '', recordedAt: '', divergences: array{}}
	 */
	private const NO_BASELINE_DIVERGENCE = [
		'baseline' => false,
		'app' => '',
		'appVersion' => '',
		'recordedAt' => '',
		'divergences' => [],
	];

	/**
	 * Constructor.
	 *
	 * @param ShippedBaselineStore   $baselines Where the shipped definitions are kept.
	 * @param GuardedDescriptorMerge $merge     The per-part merge; its comparator gives the four states.
	 * @param ShippedAuditTrail      $trail     What the guard's acts put on the audit trail, and who acts.
	 * @param LoggerInterface        $logger    The logger.
	 */
	public function __construct(
		private readonly ShippedBaselineStore $baselines,
		private readonly GuardedDescriptorMerge $merge,
		private readonly ShippedAuditTrail $trail,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * What an upgrade should write for one schema, and what it could not decide.
	 *
	 * With `record: false` in the options the baseline is left unrecorded: the
	 * caller records `baseline` with recordShippedSchema() once the definition is
	 * actually written. A baseline recorded for a write that then fails makes
	 * the next import read the old live definition as a local edit and keep it.
	 *
	 * @param SchemaUpgrade        $upgrade The schema, what the instance runs and what the app now ships.
	 * @param SchemaUpgradeOptions $options The administrator's decisions and whether to record the baseline.
	 *
	 * @return array{
	 *     definition: array<string, mixed>,
	 *     baseline: array<string, mixed>|null,
	 *     guarded: bool,
	 *     applied: array<int, string>,
	 *     preserved: array<int, string>,
	 *     conflicts: array<int, array<string, mixed>>
	 * } What to write, the baseline that goes with it (null: record nothing), and what happened.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	#[\Override]
	public function guardUpgrade(SchemaUpgrade $upgrade, SchemaUpgradeOptions $options=new SchemaUpgradeOptions()): array {
		$run = new SchemaUpgradeRun(upgrade: $upgrade, options: $options);
		try {
			$baseline = $this->baselines->read(subject: $this->baselines->schemaSubject(slug: $upgrade->slug));
			if ($this->merge->comparator->hasBaseline(baseline: ($baseline['definition'] ?? null)) === false) {
				// Nothing to compare against: import as today, and record what
				// the app shipped so the NEXT release can be guarded.
				return $this->firstRelease(run: $run);
			}

			return $this->guardedRelease(run: $run, baseline: $baseline['definition']);
		} catch (Throwable $e) {
			// An upgrade must finish, so the import still goes ahead. But a
			// guard that cannot run must not hand the app's authorization over
			// what an administrator set here: that is the one thing the guard
			// exists to prevent, and failing towards the shipped policy is
			// failing open. The instance's own authorization blocks are kept.
			return $this->unguardedRelease(upgrade: $upgrade, error: $e);
		}
	}//end guardUpgrade()

	/**
	 * The answer for a schema with no baseline yet: the shipped definition as it is, recorded as the baseline.
	 *
	 * @param SchemaUpgradeRun $run The upgrade in progress.
	 *
	 * @return array<string, mixed> The guard's answer, unguarded.
	 */
	private function firstRelease(SchemaUpgradeRun $run): array {
		$incoming = $run->upgrade->incoming->definition;
		$this->recordBaseline(run: $run, definition: $incoming);

		return [
			'definition' => $incoming,
			'baseline' => $incoming,
			'guarded' => false,
			'applied' => [],
			'preserved' => [],
			'conflicts' => [],
		];
	}//end firstRelease()

	/**
	 * The merged answer against a recorded baseline, with every decision put on the trail.
	 *
	 * @param SchemaUpgradeRun     $run      The upgrade in progress.
	 * @param array<string, mixed> $baseline The recorded shipped definition.
	 *
	 * @return array<string, mixed> The guard's answer, guarded.
	 */
	private function guardedRelease(SchemaUpgradeRun $run, array $baseline): array {
		$upgrade = $run->upgrade;
		// While an administrator's re-import is in effect, the merge takes
		// every authorization block from the file (REQ-LCA-003).
		$baseline = (new GuardedAnnotations())->seededBaseline(baseline: $baseline, live: $upgrade->live);
		$revisions = new DescriptorRevisions(baseline: $baseline, live: $upgrade->live, incoming: $upgrade->incoming->definition);
		$result = $this->merge->mergeRevisions(revisions: $revisions, decisions: $run->options->decisions);
		$this->recordMergeOutcome(run: $run, result: $result);

		return [
			'definition' => $result['merged'],
			'baseline' => $result['baseline'],
			'guarded' => true,
			'applied' => $result['applied'],
			'preserved' => $result['preserved'],
			'conflicts' => $result['conflicts'],
		];
	}//end guardedRelease()

	/**
	 * Put a merge on the trail: the replaced local parts, the applied authorization, the new baseline, what was kept and every decision.
	 *
	 * @param SchemaUpgradeRun     $run    The upgrade in progress.
	 * @param array<string, mixed> $result The merge result.
	 *
	 * @return void
	 */
	private function recordMergeOutcome(SchemaUpgradeRun $run, array $result): void {
		$upgrade = $run->upgrade;
		$this->recordReplaced(upgrade: $upgrade, roots: $result['replacedLocal']);
		$this->trail->recordAppliedAuthorization(run: $run, result: $result);
		$this->recordBaseline(run: $run, definition: $result['baseline']);
		$this->logKeptLocal(slug: $upgrade->slug, conflicts: $result['conflicts']);
		$this->trail->recordUpstream(upgrade: $upgrade, paths: $run->options->decisions);
	}//end recordMergeOutcome()

	/**
	 * The answer when the guard could not run: the shipped definition with the instance's own authorization kept.
	 *
	 * @param SchemaUpgrade $upgrade The upgrade.
	 * @param Throwable     $error   Why the guard could not run.
	 *
	 * @return array<string, mixed> The guard's answer, unguarded and recording nothing.
	 */
	private function unguardedRelease(SchemaUpgrade $upgrade, Throwable $error): array {
		$this->logger->error(
			sprintf(
				'[ShippedConfigurationGuard] %s: guard skipped, importing unguarded but keeping the instance authorization: %s',
				$upgrade->slug,
				$error->getMessage()
			)
		);

		$definition = $this->keepingLiveAuthorization(live: $upgrade->live, incoming: $upgrade->incoming->definition);
		return (['definition' => $definition] + self::UNGUARDED_ANSWER);
	}//end unguardedRelease()

	/**
	 * Record a baseline for the upgrade's release, unless the options leave that to the caller.
	 *
	 * @param SchemaUpgradeRun     $run        The upgrade in progress.
	 * @param array<string, mixed> $definition The baseline to record.
	 *
	 * @return void
	 */
	private function recordBaseline(SchemaUpgradeRun $run, array $definition): void {
		if ($run->options->record === false) {
			return;
		}

		$incoming = $run->upgrade->incoming;
		$shipped = new ShippedDefinition(definition: $definition, app: $incoming->app, appVersion: $incoming->appVersion);
		$this->baselines->record(subject: $this->baselines->schemaSubject(slug: $run->upgrade->slug), shipped: $shipped);
	}//end recordBaseline()

	/**
	 * Log, at INFO, the parts that changed on both sides and were left alone.
	 *
	 * INFO, because this is the decision somebody re-reads the upgrade log to
	 * find. The upgrade itself completes either way.
	 *
	 * @param string                           $slug      The schema slug.
	 * @param array<int, array<string, mixed>> $conflicts The parts kept local.
	 *
	 * @return void
	 */
	private function logKeptLocal(string $slug, array $conflicts): void {
		if ($conflicts === []) {
			return;
		}

		$this->logger->info(
			sprintf('[ShippedConfigurationGuard] %s: %d part(s) changed on both sides, kept local and reported', $slug, count($conflicts))
		);
	}//end logKeptLocal()

	/**
	 * The incoming definition with the instance's own authorization blocks put back.
	 *
	 * For an import the guard could not judge: the schema's `authorization` and
	 * each existing property's `authorization` stay as the instance has them
	 * (a block the instance does not have is not added); a property the
	 * instance does not hold yet brings its shipped block.
	 *
	 * @param array<string, mixed> $live     What the instance runs.
	 * @param array<string, mixed> $incoming What the app now ships.
	 *
	 * @return array<string, mixed> The definition to write.
	 */
	private function keepingLiveAuthorization(array $live, array $incoming): array {
		$definition = $this->withAuthorizationOf(target: $incoming, live: $live);

		$liveProperties = ($live['properties'] ?? null);
		if (is_array($liveProperties) === false || is_array($definition['properties'] ?? null) === false) {
			return $definition;
		}

		$definition['properties'] = $this->propertiesKeepingLiveAuthorization(properties: $definition['properties'], liveProperties: $liveProperties);

		return $definition;
	}//end keepingLiveAuthorization()

	/**
	 * Incoming properties with each one the instance already holds carrying the instance's authorization block.
	 *
	 * @param array<string, mixed> $properties     The incoming properties.
	 * @param array<string, mixed> $liveProperties The properties the instance runs.
	 *
	 * @return array<string, mixed> The properties to write.
	 */
	private function propertiesKeepingLiveAuthorization(array $properties, array $liveProperties): array {
		foreach ($properties as $name => $property) {
			if (is_array($property) === false || is_array($liveProperties[$name] ?? null) === false) {
				continue;
			}

			$properties[$name] = $this->withAuthorizationOf(target: $property, live: $liveProperties[$name]);
		}

		return $properties;
	}//end propertiesKeepingLiveAuthorization()

	/**
	 * A definition part carrying the `authorization` block of the instance's own part, or none when the instance has none.
	 *
	 * @param array<string, mixed> $target The part from the incoming definition.
	 * @param array<string, mixed> $live   The same part as the instance has it.
	 *
	 * @return array<string, mixed> The part with the instance's authorization.
	 */
	private function withAuthorizationOf(array $target, array $live): array {
		if (array_key_exists('authorization', $live) === false) {
			unset($target['authorization']);
			return $target;
		}

		$target['authorization'] = $live['authorization'];

		return $target;
	}//end withAuthorizationOf()

	/**
	 * Record what an app shipped for a schema, with the release that shipped it.
	 *
	 * @param string            $slug    The schema slug.
	 * @param ShippedDefinition $shipped What the app ships, and which release.
	 *
	 * @return bool True when it was recorded.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	#[\Override]
	public function recordShippedSchema(string $slug, ShippedDefinition $shipped): bool {
		return $this->baselines->record(subject: $this->baselines->schemaSubject(slug: $slug), shipped: $shipped);
	}//end recordShippedSchema()

	/**
	 * Record the conflicts an import kept local for a schema, so an administrator can decide them later.
	 *
	 * Replaces what was recorded before: a release that no longer conflicts
	 * clears the list. Nothing is written for a schema that has none and never
	 * had any, so an app import does not add a row per schema.
	 *
	 * @param string            $slug      The schema slug.
	 * @param ShippedDefinition $conflicts `{conflicts: list<{path, shipped, live}>}` and the release.
	 *
	 * @return bool Whether a record was written.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	#[\Override]
	public function recordShippedConflicts(string $slug, ShippedDefinition $conflicts): bool {
		if (($conflicts->definition['conflicts'] ?? []) === [] && $this->baselines->readConflicts(slug: $slug) === null) {
			return false;
		}

		return $this->baselines->recordConflicts(slug: $slug, conflicts: $conflicts);
	}//end recordShippedConflicts()

	/**
	 * Record what an app shipped for a register, with the release that shipped it.
	 *
	 * @param string            $slug    The register slug.
	 * @param ShippedDefinition $shipped What the app ships, and which release.
	 *
	 * @return bool True when it was recorded.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	#[\Override]
	public function recordShippedRegister(string $slug, ShippedDefinition $shipped): bool {
		return $this->baselines->recordRegister(slug: $slug, shipped: $shipped);
	}//end recordShippedRegister()

	/**
	 * Where one schema differs from what was shipped.
	 *
	 * It names no actor: the actor and the moment of each local change are
	 * added by ShippedDivergenceReport (the explainer's report) from the
	 * schema's edits on the audit trail (LocalEditAttribution, task 2.2).
	 *
	 * @param string               $slug The schema slug.
	 * @param array<string, mixed> $live What the instance runs.
	 *
	 * @return array{
	 *     baseline: bool,
	 *     app: string,
	 *     appVersion: string,
	 *     recordedAt: string,
	 *     divergences: array<int, array<string, mixed>>
	 * } The report.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function divergenceFor(string $slug, array $live): array {
		$baseline = $this->baselines->read(subject: $this->baselines->schemaSubject(slug: $slug));

		if ($this->merge->comparator->hasBaseline(baseline: ($baseline['definition'] ?? null)) === false) {
			return self::NO_BASELINE_DIVERGENCE;
		}

		return [
			'baseline' => true,
			'app' => $baseline['app'],
			'appVersion' => $baseline['appVersion'],
			'recordedAt' => $baseline['recordedAt'],
			'divergences' => $this->divergencesFrom(shipped: $baseline['definition'], live: $live),
		];
	}//end divergenceFor()

	/**
	 * The divergences of a live definition from the shipped one, seeded with the guarded annotations.
	 *
	 * @param array<string, mixed> $shipped The recorded shipped definition.
	 * @param array<string, mixed> $live    The live definition.
	 *
	 * @return array<int|string, mixed> The divergences.
	 */
	private function divergencesFrom(array $shipped, array $live): array {
		return $this->merge->comparator->report(
			baseline: (new GuardedAnnotations())->seededBaseline(baseline: $shipped, live: $live),
			live: $live
		);
	}//end divergencesFrom()

	/**
	 * Record each authorization block an administrator's re-import replaced
	 * over a local change: on the audit trail, and on the decision for the report.
	 *
	 * @param SchemaUpgrade      $upgrade The upgrade: the schema slug and the app that ships it.
	 * @param array<int, string> $roots   The replaced block roots.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/reimport-real-register-configuration/specs/register-descriptor-admin/spec.md
	 */
	private function recordReplaced(SchemaUpgrade $upgrade, array $roots): void {
		$via = (string)$this->merge->decidedVia();
		$this->trail->recordUpstream(upgrade: $upgrade, paths: $roots, via: $via);

		$this->merge->noteReplaced(slug: $upgrade->slug, roots: $roots);
	}//end recordReplaced()
}//end class
