<?php

/**
 * FileExtractionRows
 *
 * The overview rows of the file extraction listing, one per chunked file.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Files\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Files\Db\EntityRelationLookupInterface;
use OCA\OpenRegister\Files\Service\RiskLevelService;

/**
 * Turns chunked-file summaries into listing rows, with the entity count, the risk
 * level and, for a file an object carries, that object's uuid.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class FileExtractionRows {

	/**
	 * Constructor.
	 *
	 * @param EntityRelationLookupInterface $entityRelations The entities found in each file.
	 * @param RiskLevelService              $riskLevels      The risk level of each file.
	 * @param FileObjectOwner               $objectOwner     The object that carries a file, if any.
	 */
	public function __construct(
		private readonly EntityRelationLookupInterface $entityRelations,
		private readonly RiskLevelService $riskLevels,
		private readonly FileObjectOwner $objectOwner,
	) {
	}//end __construct()

	/**
	 * The overview rows of chunked-file summaries, in the order given.
	 *
	 * A file an object carries is named by that object, so the row can be shared by link.
	 *
	 * @param array $summaries The summaries.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function rowsOf(array $summaries): array {
		$rows = [];
		foreach ($summaries as $summary) {
			$row = $this->rowOf(summary: $summary);

			$objectUuid = $this->objectOwner->uuidOf(fileId: (int)$summary['sourceId']);
			if ($objectUuid !== null) {
				$row['objectUuid'] = $objectUuid;
			}

			$rows[] = $row;
		}

		return $rows;
	}//end rowsOf()

	/**
	 * The overview row of one chunked-file summary, with entity count and risk level.
	 *
	 * @param array $summary The summary.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function rowOf(array $summary): array {
		return [
			'id'               => $summary['sourceId'],
			'fileName'         => $summary['fileName'],
			'mimeType'         => $summary['mimeType'],
			'fileSize'         => $summary['fileSize'],
			'extractionStatus' => 'completed',
			'chunkCount'       => $summary['chunkCount'],
			'extractedAt'      => $summary['lastExtracted'],
			'extractionError'  => null,
			'entityCount'      => count($this->entityRelations->findByFileId($summary['sourceId'])),
			'riskLevel'        => $this->riskLevels->getRiskLevel($summary['sourceId']),
		];
	}//end rowOf()
}//end class
