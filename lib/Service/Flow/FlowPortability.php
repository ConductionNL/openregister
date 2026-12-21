<?php

/**
 * FlowPortability: export flows, preview an import, and import it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Moves flows between instances and organisations through the API.
 *
 * Every read and write goes through {@see FlowService} as the calling user,
 * so organisation scoping, ownership, node rights and trigger validation
 * apply exactly as they do to an author. An import never publishes: a new
 * flow arrives as a disabled draft, and a changed graph on a published flow
 * becomes a new draft version next to the published one, for an
 * administrator to publish.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowPortableDocument and FlowWebhookTokens are stateless helpers of pure functions.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) An import meets the flow service, the versioning, the matcher,
 * the document format, the listing query and the version and flow types in one place; splitting it moves the
 * coupling to a caller rather than removing it.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
class FlowPortability {

	public const ACTION_CREATE = 'create';
	public const ACTION_UPDATE = 'update';
	public const ACTION_UNCHANGED = 'unchanged';
	public const ACTION_FAILED = 'failed';

	public const DRAFT_NEW = 'new';
	public const DRAFT_EXISTING = 'existing';

	/**
	 * The most flows one export reads when it selects by configuration.
	 */
	private const EXPORT_LIMIT = 1000;

	/**
	 * The report fields an entry starts with after its index, name, app and slug.
	 */
	private const BLANK_REPORT = [
		'uuid' => null,
		'matchedBy' => null,
		'action' => self::ACTION_CREATE,
		'changes' => [],
		'lifecycleStatus' => null,
		'draft' => null,
		'draftVersion' => null,
		'needsPublish' => true,
		'message' => null,
	];

	/**
	 * The summary before any flow is counted.
	 */
	private const EMPTY_SUMMARY = [
		self::ACTION_CREATE => 0,
		self::ACTION_UPDATE => 0,
		self::ACTION_UNCHANGED => 0,
		self::ACTION_FAILED => 0,
		'needsPublish' => 0,
	];

	/**
	 * Constructor.
	 *
	 * @param FlowService                 $flows    Reads and writes flows as the caller.
	 * @param FlowVersionServiceInterface $versions Opens a draft version on a published flow.
	 * @param FlowImportMatcher           $matcher    Matches an imported flow to one of the caller's flows.
	 * @param LoggerInterface             $logger     Logs what an import did.
	 * @param FlowReferences              $references Writes the flows a step names as their slugs on export.
	 */
	public function __construct(
		private readonly FlowService $flows,
		private readonly FlowVersionServiceInterface $versions,
		private readonly FlowImportMatcher $matcher,
		private readonly LoggerInterface $logger,
		private readonly FlowReferences $references,
	) {
	}//end __construct()

	/**
	 * The export document of the named flows, or of one configuration's flows.
	 *
	 * @param list<string> $uuids         The flows to export; may be empty when a configuration is named.
	 * @param string|null  $configuration The configuration whose flows to export.
	 *
	 * @return array<string, mixed> The document.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When a named flow does not exist or is not the caller's.
	 * @throws InvalidArgumentException When neither flows nor a configuration is named.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-exports-flows-through-the-api
	 */
	public function export(array $uuids, ?string $configuration=null): array {
		$configuration = trim((string)$configuration);
		if ($uuids === [] && $configuration === '') {
			throw new InvalidArgumentException('Name the flows to export, or a configuration.');
		}

		$selected = array_replace($this->namedFlows(uuids: $uuids), $this->configurationFlows(configuration: $configuration));
		$portable = [];
		foreach ($selected as $flow) {
			$portable[] = $this->portableEntry(flow: $flow);
		}

		return FlowPortableDocument::wrap(flows: $portable);
	}//end export()

	/**
	 * The named flows, keyed by uuid.
	 *
	 * @param list<string> $uuids The flows to export.
	 *
	 * @return array<string, Flow>
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When a named flow does not exist or is not the caller's.
	 */
	private function namedFlows(array $uuids): array {
		$selected = [];
		foreach ($uuids as $uuid) {
			$flow = $this->flows->find(uuid: (string)$uuid);
			$selected[(string)$flow->getUuid()] = $flow;
		}

		return $selected;
	}//end namedFlows()

	/**
	 * The flows of one configuration, keyed by uuid; none when no configuration is named.
	 *
	 * @param string $configuration The configuration, or an empty string.
	 *
	 * @return array<string, Flow>
	 */
	private function configurationFlows(string $configuration): array {
		if ($configuration === '') {
			return [];
		}

		$selected = [];
		$query = new ListQuery(limit: self::EXPORT_LIMIT, offset: 0, filters: ['configuration' => $configuration]);
		foreach ($this->flows->listFlows(query: $query) as $flow) {
			$selected[(string)$flow->getUuid()] = $flow;
		}

		return $selected;
	}//end configurationFlows()

	/**
	 * One flow in portable form, its flow references written as slugs.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return array<string, mixed>
	 */
	private function portableEntry(Flow $flow): array {
		$entry = FlowPortableDocument::fromFlow(flow: $flow);
		$entry['nodes'] = $this->references->asSlugs(nodes: (array)$entry['nodes'], from: $flow);

		return $entry;
	}//end portableEntry()

	/**
	 * What an import would do with each flow, writing nothing.
	 *
	 * @param mixed       $document      The import document.
	 * @param string|null $configuration A configuration every imported flow is made a member of.
	 *
	 * @return array{flows: list<array<string, mixed>>, summary: array<string, int>}
	 *
	 * @throws InvalidArgumentException When the document is not a flow document.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
	 */
	public function preview(mixed $document, ?string $configuration=null): array {
		$report = [];
		foreach (FlowPortableDocument::flowsOf(document: $document) as $index => $entry) {
			$entry = $this->withConfiguration(entry: $entry, configuration: $configuration);
			$report[] = $this->planned(index: $index, entry: $entry)['report'];
		}

		return ['flows' => $report, 'summary' => self::summary(report: $report)];
	}//end preview()

	/**
	 * Import a document: create the new flows and put each changed graph on a draft.
	 *
	 * A flow that cannot be written is reported as failed; the others are still imported.
	 *
	 * @param mixed       $document      The import document.
	 * @param string|null $configuration A configuration every imported flow is made a member of.
	 *
	 * @return array{flows: list<array<string, mixed>>, summary: array<string, int>}
	 *
	 * @throws InvalidArgumentException When the document is not a flow document.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-import-onto-a-published-flow-becomes-a-new-draft-version
	 */
	public function import(mixed $document, ?string $configuration=null): array {
		$report = [];
		foreach (FlowPortableDocument::flowsOf(document: $document) as $index => $entry) {
			$entry = $this->withConfiguration(entry: $entry, configuration: $configuration);
			$plan = $this->planned(index: $index, entry: $entry);
			$report[] = $this->applied(plan: $plan, entry: $entry);
		}

		return ['flows' => $report, 'summary' => self::summary(report: $report)];
	}//end import()

	/**
	 * The entry with the configuration it is imported into, when one is named.
	 *
	 * @param array<string, mixed> $entry         The imported flow.
	 * @param string|null          $configuration The configuration, or null to keep the entry's own.
	 *
	 * @return array<string, mixed>
	 */
	private function withConfiguration(array $entry, ?string $configuration): array {
		if (trim((string)$configuration) !== '') {
			$entry['configuration'] = trim((string)$configuration);
		}

		return $entry;
	}//end withConfiguration()

	/**
	 * Match one imported flow and decide what an import does with it.
	 *
	 * @param int                  $index The entry's position in the document.
	 * @param array<string, mixed> $entry The imported flow.
	 *
	 * @return array{report: array<string, mixed>, flow: Flow|null}
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-import-matches-a-flow-by-uuid-then-by-app-and-slug
	 */
	private function planned(int $index, array $entry): array {
		$report = $this->initialReport(index: $index, entry: $entry);
		try {
			[$flow, $matchedBy] = $this->matched(report: $report, entry: $entry);
		} catch (InvalidArgumentException $e) {
			return ['report' => self::failed(report: $report, message: $e->getMessage()), 'flow' => null];
		}

		if ($flow === null) {
			return ['report' => $this->creating(report: $report, entry: $entry), 'flow' => null];
		}

		$report['matchedBy'] = $matchedBy;
		$report['changes'] = $this->changesOf(flow: $flow, entry: $entry);

		return ['report' => $this->classified(report: $report, flow: $flow), 'flow' => $flow];
	}//end planned()

	/**
	 * The report an entry starts with: its position, name, app and slug, planned as a create.
	 *
	 * @param int                  $index The entry's position in the document.
	 * @param array<string, mixed> $entry The imported flow.
	 *
	 * @return array<string, mixed>
	 */
	private function initialReport(int $index, array $entry): array {
		$head = [
			'index' => $index,
			'name' => (string)($entry['name'] ?? ''),
			'app' => $this->matcher->appOf(entry: $entry),
			'slug' => $this->matcher->slugOf(entry: $entry),
		];

		return array_merge($head, self::BLANK_REPORT);
	}//end initialReport()

	/**
	 * The caller's flow an entry matches, and how; the flow is null when the entry is new.
	 *
	 * @param array<string, mixed> $report The report so far, holding the entry's app and slug.
	 * @param array<string, mixed> $entry  The imported flow.
	 *
	 * @return array{0: Flow|null, 1: string|null}
	 *
	 * @throws InvalidArgumentException When the entry cannot be imported or matches ambiguously.
	 */
	private function matched(array $report, array $entry): array {
		$problem = self::invalid(entry: $entry);
		if ($problem !== null) {
			throw new InvalidArgumentException($problem);
		}

		return $this->matcher->match(entry: $entry, slug: $report['slug'], app: $report['app']);
	}//end matched()

	/**
	 * The report of a new flow: created as version 1 of a draft.
	 *
	 * @param array<string, mixed> $report The report so far.
	 * @param array<string, mixed> $entry  The imported flow.
	 *
	 * @return array<string, mixed>
	 */
	private function creating(array $report, array $entry): array {
		$report['uuid'] = $this->matcher->creatableUuid(entry: $entry);
		$report['lifecycleStatus'] = FlowVersion::STATUS_DRAFT;
		$report['draft'] = self::DRAFT_NEW;
		$report['draftVersion'] = 1;

		return $report;
	}//end creating()

	/**
	 * What differs between a matched flow and the entry: `graph` first when the graph changed, then the metadata fields.
	 *
	 * @param Flow                 $flow  The matched flow.
	 * @param array<string, mixed> $entry The imported flow.
	 *
	 * @return list<string>
	 */
	private function changesOf(Flow $flow, array $entry): array {
		$changes = FlowPortableDocument::changedMetadata(flow: $flow, entry: $entry);
		$stored = $this->comparableSignature(entry: FlowPortableDocument::fromFlow(flow: $flow), flow: $flow);
		if ($this->comparableSignature(entry: $entry, flow: $flow) !== $stored) {
			array_unshift($changes, 'graph');
		}

		return $changes;
	}//end changesOf()

	/**
	 * The report of a matched flow: unchanged, a metadata update, or a graph change on a draft.
	 *
	 * @param array<string, mixed> $report The report so far, holding how it matched and what changed.
	 * @param Flow                 $flow   The matched flow.
	 *
	 * @return array<string, mixed>
	 */
	private function classified(array $report, Flow $flow): array {
		$report['uuid'] = (string)$flow->getUuid();
		$report['lifecycleStatus'] = $flow->getLifecycleStatus();
		$report['needsPublish'] = false;
		if ($report['changes'] === []) {
			$report['action'] = self::ACTION_UNCHANGED;
			return $report;
		}

		$report['action'] = self::ACTION_UPDATE;
		if (in_array('graph', $report['changes'], true) === false) {
			return $report;
		}

		$report['needsPublish'] = true;

		return $this->onDraft(report: $report, flow: $flow);
	}//end classified()

	/**
	 * The report of a graph change: onto the flow's own draft, or onto a new draft version after its highest.
	 *
	 * @param array<string, mixed> $report The report so far.
	 * @param Flow                 $flow   The matched flow.
	 *
	 * @return array<string, mixed>
	 */
	private function onDraft(array $report, Flow $flow): array {
		if ($flow->getLifecycleStatus() === FlowVersion::STATUS_DRAFT) {
			$report['draft'] = self::DRAFT_EXISTING;
			$report['draftVersion'] = (int)$flow->getVersion();
			return $report;
		}

		$report['draft'] = self::DRAFT_NEW;
		$report['draftVersion'] = ($this->highestVersion(flow: $flow) + 1);

		return $report;
	}//end onDraft()

	/**
	 * The graph signature with every flow reference written as a slug, so a uuid and the slug of the same flow compare equal.
	 *
	 * @param array<string, mixed> $entry A flow in portable form.
	 * @param Flow                 $flow  The matched flow, whose organisation the references are read in.
	 *
	 * @return string
	 */
	private function comparableSignature(array $entry, Flow $flow): string {
		$entry['nodes'] = $this->references->asSlugs(nodes: (array)($entry['nodes'] ?? []), from: $flow);

		return FlowPortableDocument::graphSignature(entry: $entry);
	}//end comparableSignature()

	/**
	 * Carry out one planned entry.
	 *
	 * @param array{report: array<string, mixed>, flow: Flow|null} $plan  The plan.
	 * @param array<string, mixed>                                 $entry The imported flow.
	 *
	 * @return array<string, mixed> The report, with the stored uuid, or failed with the reason.
	 */
	private function applied(array $plan, array $entry): array {
		$report = $plan['report'];
		if (in_array($report['action'], [self::ACTION_FAILED, self::ACTION_UNCHANGED], true) === true) {
			return $report;
		}

		$data = self::importable(entry: $entry);
		try {
			$stored = $this->written(plan: $plan, data: $data);
		} catch (Throwable $e) {
			$this->logFailure(report: $report, error: $e);
			return self::failed(report: $report, message: $e->getMessage());
		}

		return self::storedReport(report: $report, stored: $stored);
	}//end applied()

	/**
	 * The fields an import writes, without the uuid.
	 *
	 * @param array<string, mixed> $entry The imported flow.
	 *
	 * @return array<string, mixed>
	 */
	private static function importable(array $entry): array {
		$data = FlowPortableDocument::writable(entry: $entry);
		unset($data['uuid']);

		return $data;
	}//end importable()

	/**
	 * Log that one flow was not imported.
	 *
	 * @param array<string, mixed> $report The flow's report.
	 * @param Throwable            $error  Why.
	 *
	 * @return void
	 */
	private function logFailure(array $report, Throwable $error): void {
		$this->logger->warning(
			message: '[FlowPortability] Flow "' . $report['name'] . '" was not imported: ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'index' => $report['index']]
		);
	}//end logFailure()

	/**
	 * The report with what was stored: the uuid, slug, status and, on a draft, its version.
	 *
	 * @param array<string, mixed> $report The report.
	 * @param Flow                 $stored The stored flow.
	 *
	 * @return array<string, mixed>
	 */
	private static function storedReport(array $report, Flow $stored): array {
		$report['uuid'] = (string)$stored->getUuid();
		$report['slug'] = (string)$stored->getSlug();
		$report['lifecycleStatus'] = $stored->getLifecycleStatus();
		if ($report['draft'] !== null) {
			$report['draftVersion'] = (int)$stored->getVersion();
		}

		return $report;
	}//end storedReport()

	/**
	 * Write one entry: create it disabled, or update the matched flow, on a new draft when its graph changes while published.
	 *
	 * An existing flow keeps its enabled state; its webhook nodes keep their address tokens.
	 *
	 * @param array{report: array<string, mixed>, flow: Flow|null} $plan The plan.
	 * @param array<string, mixed>                                 $data The writable fields, without uuid.
	 *
	 * @return Flow The stored flow.
	 */
	private function written(array $plan, array $data): Flow {
		if ($plan['flow'] === null) {
			return $this->createdFlow(report: $plan['report'], data: $data);
		}

		return $this->updatedFlow(plan: $plan, data: $data);
	}//end written()

	/**
	 * Create a new flow, disabled, under the uuid the plan chose.
	 *
	 * @param array<string, mixed> $report The plan's report.
	 * @param array<string, mixed> $data   The writable fields, without uuid.
	 *
	 * @return Flow The stored flow.
	 */
	private function createdFlow(array $report, array $data): Flow {
		$data['enabled'] = false;
		if ($report['uuid'] !== null) {
			$data['uuid'] = $report['uuid'];
		}

		return $this->flows->save(data: $data);
	}//end createdFlow()

	/**
	 * Update the matched flow, opening a new draft first when the plan asks for one; webhook nodes keep their tokens.
	 *
	 * @param array{report: array<string, mixed>, flow: Flow} $plan The plan.
	 * @param array<string, mixed>                            $data The writable fields, without uuid.
	 *
	 * @return Flow The stored flow.
	 */
	private function updatedFlow(array $plan, array $data): Flow {
		$flow = $plan['flow'];
		if (array_key_exists('nodes', $data) === true) {
			$data['nodes'] = FlowWebhookTokens::carryTokens(nodes: (array)$data['nodes'], stored: ($flow->getNodes() ?? []));
		}

		if ($plan['report']['draft'] === self::DRAFT_NEW) {
			$this->versions->createDraft(flow: $flow);
		}

		return $this->flows->save(data: $data, uuid: (string)$flow->getUuid());
	}//end updatedFlow()

	/**
	 * The highest version number the flow has had.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return int
	 */
	private function highestVersion(Flow $flow): int {
		$highest = (int)$flow->getVersion();
		foreach ($this->versions->versionsOf(flowUuid: (string)$flow->getUuid()) as $version) {
			$highest = max($highest, (int)$version->getVersion());
		}

		return $highest;
	}//end highestVersion()

	/**
	 * Why an entry cannot be imported at all, or null.
	 *
	 * @param array<string, mixed> $entry The imported flow.
	 *
	 * @return string|null
	 */
	private static function invalid(array $entry): ?string {
		if (trim((string)($entry['name'] ?? '')) === '') {
			return 'A flow needs a name.';
		}

		foreach (['nodes', 'edges'] as $list) {
			if (self::notAList(entry: $entry, key: $list) === true) {
				return 'A flow\'s ' . $list . ' must be a list.';
			}
		}

		return null;
	}//end invalid()

	/**
	 * Whether the entry holds the key with a value that is not a list.
	 *
	 * @param array<string, mixed> $entry The imported flow.
	 * @param string               $key   The key.
	 *
	 * @return bool
	 */
	private static function notAList(array $entry, string $key): bool {
		return array_key_exists($key, $entry) === true && is_array($entry[$key]) === false;
	}//end notAList()

	/**
	 * The report marked failed with a reason.
	 *
	 * @param array<string, mixed> $report  The report.
	 * @param string               $message Why.
	 *
	 * @return array<string, mixed>
	 */
	private static function failed(array $report, string $message): array {
		$report['action'] = self::ACTION_FAILED;
		$report['message'] = $message;
		$report['needsPublish'] = false;
		$report['draft'] = null;
		$report['draftVersion'] = null;

		return $report;
	}//end failed()

	/**
	 * The counts per action, and how many flows wait on a publish.
	 *
	 * @param list<array<string, mixed>> $report The per-flow reports.
	 *
	 * @return array<string, int>
	 */
	private static function summary(array $report): array {
		$summary = self::EMPTY_SUMMARY;
		foreach ($report as $flow) {
			$summary[$flow['action']]++;
			if ($flow['needsPublish'] === true) {
				$summary['needsPublish']++;
			}
		}

		return $summary;
	}//end summary()
}//end class
