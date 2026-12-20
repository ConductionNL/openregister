<?php

/**
 * OpenRegister file extraction rows
 *
 * The overview rows of the file extraction listing: one row per chunked file,
 * with its entity count, its risk level and, when an object carries the file,
 * that object's uuid.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\RiskLevelService;
use OCA\OpenRegister\Service\File\ManagedFileOwnerLookup;
use OCP\Files\IRootFolder;

/**
 * Builds the overview rows of the file extraction listing.
 *
 * @spec openspec/specs/text-extraction/spec.md
 */
final class FileExtractionRows {
	/**
	 * Entity relation mapper, for the entity count of a file.
	 *
	 * @var EntityRelationMapperInterface
	 */
	private readonly EntityRelationMapperInterface $entityRelationMapper;

	/**
	 * Risk level computation service.
	 *
	 * @var RiskLevelService
	 */
	private readonly RiskLevelService $riskLevelService;

	/**
	 * Names the object that carries a file, or null when the finder is not wired.
	 *
	 * @var ManagedFileOwnerLookup|null
	 */
	private readonly ?ManagedFileOwnerLookup $ownerLookup;

	/**
	 * The root folder, to reach a listed file by id.
	 *
	 * @var IRootFolder
	 */
	private readonly IRootFolder $rootFolder;

	/**
	 * Take the row sources off the controller services.
	 *
	 * @param FileExtractionControllerServices $services The file extraction controller services.
	 *
	 * @return void
	 */
	public function __construct(FileExtractionControllerServices $services) {
		$this->entityRelationMapper = $services->mappers->entityRelationMapper;
		$this->riskLevelService     = $services->domain->riskLevelService;
		$this->rootFolder           = $services->platform->rootFolder;
		$this->ownerLookup          = self::ownerLookupFor(finder: $services->mappers->objectFinder);
	}//end __construct()

	/**
	 * The overview rows of chunked-file summaries, with entity count and risk level.
	 *
	 * @param array $summaries The summaries.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function rowsOf(array $summaries): array {
		$data = [];
		foreach ($summaries as $summary) {
			$row = $this->extractionRow(summary: $summary);

			// A file an object carries is named by that object, so the row can be shared by link.
			$objectUuid = $this->objectUuidOf(fileId: (int)$summary['sourceId']);
			if ($objectUuid !== null) {
				$row['objectUuid'] = $objectUuid;
			}

			$data[] = $row;
		}

		return $data;
	}//end rowsOf()

	/**
	 * The overview row of one chunked-file summary, with entity count and risk level.
	 *
	 * @param array $summary The summary.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function extractionRow(array $summary): array {
		return [
			'id'               => $summary['sourceId'],
			'fileName'         => $summary['fileName'],
			'mimeType'         => $summary['mimeType'],
			'fileSize'         => $summary['fileSize'],
			'extractionStatus' => 'completed',
			'chunkCount'       => $summary['chunkCount'],
			'extractedAt'      => $summary['lastExtracted'],
			'extractionError'  => null,
			'entityCount'      => count($this->entityRelationMapper->findByFileId($summary['sourceId'])),
			'riskLevel'        => $this->riskLevelService->getRiskLevel($summary['sourceId']),
		];
	}//end extractionRow()

	/**
	 * The owner lookup over a finder, or null without one.
	 *
	 * @param MagicObjectFinderInterface|null $finder The object finder.
	 *
	 * @return ManagedFileOwnerLookup|null
	 */
	private static function ownerLookupFor(?MagicObjectFinderInterface $finder): ?ManagedFileOwnerLookup {
		if ($finder === null) {
			return null;
		}

		return new ManagedFileOwnerLookup(objects: $finder);
	}//end ownerLookupFor()

	/**
	 * The uuid of the object that carries a file, or null when no object does.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-publication-link-opens-one-object-view-or-file-as-its-own-principal-req-abl-001
	 */
	private function objectUuidOf(int $fileId): ?string {
		if ($this->ownerLookup === null) {
			return null;
		}

		$uuid = $this->ownerUuidOf(lookup: $this->ownerLookup, fileId: $fileId);
		if ($uuid === null || $uuid === '') {
			return null;
		}

		return $uuid;
	}//end objectUuidOf()

	/**
	 * The uuid the owner lookup finds for a file, or null when the file or its owner is missing or the lookup fails.
	 *
	 * @param ManagedFileOwnerLookup $lookup The owner lookup.
	 * @param int                    $fileId The Nextcloud file id.
	 *
	 * @return string|null
	 */
	private function ownerUuidOf(ManagedFileOwnerLookup $lookup, int $fileId): ?string {
		try {
			$node = $this->rootFolder->getFirstNodeById($fileId);
			if ($node === null) {
				return null;
			}

			return $lookup->find(file: $node)?->getUuid();
		} catch (\Throwable) {
			return null;
		}
	}//end ownerUuidOf()
}//end class
