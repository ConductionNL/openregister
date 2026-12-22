<?php

/**
 * OpenRegister MergeParts
 *
 * The collaborators a merge is assembled from.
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

/**
 * The collaborators a merge is assembled from, built once from the object store and the survivorship services.
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */
final class MergeParts {

	/**
	 * Schema annotations.
	 *
	 * @var MergeSchemaConfig
	 */
	public readonly MergeSchemaConfig $schemaConfig;

	/**
	 * Per-property choices.
	 *
	 * @var MergeFieldDecisions
	 */
	public readonly MergeFieldDecisions $decisions;

	/**
	 * Reversal window.
	 *
	 * @var MergeReversalWindow
	 */
	public readonly MergeReversalWindow $reversal;

	/**
	 * Golden-record recompute.
	 *
	 * @var MergeGoldenRecord
	 */
	public readonly MergeGoldenRecord $golden;

	/**
	 * Source-record link snapshot and relink.
	 *
	 * @var MergeSourceLinks
	 */
	public readonly MergeSourceLinks $sourceLinks;

	/**
	 * Reverse-FK relink.
	 *
	 * @var MergeReverseFkRelinker
	 */
	public readonly MergeReverseFkRelinker $reverseFk;

	/**
	 * Snapshot restore on reversal.
	 *
	 * @var MergeSnapshotRestorer
	 */
	public readonly MergeSnapshotRestorer $snapshotRestorer;

	/**
	 * Merge operation records.
	 *
	 * @var MergeOperationRecord
	 */
	public readonly MergeOperationRecord $operations;

	/**
	 * Assemble the parts.
	 *
	 * @param MergeObjectWrites         $store        Object access, event dispatcher, audit writer and logger.
	 * @param MergeSurvivorshipServices $survivorship Schema lookup and the survivorship resolvers.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function __construct(
		public readonly MergeObjectWrites $store,
		public readonly MergeSurvivorshipServices $survivorship,
	) {
		$this->schemaConfig     = new MergeSchemaConfig(schemaMapper: $survivorship->schemaMapper);
		$this->decisions        = new MergeFieldDecisions(schemaConfig: $this->schemaConfig);
		$this->reversal         = new MergeReversalWindow();
		$this->golden           = new MergeGoldenRecord(survivorship: $survivorship, trustRows: new MergeTrustRows(objectService: $store->objectService));
		$this->sourceLinks      = new MergeSourceLinks(schemaConfig: $this->schemaConfig);
		$this->reverseFk        = new MergeReverseFkRelinker(store: $store, sourceRecordResolver: $survivorship->sourceRecordResolver);
		$this->snapshotRestorer = new MergeSnapshotRestorer(store: $store, schemaConfig: $this->schemaConfig);
		$this->operations       = new MergeOperationRecord(store: $store);
	}//end __construct()
}//end class
