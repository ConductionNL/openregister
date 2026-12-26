<?php

/**
 * ConfigurationFlowTransfer: the flow engine's side of configuration export and import.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Kernel\Contracts\ConfigurationFlowTransferInterface;
use Psr\Log\LoggerInterface;

/**
 * Exports a configuration's flows by uuid and imports `components.flows` entries,
 * for the Configuration area's ExportHandler and ImportHandler.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class ConfigurationFlowTransfer implements ConfigurationFlowTransferInterface {

	/**
	 * Importable string fields and their setters; a null value is stored as null.
	 *
	 * @var array<string, string>
	 */
	private const STRING_FIELDS = [
		'name' => 'setName',
		'description' => 'setDescription',
		'app' => 'setApp',
		'applicationSlug' => 'setApplicationSlug',
		'slug' => 'setSlug',
		'configuration' => 'setConfiguration',
		'trigger' => 'setTrigger',
		'triggerRegister' => 'setTriggerRegister',
		'triggerSchema' => 'setTriggerSchema',
		'cron' => 'setCron',
		'executionMode' => 'setExecutionMode',
		'notes' => 'setNotes',
		'comment' => 'setComment',
	];

	/**
	 * Importable array fields and their setters; a null value is stored as an empty array.
	 *
	 * @var array<string, string>
	 */
	private const ARRAY_FIELDS = [
		'nodes' => 'setNodes',
		'edges' => 'setEdges',
		'annotations' => 'setAnnotations',
		'limits' => 'setLimits',
	];

	/**
	 * Inheritable settings and their setters; null is stored since it means "inherit the instance default".
	 *
	 * @var array<string, string>
	 */
	private const INHERITABLE_FIELDS = [
		'retentionDays' => 'setRetentionDays',
		'auditEnabled' => 'setAuditEnabled',
	];

	/**
	 * The server-written delegation stamp on a trigger node's config.
	 *
	 * Equal to FlowTriggerValidator::CONFIG_DECLARED_BY; spelled out here so
	 * this class depends only on the validator's interface.
	 *
	 * @var string
	 */
	private const DECLARED_BY = 'runAsDeclaredBy';

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface     $flowMapper         Resolves, inserts and updates flows.
	 * @param LoggerInterface         $logger             Logs skipped and failed flows.
	 * @param FlowVersionService|null            $flowVersionService Publishes an imported flow; null leaves it a draft.
	 * @param FlowTriggerValidatorInterface|null $triggerValidator   Checks an imported trigger's `runAs` against the importer's grants.
	 */
	public function __construct(
		private readonly FlowMapperInterface $flowMapper,
		private readonly LoggerInterface $logger,
		private readonly ?FlowVersionService $flowVersionService = null,
		private readonly ?FlowTriggerValidatorInterface $triggerValidator = null,
	) {
	}//end __construct()

	/**
	 * The flows behind the given uuids, keyed by uuid, without instance-specific properties.
	 *
	 * Unlike mappings, a flow has no slug: `uuid` is kept (not stripped) so
	 * the importer can resolve an existing flow on the target instance via
	 * {@see \OCA\OpenRegister\Db\FlowMapper::findByUuid()}.
	 *
	 * A flow that cannot be loaded is logged and left out.
	 *
	 * @param array<int|string, mixed> $flowUuids The uuids a configuration lists.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function exportFlows(array $flowUuids): array {
		$flows = [];
		foreach ($flowUuids as $flowUuid) {
			try {
				$flow = $this->flowMapper->findByUuid($flowUuid);
				$flows[$flow->getUuid()] = $this->exportableFlow(flow: $flow);
			} catch (Exception $e) {
				$this->logger->warning(
					message: '[ExportHandler] Failed to export flow',
					context: ['flowUuid' => $flowUuid, 'error' => $e->getMessage()]
				);
			}
		}

		return $flows;
	}//end exportFlows()

	/**
	 * A flow's serialised form without its instance-specific properties.
	 *
	 * @param Flow $flow The flow to export.
	 *
	 * @return array<string, mixed>
	 */
	private function exportableFlow(Flow $flow): array {
		$flowArray = $flow->jsonSerialize();
		unset($flowArray['id'], $flowArray['owner'], $flowArray['organisation']);

		return $flowArray;
	}//end exportableFlow()

	/**
	 * Import a single flow from configuration data.
	 *
	 * Resolves by UUID, not slug: a flow has no slug field, which is why
	 * {@see self::exportFlows()}
	 * keeps `uuid` rather than stripping it the way exportMappings() does.
	 *
	 * This does NOT version_compare a semver string the way importMapping()
	 * does. A flow's `version` is the TARGET instance's own definition-version
	 * ordinal, derived by {@see FlowVersionService}
	 * from its own version history; an ordinal exported from the source
	 * instance means nothing here and must never be written verbatim. Instead
	 * an existing flow is only touched when its graph actually differs from
	 * the import (reimportFlow() rewrites it regardless) — the same signal
	 * {@see \OCA\OpenRegister\Service\Flow\FlowService::save()} uses to decide
	 * whether a definition changed.
	 *
	 * @param array       $data         The flow data from the JSON config.
	 * @param string|null $owner        The owner stamped on a newly created flow.
	 * @param string|null $organisation The organisation stamped on a newly created flow.
	 *
	 * @return Flow|null The imported flow entity, or null if skipped.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function importFlow(array $data, ?string $owner = null, ?string $organisation = null): ?Flow {
		return $this->importFlowEntry(data: $data, owner: $owner, organisation: $organisation, force: false);
	}//end importFlow()

	/**
	 * Import one flow and re-publish it even when its graph is unchanged (a forced configuration import).
	 *
	 * @param array       $data         The flow data from the JSON config.
	 * @param string|null $owner        The owner stamped on a newly created flow.
	 * @param string|null $organisation The organisation stamped on a newly created flow.
	 *
	 * @return Flow|null The imported flow entity, or null if skipped.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function reimportFlow(array $data, ?string $owner = null, ?string $organisation = null): ?Flow {
		return $this->importFlowEntry(data: $data, owner: $owner, organisation: $organisation, force: true);
	}//end reimportFlow()

	/**
	 * Import one flow; an unchanged graph is left alone unless forced.
	 *
	 * @param array       $data         The flow data from the JSON config.
	 * @param string|null $owner        The owner stamped on a newly created flow.
	 * @param string|null $organisation The organisation stamped on a newly created flow.
	 * @param bool        $force        Re-publish even when the graph is unchanged.
	 *
	 * @return Flow|null The imported flow entity, or null if skipped.
	 */
	private function importFlowEntry(array $data, ?string $owner, ?string $organisation, bool $force): ?Flow {
		$uuid = $this->importedUuid(data: $data);
		if ($uuid === null) {
			return null;
		}

		$existingFlow = $this->findFlowByUuid(uuid: $uuid);
		if ($force === false && $this->flowGraphUnchanged(existing: $existingFlow, data: $data) === true) {
			return $existingFlow;
		}

		$flow = $this->flowToMutate(existingFlow: $existingFlow, uuid: $uuid, owner: $owner, organisation: $organisation);
		$this->applyImportedFlowFields(flow: $flow, data: $data);
		$this->validateImportedTriggers(flow: $flow);
		$flow->setUpdated(new DateTime());

		return $this->publishImportedFlow(flow: $this->persistFlow(flow: $flow, isNew: ($existingFlow === null)));
	}//end importFlowEntry()

	/**
	 * Hold an imported flow's triggers to the same delegation check as a flow saved through the API.
	 *
	 * A bundle can come from a URL, a Git source or an app, so whoever wrote it
	 * is not the administrator who imports it. Any `runAsDeclaredBy` the bundle
	 * carries is dropped first: that stamp is written by the server only, and a
	 * forged one would make the fire-time check skip the grant. The validator
	 * then refuses a `runAs` the importing user holds no grant for, and stamps
	 * the importer when they do. A refusal throws, and the import counts the
	 * flow as skipped.
	 *
	 * @param Flow $flow The imported flow, before it is written.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When a trigger names a user the importer may not act as.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function validateImportedTriggers(Flow $flow): void {
		$nodes = ($flow->getNodes() ?? []);
		$stripped = [];
		foreach ($nodes as $index => $node) {
			$stripped[$index] = $this->withoutDeclaredBy(node: $node);
		}

		if ($stripped !== $nodes) {
			$flow->setNodes($stripped);
		}

		$this->triggerValidator?->validate(flow: $flow);
	}//end validateImportedTriggers()

	/**
	 * One imported node without a delegation stamp in its config.
	 *
	 * @param mixed $node The node as the bundle carried it.
	 *
	 * @return mixed The node, its config's `runAsDeclaredBy` removed.
	 */
	private function withoutDeclaredBy(mixed $node): mixed {
		if (is_array($node) === false || is_array($node['config'] ?? null) === false) {
			return $node;
		}

		unset($node['config'][self::DECLARED_BY]);

		return $node;
	}//end withoutDeclaredBy()

	/**
	 * The trimmed uuid of an imported flow, or null (logged) when it has none.
	 *
	 * @param array $data The flow data from the JSON config.
	 *
	 * @return string|null The uuid, or null to skip the flow.
	 */
	private function importedUuid(array $data): ?string {
		$uuid = trim((string)($data['uuid'] ?? ''));
		if ($uuid !== '') {
			return $uuid;
		}

		$this->logger->warning(
			message: '[ConfigurationFlowTransfer] Flow has no uuid — skipping',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return null;
	}//end importedUuid()

	/**
	 * The flow an import writes fields onto: a fresh one, or the caller's existing one opened for editing.
	 *
	 * Extracted so the create/update branch is two returns rather than an
	 * if/else, the same shape {@see \OCA\OpenRegister\Service\Flow\FlowService::persistFlow()}
	 * uses and for the same reason: the `ElseExpression` rule is on in phpmd.xml.
	 *
	 * @param Flow|null $existingFlow The flow already stored under this uuid, or null to create.
	 * @param string $uuid The uuid a new flow is stamped with; ignored for an existing flow.
	 * @param string|null $owner The owner stamped on a newly created flow.
	 * @param string|null $organisation The organisation stamped on a newly created flow.
	 *
	 * @return Flow The flow to apply imported fields to.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function flowToMutate(?Flow $existingFlow, string $uuid, ?string $owner, ?string $organisation): Flow {
		if ($existingFlow === null) {
			$flow = new Flow();
			$flow->setUuid($uuid);
			$flow->setOwner($owner);
			$flow->setOrganisation($organisation);
			$flow->setCreated(new DateTime());
			return $flow;
		}

		return $this->ensureFlowIsDraft(flow: $existingFlow);
	}//end flowToMutate()

	/**
	 * Insert a new flow, or update the existing one.
	 *
	 * @param Flow $flow The flow to write.
	 * @param bool $isNew True to insert, false to update.
	 *
	 * @return Flow The stored flow, as the mapper returned it.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors FlowService::persistFlow(); see its docblock.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function persistFlow(Flow $flow, bool $isNew): Flow {
		if ($isNew === true) {
			return $this->flowMapper->insert(entity: $flow);
		}

		return $this->flowMapper->update(entity: $flow);
	}//end persistFlow()

	/**
	 * Resolve an existing flow by uuid, or null when there is none.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return Flow|null The flow, or null when not found.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function findFlowByUuid(string $uuid): ?Flow {
		try {
			return $this->flowMapper->findByUuid(uuid: $uuid);
		} catch (Exception $e) {
			$this->logger->debug(
				message: '[ConfigurationFlowTransfer] No existing flow for uuid, will create new',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end findFlowByUuid()

	/**
	 * Whether an existing flow's graph already matches the imported data.
	 *
	 * Compares the same four keys {@see \OCA\OpenRegister\Service\Flow\FlowService}'s
	 * own `graphSignature()` compares, so "nothing to do" here means the same
	 * thing it means on the authoring API.
	 *
	 * @param Flow|null $existing The stored flow, or null when there is none.
	 * @param array     $data     The imported flow data.
	 *
	 * @return bool True when a stored flow exists and its graph is unchanged.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function flowGraphUnchanged(?Flow $existing, array $data): bool {
		if ($existing === null) {
			return false;
		}

		$existingGraph = [
			'nodes' => $existing->getNodes(),
			'edges' => $existing->getEdges(),
			'limits' => $existing->getLimits(),
			'executionMode' => $existing->getExecutionMode(),
		];

		return $this->graphSignature(graph: $existingGraph) === $this->graphSignature(graph: $data);
	}//end flowGraphUnchanged()

	/**
	 * The comparable signature of a flow graph: nodes, edges, limits and execution mode.
	 *
	 * @param array $graph The graph keys; a missing or null key takes its default.
	 *
	 * @return string The JSON signature.
	 */
	private function graphSignature(array $graph): string {
		return (string)json_encode([
			'nodes' => (array)($graph['nodes'] ?? []),
			'edges' => (array)($graph['edges'] ?? []),
			'limits' => (array)($graph['limits'] ?? []),
			'executionMode' => (string)($graph['executionMode'] ?? Flow::MODE_ASYNC),
		]);
	}//end graphSignature()

	/**
	 * Open a draft on a published flow so its definition can be edited.
	 *
	 * A flow already on a draft head is left alone: calling createDraft()
	 * again would open a second draft layer on top of unpublished changes
	 * instead of editing them.
	 *
	 * @param Flow $flow The flow to prepare for editing.
	 *
	 * @return Flow The flow, with a draft head.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function ensureFlowIsDraft(Flow $flow): Flow {
		if ($flow->getLifecycleStatus() === FlowVersion::STATUS_DRAFT) {
			return $flow;
		}

		if ($this->flowVersionService === null) {
			$flow->setLifecycleStatus(FlowVersion::STATUS_DRAFT);
			return $flow;
		}

		try {
			$this->flowVersionService->createDraft(flow: $flow);
		} catch (\Throwable $e) {
			$this->warn(message: 'Could not open a draft for flow "' . $flow->getUuid() . '": ' . $e->getMessage());
		}

		return $flow;
	}//end ensureFlowIsDraft()

	/**
	 * Copy the importable fields from JSON config data onto a flow.
	 *
	 * Mirrors {@see \OCA\OpenRegister\Service\Flow\FlowService}'s own
	 * `applyEditableFields()` allowlist, plus `app` and `annotations` (graph
	 * metadata an import needs to carry that the authoring API does not
	 * expose as an edit). `owner`, `organisation` and `uuid` are deliberately
	 * absent here too — they are set once, on creation, in importFlow().
	 *
	 * @param Flow $flow The flow to mutate.
	 * @param array $data The imported flow data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function applyImportedFlowFields(Flow $flow, array $data): void {
		foreach (array_intersect_key(self::STRING_FIELDS, $data) as $key => $setter) {
			$flow->$setter($this->nullableString(value: $data[$key]));
		}

		foreach (array_intersect_key(self::ARRAY_FIELDS, $data) as $key => $setter) {
			$flow->$setter((array)($data[$key] ?? []));
		}

		if (array_key_exists('enabled', $data) === true) {
			$flow->setEnabled((bool)$data['enabled']);
		}

		// Mirrors FlowService::applyInheritableSettings(): null is stored, not
		// skipped, since it means "inherit the instance default" rather than
		// "field absent".
		foreach (array_intersect_key(self::INHERITABLE_FIELDS, $data) as $key => $setter) {
			$flow->$setter($this->inheritableValue(key: $key, value: $data[$key]));
		}
	}//end applyImportedFlowFields()

	/**
	 * A raw string field as a string, keeping null.
	 *
	 * @param mixed $value The imported value.
	 *
	 * @return string|null The value cast to string, or null.
	 */
	private function nullableString(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end nullableString()

	/**
	 * An inheritable setting cast for its setter, keeping null: retention is at least one day.
	 *
	 * @param string $key   The setting key (see INHERITABLE_FIELDS).
	 * @param mixed  $value The imported value.
	 *
	 * @return int|bool|null The cast value, or null to inherit the instance default.
	 */
	private function inheritableValue(string $key, mixed $value): int|bool|null {
		if ($value === null) {
			return null;
		}

		if ($key === 'retentionDays') {
			return max(1, (int)$value);
		}

		return (bool)$value;
	}//end inheritableValue()

	/**
	 * Publish an imported flow's draft head through the validated publish path.
	 *
	 * A flow the publish guard refuses (a dead-end node, or any other refusal)
	 * stays a draft and the reason is logged; an import never marks a flow
	 * published past that guard.
	 *
	 * This is the one import that publishes on purpose: it installs the flows
	 * an app ships in its register configuration, and those must be live after
	 * install. A user-driven import (upload, paste, package) lands drafts only.
	 *
	 * @param Flow $flow The flow to publish.
	 *
	 * @return Flow The flow, published when the guard accepts it, otherwise still a draft.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function publishImportedFlow(Flow $flow): Flow {
		if ($this->flowVersionService === null) {
			return $flow;
		}

		try {
			$this->flowVersionService->publish(flow: $flow);
		} catch (FlowLifecycleRefused $e) {
			$this->warnPublishRefused(flow: $flow, refusal: $e);
		} catch (\Throwable $e) {
			$this->warn(message: 'Publishing imported flow "' . $flow->getUuid() . '" failed: ' . $e->getMessage());
		}

		return $flow;
	}//end publishImportedFlow()

	/**
	 * Log that the publish guard refused an imported flow, which stays a draft.
	 *
	 * @param Flow                 $flow    The imported flow.
	 * @param FlowLifecycleRefused $refusal The guard's refusal.
	 *
	 * @return void
	 */
	private function warnPublishRefused(Flow $flow, FlowLifecycleRefused $refusal): void {
		$this->warn(
			message: 'Imported flow "' . $flow->getUuid() . '" stays a draft; publish refused: ' . $refusal->getMessage(),
			context: ['reason' => $refusal->getReason()]
		);
	}//end warnPublishRefused()

	/**
	 * Log a warning under this class's prefix.
	 *
	 * @param string               $message The message, without prefix.
	 * @param array<string, mixed> $context Extra log context.
	 *
	 * @return void
	 */
	private function warn(string $message, array $context = []): void {
		$this->logger->warning(
			message: '[ConfigurationFlowTransfer] ' . $message,
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context)
		);
	}//end warn()
}//end class
