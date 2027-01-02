<?php

/**
 * HandoffAvailability — the handoff availability list of one source object.
 *
 * Lists every handoff the source schema declares as available (naming the provider schema),
 * unavailable (with the machine-readable reason) or queued (a parked entry exists).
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
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use OCA\OpenRegister\Db\HandoffQueueEntry;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\HandoffException;

/**
 * The availability records of the handoffs a source object declares.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 *   (Requirement: Handoff REST surface)
 */
final class HandoffAvailability {
	/**
	 * Constructor.
	 *
	 * @param HandoffObjectAccess $objects The schema mapper.
	 * @param HandoffLedger $ledger The queue mapper.
	 * @param HandoffBindings $bindings The provider resolution over complete bindings.
	 * @param HandoffExecutionInterface $handoffs The declared handoff entries of a schema.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly HandoffObjectAccess $objects,
		private readonly HandoffLedger $ledger,
		private readonly HandoffBindings $bindings,
		private readonly HandoffExecutionInterface $handoffs,
	) {
	}//end __construct()

	/**
	 * One availability record per handoff the source's schema declares.
	 *
	 * @param ObjectEntity $source The source object.
	 *
	 * @return array<int, array<string, mixed>> One availability record per declared handoff.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Requirement: Handoff REST surface)
	 */
	public function of(ObjectEntity $source): array {
		// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
		$sourceSchema = $this->objects->schemaMapper->find(id: (string)$source->getSchema(), _rbac: false);
		$parked = $this->parkedByHandoffId(source: $source);

		$availability = [];
		foreach ($this->handoffs->declaredHandoffs(schema: $sourceSchema) as $entry) {
			$record = $this->declaredRecord(entry: $entry);
			// A parked handoff is queued; any other one reports its provider's state.
			$availability[] = $record + match (isset($parked[$record['id']])) {
				true => ['state' => 'queued', 'queueEntry' => $parked[$record['id']]->jsonSerialize()],
				false => $this->providerState(kindUri: $record['targetSemanticType'], source: $source),
			};
		}

		return $availability;
	}//end of()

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
