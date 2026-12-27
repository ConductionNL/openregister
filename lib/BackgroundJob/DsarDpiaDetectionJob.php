<?php

/**
 * OpenRegister DSAR DPIA Detection Job
 *
 * Daily TimedJob driving GDPR art-35 DPIA pattern detection over DSAR cases
 * (dsar-escalation-and-dpia): partitions the register's cases by
 * jurisdiction, resolves each partition's active `dsarPolicyPack`, feeds the
 * pack's `dpiaDetection` block (threshold, windowDays, groupBy) into the pure
 * {@see \OCA\OpenRegister\Service\Gdpr\DpiaPatternDetectionService}, and sets
 * `dpiaRequired = true` on every unflagged case of a triggering group through
 * the normal `ObjectService` write path — with an explicit `dpia.detected`
 * audit row recording rule, group key, window, and count.
 *
 * Idempotent: already-flagged cases count toward their group but are never
 * re-written or re-audited, and a manual flag is never cleared (one-way
 * ratchet). Officer notification is NOT dispatched here — the register's
 * declared `dpiaFlagged` rule fires on the `dpiaRequired` false→true write,
 * so detection and manual flagging share one declared path (gate-18 posture).
 *
 * Fail-safe: no resolvable pack, or a pack without a `dpiaDetection` block,
 * makes the partition a no-op — never a false DPIA flag.
 *
 * Operator overrides (IAppConfig, `DsarRetentionSweepJob` convention):
 *   - `dsar_dpia_detection_enabled` (bool, default: true)
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-dpia-detection/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Db\ObjectEntity;
use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessorInterface;
use OCA\OpenRegister\Service\Gdpr\DpiaDetectionRequest;
use OCA\OpenRegister\Service\Gdpr\DpiaPatternDetectorInterface;
use OCA\OpenRegister\Service\Gdpr\Policy\DsarPolicyPackResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\BackgroundJob\Support\DsarDpiaDetectionServices;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * Daily DPIA pattern-detection sweep over DSAR cases.
 *
 * @psalm-suppress UnusedClass Instantiated by the NC background-job framework (appinfo/info.xml).
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The job wires the case
 *   store, the pack resolver, the pure detection service, the audit mapper,
 *   and the object write path — each a distinct shipped collaborator.
 *
 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-dpia-detection/spec.md
 *   (Requirement: DPIA pattern detection over DSAR cases)
 */
class DsarDpiaDetectionJob extends TimedJob {

	/**
	 * Default interval — once per 24 hours (pipelinq's detection cadence).
	 *
	 * @var int
	 */
	private const RUN_INTERVAL_SECONDS = 86400;

	/**
	 * App-config key for the enable/disable toggle.
	 *
	 * @var string
	 */
	private const CONFIG_KEY_ENABLED = 'dsar_dpia_detection_enabled';

	/**
	 * App identifier for app-config lookups.
	 *
	 * @var string
	 */
	private const APP_ID = 'openregister';

	/**
	 * Audit action recorded on every detection flag.
	 *
	 * @var string
	 */
	public const AUDIT_ACTION = 'dpia.detected';

	/**
	 * Object read/write path.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Active-pack resolution per jurisdiction.
	 *
	 * @var DsarPolicyPackResolverInterface
	 */
	private readonly DsarPolicyPackResolverInterface $packResolver;

	/**
	 * Pure grouping/threshold engine.
	 *
	 * @var DpiaPatternDetectorInterface
	 */
	private readonly DpiaPatternDetectorInterface $detectionService;

	/**
	 * Immutable detection audit rows.
	 *
	 * @var ObjectAuditRecorderInterface
	 */
	private readonly ObjectAuditRecorderInterface $auditRecorder;

	/**
	 * AppConfig, taken from the ConfiguredJobRuntime.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * Logger, taken from the ConfiguredJobRuntime.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param ConfiguredJobRuntime $runtime The job runtime: scheduler clock, app settings and run log.
	 * @param DsarDpiaDetectionServices $services Object path, policy packs, pattern detector and audit trail.
	 */
	public function __construct(
		ConfiguredJobRuntime $runtime,
		DsarDpiaDetectionServices $services,
	) {
		$this->logger = $runtime->logger;
		$this->appConfig = $runtime->appConfig;
		$this->objectService = $services->objectService;
		$this->packResolver = $services->packResolver;
		$this->detectionService = $services->detectionService;
		$this->auditRecorder = $services->auditRecorder;
		parent::__construct(time: $runtime->time);
		$this->setInterval(seconds: self::RUN_INTERVAL_SECONDS);

	}//end __construct()

	/**
	 * Drive the DPIA detection sweep.
	 *
	 * @param mixed $argument Job arguments (unused for recurring jobs).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 *
	 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-dpia-detection/spec.md
	 *   (Scenario: Threshold crossing flags the group)
	 */
	#[\Override]
	protected function run($argument): void {
		if ($this->isEnabled() === false) {
			$this->logger->info(
				message: '[DsarDpiaDetectionJob] detection disabled (dsar_dpia_detection_enabled=false), skipping',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return;
		}

		$this->sweep();

	}//end run()

	/**
	 * Run one detection pass and log its outcome; a failure is logged, never thrown.
	 *
	 * @return void
	 */
	private function sweep(): void {
		try {
			$this->logSummary(summary: $this->detect());
		} catch (\Throwable $e) {
			$this->logger->error(
				message: '[DsarDpiaDetectionJob] detection failed: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end sweep()

	/**
	 * Whether the operator left the sweep enabled (default: true).
	 *
	 * @return bool True when detection should run.
	 */
	private function isEnabled(): bool {
		$value = $this->appConfig->getValueString(
			app: self::APP_ID,
			key: self::CONFIG_KEY_ENABLED,
			default: 'true'
		);

		return filter_var($value, FILTER_VALIDATE_BOOLEAN);
	}//end isEnabled()

	/**
	 * Log a detection summary when it flagged or failed anything.
	 *
	 * @param array<string, int> $summary The detection summary.
	 *
	 * @return void
	 */
	private function logSummary(array $summary): void {
		if ($summary['flagged'] === 0 && $summary['errors'] === 0) {
			return;
		}

		$this->logger->info(
			message: '[DsarDpiaDetectionJob] detection complete',
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $summary)
		);
	}//end logSummary()

	/**
	 * Run one detection pass: partition cases by jurisdiction, detect per
	 * active pack, flag unflagged members of triggering groups.
	 *
	 * @return array{cases: int, partitions: int, groupsTriggered: int, flagged: int, errors: int} Detection summary.
	 *
	 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-dpia-detection/spec.md
	 *   (Scenario: Re-runs are idempotent)
	 */
	private function detect(): array {
		$now = new DateTimeImmutable();
		$cases = $this->loadCases();
		$summary = ['cases' => count($cases), 'partitions' => 0, 'groupsTriggered' => 0, 'flagged' => 0, 'errors' => 0];

		foreach ($this->partitionByJurisdiction(cases: $cases) as $partitionCases) {
			$summary['partitions']++;
			$outcome = $this->detectPartition(cases: $partitionCases, now: $now);
			$summary['groupsTriggered'] += $outcome['groupsTriggered'];
			$summary['flagged'] += $outcome['flagged'];
			$summary['errors'] += $outcome['errors'];
		}

		return $summary;
	}//end detect()

	/**
	 * Partition cases by jurisdiction: each partition resolves its own active
	 * pack (jurisdiction is data — grouping across packs with different
	 * thresholds would be ambiguous).
	 *
	 * @param array<int, array<string, mixed>> $cases The case payloads.
	 *
	 * @return array<string, list<array<string, mixed>>> Cases keyed by jurisdiction.
	 */
	private function partitionByJurisdiction(array $cases): array {
		$partitions = [];
		foreach ($cases as $case) {
			$partitions[(string)($case['jurisdiction'] ?? '')][] = $case;
		}

		return $partitions;
	}//end partitionByJurisdiction()

	/**
	 * Detect and flag the triggering groups of one jurisdiction partition.
	 *
	 * Fail-safe: a partition whose pack has no `dpiaDetection` block flags nothing.
	 *
	 * @param list<array<string, mixed>> $cases The partition's cases.
	 * @param DateTimeImmutable          $now   The sweep's reference time.
	 *
	 * @return array{groupsTriggered: int, flagged: int, errors: int} The partition's outcome.
	 */
	private function detectPartition(array $cases, DateTimeImmutable $now): array {
		$outcome = ['groupsTriggered' => 0, 'flagged' => 0, 'errors' => 0];
		$config = $this->detectionConfigFor(case: $cases[0]);
		if ($config === null) {
			return $outcome;
		}

		$groups = $this->detectionService->detect(request: new DpiaDetectionRequest(cases: $cases, config: $config, now: $now));
		return $this->flagGroups(groups: $groups, config: $config, outcome: $outcome);
	}//end detectPartition()

	/**
	 * Flag every triggering group and add the counts to the partition's outcome.
	 *
	 * @param array<int, array<string, mixed>>                       $groups  The triggering groups.
	 * @param array<string, mixed>                                   $config  The pack's detection block.
	 * @param array{groupsTriggered: int, flagged: int, errors: int} $outcome The outcome so far.
	 *
	 * @return array{groupsTriggered: int, flagged: int, errors: int} The partition's outcome.
	 */
	private function flagGroups(array $groups, array $config, array $outcome): array {
		foreach ($groups as $group) {
			$outcome['groupsTriggered']++;
			$flagged = $this->flagGroup(group: $group, config: $config);
			$outcome['flagged'] += $flagged['flagged'];
			$outcome['errors'] += $flagged['errors'];
		}

		return $outcome;
	}//end flagGroups()

	/**
	 * The active pack's non-empty `dpiaDetection` block for a case, or null.
	 *
	 * @param array<string, mixed> $case A case of the partition.
	 *
	 * @return array<string, mixed>|null The detection config, or null when there is none.
	 */
	private function detectionConfigFor(array $case): ?array {
		$pack = $this->packResolver->activePackForCase(case: $case, systemContext: true);
		$config = ($pack['dpiaDetection'] ?? null);
		if (is_array($config) === false || $config === []) {
			return null;
		}

		return $config;
	}//end detectionConfigFor()

	/**
	 * Flag every unflagged case of a triggering group (audited write).
	 *
	 * @param array{key: string, count: int, caseUuids: list<string>, unflaggedUuids: list<string>} $group The triggering group.
	 * @param array<string, mixed> $config The pack's `dpiaDetection` block.
	 *
	 * @return array{flagged: int, errors: int} How many cases were flagged and how many failed.
	 *
	 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-dpia-detection/spec.md
	 *   (Scenario: Threshold crossing flags the group)
	 */
	private function flagGroup(array $group, array $config): array {
		$outcome = ['flagged' => 0, 'errors' => 0];
		$auditContext = $this->auditContext(group: $group, config: $config);
		foreach ($group['unflaggedUuids'] as $uuid) {
			$result = $this->tryFlagCase(uuid: $uuid, auditContext: $auditContext);
			if ($result !== null) {
				$outcome[$result]++;
			}
		}

		return $outcome;
	}//end flagGroup()

	/**
	 * Flag one case; a failure is logged and counted, never thrown.
	 *
	 * @param string               $uuid         The case uuid.
	 * @param array<string, mixed> $auditContext The audit row context.
	 *
	 * @return 'flagged'|'errors'|null The outcome counter to raise, or null when the case was skipped.
	 */
	private function tryFlagCase(string $uuid, array $auditContext): ?string {
		try {
			if ($this->flagCase(uuid: $uuid, auditContext: $auditContext) === true) {
				return 'flagged';
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[DsarDpiaDetectionJob] flagging failed for case ' . $uuid . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return 'errors';
		}

		return null;
	}//end tryFlagCase()

	/**
	 * The audit context recorded on every flag of a group.
	 *
	 * @param array{key: string, count: int} $group  The triggering group.
	 * @param array<string, mixed>           $config The pack's `dpiaDetection` block.
	 *
	 * @return array<string, mixed> The audit row context.
	 */
	private function auditContext(array $group, array $config): array {
		return [
			'rule' => 'dpia-pattern-detection',
			'groupKey' => $group['key'],
			'windowDays' => (int)($config['windowDays'] ?? 0),
			'threshold' => (int)($config['threshold'] ?? 0),
			'count' => $group['count'],
		];
	}//end auditContext()

	/**
	 * Set `dpiaRequired` on one case and audit it, unless it is gone or already flagged.
	 *
	 * A case that is gone or raced with a manual flag is never re-written.
	 *
	 * @param string               $uuid         The case uuid.
	 * @param array<string, mixed> $auditContext The audit row context.
	 *
	 * @return bool True when the case was flagged.
	 */
	private function flagCase(string $uuid, array $auditContext): bool {
		$entity = $this->findCase(uuid: $uuid);
		$data = ($entity?->getObject() ?? []);
		if ($entity === null || ($data['dpiaRequired'] ?? false) === true) {
			return false;
		}

		$data['dpiaRequired'] = true;
		$saved = $this->saveCase(data: $data, uuid: (string) $entity->getUuid());
		$this->auditRecorder->writeObjectEvent(new ObjectAuditEntry(object: $saved, action: self::AUDIT_ACTION, context: $auditContext));

		return true;
	}//end flagCase()

	/**
	 * Find one case in system scope, as a lookup (not a read audit).
	 *
	 * @param string $uuid The case uuid.
	 *
	 * @return ObjectEntity|null The case, or null when it is gone or has no uuid to be written under.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function findCase(string $uuid): ?ObjectEntity {
		$entity = (new WriteCause())->asLookup(fn () => $this->objectService->find(
			id: $uuid,
			options: new ObjectFindOptions(register: CaseObjectAccessorInterface::REGISTER_SLUG, schema: CaseObjectAccessorInterface::SCHEMA_SLUG),
			_rbac: false,
			_multitenancy: false
		));
		if ($entity === null || (string) $entity->getUuid() === '') {
			return null;
		}

		return $entity;
	}//end findCase()

	/**
	 * Save a case payload in system scope.
	 *
	 * @param array<string, mixed> $data The case payload.
	 * @param string               $uuid The case uuid.
	 *
	 * @return ObjectEntity The saved case.
	 */
	private function saveCase(array $data, string $uuid): ObjectEntity {
		return $this->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: CaseObjectAccessorInterface::REGISTER_SLUG, schema: CaseObjectAccessorInterface::SCHEMA_SLUG),
				uuid: $uuid
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveCase()

	/**
	 * Load every DSAR case payload (system scope), with the object uuid
	 * injected as `@uuid` for the pure detection service.
	 *
	 * @return array<int, array<string, mixed>> The case payloads.
	 */
	private function loadCases(): array {
		$cases = [];
		foreach ($this->fetchCaseRows() as $row) {
			$case = $this->toCasePayload(row: $row);
			if ($case !== null) {
				$cases[] = $case;
			}
		}

		return $cases;
	}//end loadCases()

	/**
	 * Every DSAR case row in system scope; none when enumeration fails.
	 *
	 * @return array<int, mixed> The case rows.
	 */
	private function fetchCaseRows(): array {
		try {
			return $this->objectService->findAll(
				config: ['filters' => ['register' => CaseObjectAccessorInterface::REGISTER_SLUG, 'schema' => CaseObjectAccessorInterface::SCHEMA_SLUG]],
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[DsarDpiaDetectionJob] case enumeration failed: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}
	}//end fetchCaseRows()

	/**
	 * One case row as a payload with `@uuid`, or null when it has no uuid.
	 *
	 * @param mixed $row An ObjectEntity or a case array.
	 *
	 * @return array<string, mixed>|null The case payload.
	 */
	private function toCasePayload(mixed $row): ?array {
		$row = self::rowOf(row: $row);
		if (is_array($row) === false) {
			return null;
		}

		$uuid = (string)($row['@self']['uuid'] ?? ($row['@self']['id'] ?? ($row['id'] ?? '')));
		if ($uuid === '') {
			return null;
		}

		$row['@uuid'] = $uuid;
		return $row;
	}//end toCasePayload()

	/**
	 * A case row as an array: findAll() hands back ObjectEntity rows, whose case
	 * is their data and uuid. Any other row is returned as it is.
	 *
	 * @param mixed $row An ObjectEntity or a case array.
	 *
	 * @return mixed The row.
	 */
	private static function rowOf(mixed $row): mixed {
		if ($row instanceof ObjectEntity) {
			return [...$row->getObject(), '@self' => ['uuid' => (string)$row->getUuid()]];
		}

		return $row;
	}//end rowOf()
}//end class
