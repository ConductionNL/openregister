<?php

/**
 * OpenRegister MergeSurvivorRecompute
 *
 * Resolves a merge survivor's golden record: the source records of both
 * objects (embedded or reverse-FK), the schema's survivorship annotation,
 * the trust tiers configured for the entity type and, on execution, the
 * reviewer's overrides, through the pure SurvivorshipResolver.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Survivorship\GoldenRecordRequest;
use OCA\OpenRegister\Service\Survivorship\MasterRecord;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipTrustLookup;
use Throwable;

/**
 * Golden-record resolution for a merge survivor.
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */
final class MergeSurvivorRecompute {

	/**
	 * Wire collaborators.
	 *
	 * @param ObjectOperationsInterface $objectService Object query path for the trust configuration (RBAC + tenant scoped).
	 * @param MergeSurvivorshipServices $survivorship  The survivorship, trust-tier and source-record resolvers.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly MergeSurvivorshipServices $survivorship,
	) {
	}//end __construct()

	/**
	 * The golden record and provenance the resolver makes of both objects' sources.
	 *
	 * @param MergeRun             $run                The merge.
	 * @param array<string, mixed> $survivorshipConfig The `x-openregister-survivorship` block.
	 *
	 * @return array<string, mixed> The resolution.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function resolveSurvivor(MergeRun $run, array $survivorshipConfig): array {
		return $this->survivorship->resolver->resolve(
			request: new GoldenRecordRequest(
				sourceRecords: $this->survivorSources(pair: $run->pair, intoData: $run->intoData, survivorshipConfig: $survivorshipConfig),
				config: $survivorshipConfig,
				trust: $this->survivorTrust(pair: $run->pair, survivorshipConfig: $survivorshipConfig),
				overrides: $run->overrides
			)
		);
	}//end resolveSurvivor()

	/**
	 * Recompute the survivor's golden record over the union of both objects'
	 * linked source records, via the pure `SurvivorshipResolver`, with no
	 * per-property decisions applied.
	 *
	 * @param MergePair $pair Both objects, the resolved schema (survivorship config + trust rows)
	 * @param array<string, mixed> $survivorshipConfig The schema's `x-openregister-survivorship` annotation.
	 *                        and the `x-openregister-merge` annotation.
	 *
	 * @return array{goldenRecord: array<string, mixed>, attributeProvenance: array<string, mixed>}
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function recomputeSurvivor(MergePair $pair, array $survivorshipConfig): array {
		return $this->survivorship->resolver->resolve(
			request: new GoldenRecordRequest(
				sourceRecords: $this->survivorSources(pair: $pair, intoData: $pair->intoObject->getObject(), survivorshipConfig: $survivorshipConfig),
				config: $survivorshipConfig,
				trust: $this->survivorTrust(pair: $pair, survivorshipConfig: $survivorshipConfig)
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
	 * @param array<string, mixed> $survivorshipConfig The schema's `x-openregister-survivorship` annotation.
	 *
	 * @return array<int, mixed> The source records.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	private function survivorSources(MergePair $pair, array $intoData, array $survivorshipConfig): array {

		return array_merge(
			$this->survivorship->sourceRecordResolver->resolveSources(
				master: self::masterRecordOf(object: $pair->intoObject, data: $intoData),
				config: $survivorshipConfig
			),
			$this->survivorship->sourceRecordResolver->resolveSources(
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
	 * @param array<string, mixed> $survivorshipConfig The schema's `x-openregister-survivorship` annotation.
	 *
	 * @return SurvivorshipTrustLookup
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	private function survivorTrust(MergePair $pair, array $survivorshipConfig): SurvivorshipTrustLookup {
		$entityType         = (string)(
			$pair->config['entityType'] ?? $survivorshipConfig['entityType'] ?? ($pair->schema?->getSlug() ?? '')
		);

		return new SurvivorshipTrustLookup(
			entityType: $entityType,
			trustRows: $this->loadTrustRows(entityType: $entityType),
			trustResolver: $this->survivorship->trustResolver,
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
	 * @spec openspec/specs/mdm-merge/spec.md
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
			$filters = ['schema' => MergeService::TRUST_CONFIGURATION_SCHEMA, 'entityType' => $entityType];
			return $this->objectService->findAll(['filters' => $filters], _rbac: true, _multitenancy: true);
		} catch (Throwable) {
			return [];
		}

	}//end trustObjects()
}//end class
