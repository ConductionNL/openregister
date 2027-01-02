<?php

/**
 * OpenRegister import preview queue
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\BackgroundJob\ConfigurationJobHandlesInterface;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewMapperInterface;
use OCA\OpenRegister\Service\Import\ImportPreviewServiceInterface;
use OCA\OpenRegister\Service\Import\SourceRowReaderInterface;
use OCP\BackgroundJob\IJobList;
use OCP\IUser;

/**
 * Hands a preview, or the commit of one, to the background queue.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ImportPreviewQueue {
	/**
	 * Bundle what queueing needs.
	 *
	 * @param ImportPreviewServiceInterface $service       Creates the preview record.
	 * @param SourceRowReaderInterface      $reader        Stages the source file.
	 * @param ImportPreviewMapperInterface  $previewMapper Persists the staged path.
	 * @param IJobList                      $jobList       The background queue.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function __construct(
		private readonly ImportPreviewServiceInterface $service,
		private readonly SourceRowReaderInterface $reader,
		private readonly ImportPreviewMapperInterface $previewMapper,
		private readonly IJobList $jobList,
	) {
	}//end __construct()

	/**
	 * Stage the source, record the preview and queue the preview run.
	 *
	 * @param array<string, mixed> $params      The preview parameters.
	 * @param IUser|null           $currentUser The caller.
	 *
	 * @return ImportPreview The queued preview.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function queuePreview(array $params, ?IUser $currentUser): ImportPreview {
		$preview = $this->service->createPreview(params: $params, currentUser: $currentUser);

		$staged = $this->reader->stage(filePath: (string)$params['filePath'], token: (string)$preview->getUuid());

		$preview->setSourcePath($staged);
		$this->previewMapper->persist(preview: $preview);

		$this->jobList->add(
			ConfigurationJobHandlesInterface::IMPORT_PREVIEW_RUNNER,
			[
				'preview_id' => (int)$preview->getId(),
				'phase' => ConfigurationJobHandlesInterface::IMPORT_PREVIEW_PHASE_PREVIEW,
			]
		);

		return $preview;
	}//end queuePreview()

	/**
	 * Queue the commit run of a preview.
	 *
	 * @param ImportPreview $preview    The preview to commit.
	 * @param string|null   $sourceHash The hash the caller saw, or null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function queueCommit(ImportPreview $preview, ?string $sourceHash): void {
		$this->jobList->add(
			ConfigurationJobHandlesInterface::IMPORT_PREVIEW_RUNNER,
			[
				'preview_id' => (int)$preview->getId(),
				'phase' => ConfigurationJobHandlesInterface::IMPORT_PREVIEW_PHASE_COMMIT,
				'source_hash' => $sourceHash,
			]
		);
	}//end queueCommit()
}//end class
