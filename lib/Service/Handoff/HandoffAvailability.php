<?php

/**
 * HandoffAvailability — the handoffs an object can take, and their state.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use OCA\OpenRegister\Db\HandoffQueueEntry;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\HandoffException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\WriteCause;

/**
 * One availability record per declared handoff of an object: `available`,
 * `unavailable` or `queued`. Built by HandoffService, which also loads the
 * source of an execute() through loadSource().
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 *   (Requirement: Handoff REST surface)
 */
final class HandoffAvailability {
	/**
	 * Bundle what the availability list reads.
	 *
	 * @param HandoffObjectAccess $objects      The source object and its schema, under the caller's RBAC.
	 * @param HandoffBindings     $bindings     The provider schema of a kind.
	 * @param HandoffLedger       $ledger       The parked queue entries.
	 * @param HandoffDeclarations $declarations The handoffs a schema declares.
	 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function __construct(
		private readonly HandoffObjectAccess $objects,
		private readonly HandoffBindings $bindings,
		private readonly HandoffLedger $ledger,
		private readonly HandoffDeclarations $declarations,
	) {
	}//end __construct()

	/**
	 * Report handoff availability for one object, loaded under the caller's RBAC.
	 *
	 * @param HandoffSourceRef $ref The register and schema (slug or id) and the object id/uuid.
	 *
	 * @return array<int, array<string, mixed>> One availability record per declared handoff.
	 *
	 * @throws \Exception When the object cannot be read by the caller.
	 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Requirement: Handoff REST surface)
	 */
	public function listAvailability(HandoffSourceRef $ref): array {
		return $this->availabilityOf(source: $this->loadSource(ref: $ref));
	}//end listAvailability()

	/**
	 * Load a source object under the caller's RBAC (read guard, ADR-005).
	 *
	 * @param HandoffSourceRef $ref The source object as the caller names it.
	 *
	 * @return ObjectEntity The source object.
	 *
	 * @throws HandoffException When the object does not exist.
	 * @throws \Exception       When the object cannot be read by the caller.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) WriteCause is a request-wide frame stack every writer shares by design; an injected instance would split it.
	 */
	public function loadSource(HandoffSourceRef $ref): ObjectEntity {
		$source = (new WriteCause())->asLookup(fn () => $this->objects->objectService->find(
			id: $ref->id,
			options: new ObjectFindOptions(register: $ref->register, schema: $ref->schema)
		));
		if ($source === null) {
			throw new HandoffException(errorCode: HandoffException::NOT_DECLARED, message: 'Object not found.');
		}

		return $source;
	}//end loadSource()

	/**
	 * One availability record per handoff the source's schema declares.
	 *
	 * @param ObjectEntity $source The source object.
	 *
	 * @return array<int, array<string, mixed>> One availability record per declared handoff.
	 */
	private function availabilityOf(ObjectEntity $source): array {
		$sourceSchema = $this->objects->schemaMapper->find(id: (string)$source->getSchema());
		$entries = $this->declarations->all(schema: $sourceSchema);
		$parked = $this->parkedByHandoffId(source: $source);

		$availability = [];
		foreach ($entries as $entry) {
			$record = $this->declaredRecord(entry: $entry);
			$handoffId = $record['id'];
			if (isset($parked[$handoffId]) === true) {
				$availability[] = $record + ['state' => 'queued', 'queueEntry' => $parked[$handoffId]->jsonSerialize()];
				continue;
			}

			$availability[] = $record + $this->providerState(kindUri: $record['targetSemanticType'], source: $source);
		}

		return $availability;
	}//end availabilityOf()

	/**
	 * The parked queue entries of a source object, keyed by handoff id.
	 *
	 * @param ObjectEntity $source The source object.
	 *
	 * @return array<string, HandoffQueueEntry> The parked entries by handoff id.
	 */
	private function parkedByHandoffId(ObjectEntity $source): array {
		$parked = [];
		foreach ($this->ledger->queueMapper->findParkedForObject(sourceObjectUuid: (string)$source->getUuid()) as $entry) {
			$parked[$entry->getHandoffId()] = $entry;
		}

		return $parked;
	}//end parkedByHandoffId()

	/**
	 * The declared part of one availability record: id, kind, trigger and degradation mode.
	 *
	 * @param array<string, mixed> $entry The declared handoff entry.
	 *
	 * @return array{id: string, targetSemanticType: string, trigger: string, whenUnavailable: string} The record.
	 */
	private function declaredRecord(array $entry): array {
		return [
			'id' => (string)($entry['id'] ?? ''),
			'targetSemanticType' => (string)($entry['targetSemanticType'] ?? ''),
			'trigger' => (string)($entry['trigger'] ?? 'manual'),
			'whenUnavailable' => (string)($entry['whenUnavailable'] ?? 'hide'),
		];
	}//end declaredRecord()

	/**
	 * The `available` / `unavailable` part of one availability record.
	 *
	 * @param string       $kindUri The target kind URI.
	 * @param ObjectEntity $source  The source object (its register biases the provider tie-break).
	 *
	 * @return array<string, mixed> The state and either the provider or the unavailability reason.
	 */
	private function providerState(string $kindUri, ObjectEntity $source): array {
		$provider = $this->bindings->resolveProvider(kindUri: $kindUri, consumingRegisterId: (int)$source->getRegister());
		if ($provider === null) {
			return [
				'state' => 'unavailable',
				'reason' => HandoffException::PROVIDER_UNAVAILABLE,
			];
		}

		return ['state' => 'available', 'provider' => $this->providerSummary(provider: $provider)];
	}//end providerState()

	/**
	 * The provider schema as the availability list shows it: its slug (or id) and title.
	 *
	 * @param Schema $provider The provider schema.
	 *
	 * @return array{schema: string, title: string|null}
	 */
	private function providerSummary(Schema $provider): array {
		return [
			'schema' => ($provider->getSlug() ?? (string)$provider->getId()),
			'title' => $provider->getTitle(),
		];
	}//end providerSummary()
}//end class
