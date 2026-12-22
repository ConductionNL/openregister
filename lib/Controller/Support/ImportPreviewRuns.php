<?php

/**
 * OpenRegister import preview runs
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
use OCA\OpenRegister\Service\Import\ImportCommit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * How an import preview is built or committed: on the request, or staged and queued for the
 * background runner.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ImportPreviewRuns {
	/**
	 * The HTTP request.
	 *
	 * @var IRequest
	 */
	private readonly IRequest $request;

	/**
	 * The import services.
	 *
	 * @var ImportPreviewDomain
	 */
	private readonly ImportPreviewDomain $domain;

	/**
	 * Preview persistence.
	 *
	 * @var ImportPreviewMapperInterface
	 */
	private readonly ImportPreviewMapperInterface $previewMapper;

	/**
	 * The background queue.
	 *
	 * @var IJobList
	 */
	private readonly IJobList $jobList;

	/**
	 * The current-user session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Constructor.
	 *
	 * @param IRequest                     $request       The HTTP request.
	 * @param ImportPreviewDomain          $domain        The import services.
	 * @param ImportPreviewMapperInterface $previewMapper Preview persistence.
	 * @param IJobList                     $jobList       The background queue.
	 * @param IUserSession                 $userSession   The current-user session.
	 */
	public function __construct(
		IRequest $request,
		ImportPreviewDomain $domain,
		ImportPreviewMapperInterface $previewMapper,
		IJobList $jobList,
		IUserSession $userSession,
	) {
		$this->request       = $request;
		$this->domain        = $domain;
		$this->previewMapper = $previewMapper;
		$this->jobList       = $jobList;
		$this->userSession   = $userSession;
	}//end __construct()

	/**
	 * Apply a preview's decisions on the request.
	 *
	 * @param ImportPreview $preview    The caller's own preview.
	 * @param string|null   $sourceHash The source file's hash, or null when none was sent.
	 *
	 * @return JSONResponse 200 with the committed preview.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function commitNow(ImportPreview $preview, string|null $sourceHash): JSONResponse {
		$committed = $this->domain->service->commit(
			preview: $preview,
			commit: new ImportCommit(sourceHash: $sourceHash, currentUser: $this->userSession->getUser())
		);

		return new JSONResponse(data: $committed->jsonSerialize());
	}//end commitNow()

	/**
	 * Queue the commit of a preview off the request.
	 *
	 * @param ImportPreview $preview    The caller's own preview.
	 * @param string|null   $sourceHash The source file's hash, or null when none was sent.
	 *
	 * @return JSONResponse 202 with the preview.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function queueCommit(ImportPreview $preview, string|null $sourceHash): JSONResponse {
		$this->queueRunner(
			arguments: [
				'preview_id' => (int)$preview->getId(),
				'phase' => ConfigurationJobHandlesInterface::IMPORT_PREVIEW_PHASE_COMMIT,
				'source_hash' => $sourceHash,
			]
		);

		return new JSONResponse(data: $preview->jsonSerialize(), statusCode: 202);
	}//end queueCommit()

	/**
	 * Stage the upload and queue the preview, so a large file is decided off
	 * the request.
	 *
	 * @param array<string, mixed> $params The preview parameters.
	 *
	 * @return JSONResponse The pending preview.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function enqueuePreview(array $params): JSONResponse {
		$preview = $this->stagedPreview(params: $params);

		$this->queueRunner(
			arguments: [
				'preview_id' => (int)$preview->getId(),
				'phase' => ConfigurationJobHandlesInterface::IMPORT_PREVIEW_PHASE_PREVIEW,
			]
		);

		return new JSONResponse(data: $preview->jsonSerialize(), statusCode: 202);
	}//end enqueuePreview()

	/**
	 * The sha256 of the file this commit names, from a re-uploaded file or
	 * from an explicit parameter.
	 *
	 * @return string|null The hash, or null when the request names none.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function sourceHashFromRequest(): string|null {
		$uploadedFile = $this->request->getUploadedFile('file');

		if ($uploadedFile !== null && ($uploadedFile['tmp_name'] ?? '') !== '') {
			return $this->domain->reader->hash(filePath: (string)$uploadedFile['tmp_name']);
		}

		$hash = $this->request->getParam('sourceHash');

		if ($hash === null || $hash === '') {
			return null;
		}

		return (string)$hash;
	}//end sourceHashFromRequest()

	/**
	 * Create a pending preview and stage its upload where the runner reads it.
	 *
	 * @param array<string, mixed> $params The preview parameters.
	 *
	 * @return ImportPreview The persisted, pending preview.
	 */
	private function stagedPreview(array $params): ImportPreview {
		$preview = $this->domain->service->createPreview(
			params: $params,
			currentUser: $this->userSession->getUser()
		);

		$staged = $this->domain->reader->stage(
			filePath: (string)$params['filePath'],
			token: (string)$preview->getUuid()
		);

		$preview->setSourcePath($staged);
		$this->previewMapper->persist(preview: $preview);

		return $preview;
	}//end stagedPreview()

	/**
	 * Queue the background runner that builds or commits a preview off the request.
	 *
	 * @param array<string, mixed> $arguments The runner's arguments: the preview and the phase.
	 *
	 * @return void
	 */
	private function queueRunner(array $arguments): void {
		$this->jobList->add(ConfigurationJobHandlesInterface::IMPORT_PREVIEW_RUNNER, $arguments);
	}//end queueRunner()
}//end class
