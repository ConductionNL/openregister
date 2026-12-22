<?php

/**
 * OpenRegister MergeGoldenRecord
 *
 * Computes the survivor's golden record over both objects' source records and the trust configuration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Survivorship\MasterRecord;
use OCA\OpenRegister\Service\Survivorship\GoldenRecordRequest;
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolver;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipResolver;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipTrustLookup;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolver;
use Throwable;

/**
 * Computes the survivor's golden record over both objects' source records and the trust configuration.
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */
class MergeGoldenRecord {

	/**
	 * Slug of the OR-owned trust-configuration register schema.
	 *
	 * @var string
	 */
	private const TRUST_CONFIGURATION_SCHEMA = 'trustConfiguration';

	/**
	 * Wire collaborators.
	 *
	 * @param ObjectOperationsInterface $objectService Collaborator.
	 * @param SurvivorshipResolver $resolver Collaborator.
	 * @param TrustTierResolver $trustResolver Collaborator.
	 * @param SourceRecordResolver $sourceRecordResolver Collaborator.
	 * @param MergeSchemaConfig $schemaConfig Collaborator.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly SurvivorshipResolver $resolver,
		private readonly TrustTierResolver $trustResolver,
		private readonly SourceRecordResolver $sourceRecordResolver,
		private readonly MergeSchemaConfig $schemaConfig,
	) {
	}//end __construct()

	/**
	 * Recompute the survivor's golden record over the union of both objects'
	 * linked source records, via the pure `SurvivorshipResolver`, with no
	 * per-property decisions applied.
	 *
	 * @param MergePair $pair Both objects, the resolved schema (survivorship config + trust rows)
	 *                        and the `x-openregister-merge` annotation.
	 *
	 * @return array{goldenRecord: array<string, mixed>, attributeProvenance: array<string, mixed>}
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.2
	 */
	public function recomputeSurvivor(MergePair $pair): array {
		return $this->resolver->resolve(
			request: new GoldenRecordRequest(
				sourceRecords: $this->survivorSources(pair: $pair, intoData: $pair->intoObject->getObject()),
				config: $this->schemaConfig->getSurvivorshipConfig(schema: $pair->schema),
				trust: $this->survivorTrust(pair: $pair)
			)
		);
	}//end recomputeSurvivor()

	/**
	 * The union of both masters' source records, via the mode-aware resolver.
	 *
	 * Embedded: reads each payload's `sourceLinkField`. Reverse-FK: queries
	 * each master's uuid — this is correct both for preview (the loser's
	 * sources still point at the loser) and after relink at execute time (they
	 * now point at the survivor; the loser query then yields none). A
	 * single-valued back-reference means no source is double-counted.
	 *
	 * @param MergePair            $pair     Both objects and their schema.
	 * @param array<string, mixed> $intoData The survivor payload (already relinked at execute time).
	 *
	 * @return array<int, mixed> The source records.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.2
	 */
	public function survivorSources(MergePair $pair, array $intoData): array {
		$survivorshipConfig = $this->schemaConfig->getSurvivorshipConfig(schema: $pair->schema);

		return array_merge(
			$this->sourceRecordResolver->resolveSources(
				master: self::masterRecordOf(object: $pair->intoObject, data: $intoData),
				config: $survivorshipConfig
			),
			$this->sourceRecordResolver->resolveSources(
				master: self::masterRecordOf(object: $pair->fromObject, data: $pair->fromObject->getObject()),
				config: $survivorshipConfig
			)
		);
	}//end survivorSources()

	/**
	 * A master as the source resolver reads it: its data, uuid and register.
	 *
	 * @param ObjectEntity         $object The master object.
	 * @param array<string, mixed> $data   The data to resolve from.
	 *
	 * @return MasterRecord The master.
	 */
	private static function masterRecordOf(ObjectEntity $object, array $data): MasterRecord {
		return new MasterRecord(data: $data, uuid: (string)$object->getUuid(), register: (string)$object->getRegister());
	}//end masterRecordOf()

	/**
	 * The trust lookup the resolver ranks the pair's source records with.
	 *
	 * @param MergePair $pair The pair; its annotation, survivorship block or schema slug names the entity type.
	 *
	 * @return SurvivorshipTrustLookup
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.2
	 */
	public function survivorTrust(MergePair $pair): SurvivorshipTrustLookup {
		$survivorshipConfig = $this->schemaConfig->getSurvivorshipConfig(schema: $pair->schema);
		$entityType         = (string)(
			$pair->config['entityType'] ?? $survivorshipConfig['entityType'] ?? ($pair->schema?->getSlug() ?? '')
		);

		return new SurvivorshipTrustLookup(
			entityType: $entityType,
			trustRows: $this->loadTrustRows(entityType: $entityType),
			trustResolver: $this->trustResolver,
			asOf: new DateTimeImmutable()
		);
	}//end survivorTrust()

	/**
	 * Load the candidate trust-configuration rows for an entity type via the
	 * OR-owned `trustConfiguration` register (RBAC + tenant scoped).
	 *
	 * @param string $entityType Entity type to scope the lookup.
	 *
	 * @return array<int, array<string, mixed>> Trust-configuration rows.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.2
	 */
	private function loadTrustRows(string $entityType): array {
		if ($entityType === '') {
			return [];
		}

		$rows = [];
		foreach ($this->trustObjects(entityType: $entityType) as $object) {
			if ($object instanceof ObjectEntity) {
				$rows[] = $object->getObject();
			}
		}

		return $rows;
	}//end loadTrustRows()

	/**
	 * The trust-configuration objects of one entity type; none when they cannot be read.
	 *
	 * @param string $entityType The entity type.
	 *
	 * @return array<int, mixed> The objects found.
	 */
	private function trustObjects(string $entityType): array {
		try {
			$filters = ['schema' => self::TRUST_CONFIGURATION_SCHEMA, 'entityType' => $entityType];
			return $this->objectService->findAll(['filters' => $filters], _rbac: true, _multitenancy: true);
		} catch (Throwable) {
			return [];
		}

	}//end trustObjects()
}//end class
