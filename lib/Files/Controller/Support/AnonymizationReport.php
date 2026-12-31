<?php

/**
 * OpenRegister AnonymizationReport
 *
 * Builds the answer of a finished anonymisation: its message, ids, residual entities and structure results.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\Node;
use Psr\Log\LoggerInterface;

/**
 * AnonymizationReport
 *
 * Builds the answer of a finished anonymisation: its message, ids, residual entities and structure results.
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */
class AnonymizationReport {

	/**
	 * Constructor
	 *
	 * @param FileServiceInterface $fileService The file service, which holds the last run's results.
	 * @param LoggerInterface      $logger      The logger.
	 */
	public function __construct(
		private readonly FileServiceInterface $fileService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The response body of a finished anonymisation, with what is left of its entities.
	 *
	 * @param array{0: array<int, array<string, mixed>>, 1: array<string, mixed>|null} $plan    The entities and profile.
	 * @param array<string, mixed>                                                      $fileIds The original and anonymised file ids.
	 *
	 * @return array<string, mixed> The response body.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function responseData(array $plan, array $fileIds): array {
		[$entities, $profile] = $plan;
		$residualEntities     = $this->fileService->getLastResidualEntities();
		$isComplete           = (count($residualEntities) === 0);

		return ['success' => true, 'complete' => $isComplete, 'message' => $this->anonymizedMessage(isComplete: $isComplete)]
			+ $fileIds
			+ ['entities_replaced' => count($entities), 'residual_count' => count($residualEntities), 'residual_entities' => $residualEntities]
			+ ['profile' => self::profileSummary(profile: $profile)];
	}//end responseData()

	/**
	 * The result message of an anonymisation.
	 *
	 * @param bool $isComplete Whether every entity was removed.
	 *
	 * @return string The message.
	 */
	private function anonymizedMessage(bool $isComplete): string {
		if ($isComplete === true) {
			return 'File anonymized successfully';
		}

		return 'File anonymized, but some entities could not be fully removed — review the output'
			. ' and refine the entities (manual entities, skip unselected occurrences).';
	}//end anonymizedMessage()

	/**
	 * The ids and path of an original file and its anonymised copy.
	 *
	 * @param int  $fileId         The original file id.
	 * @param Node $anonymizedFile The anonymised copy.
	 *
	 * @return array{original_file_id: int, anonymized_file_id: mixed, anonymized_path: string} The ids.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function fileIds(int $fileId, Node $anonymizedFile): array {
		return [
			'original_file_id'   => $fileId,
			'anonymized_file_id' => $anonymizedFile->getId(),
			'anonymized_path'    => $anonymizedFile->getPath(),
		];
	}//end fileIds()

	/**
	 * Log a finished anonymisation and build its response.
	 *
	 * Best-effort policy: the file is produced even when some entity text could not be removed,
	 * and the residual TEXT is carried only in this authenticated response (the log holds the count).
	 * The structurePreservation block is present for PDF inputs only (REQ-ORTPR-003).
	 *
	 * @param array<string, mixed> $responseData The response body.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function response(array $responseData): JSONResponse {
		$this->logAnonymized(responseData: $responseData);

		$structureResult = $this->fileService->getLastStructurePreservation();
		if ($structureResult !== null) {
			$responseData['structurePreservation'] = $structureResult->jsonSerialize();
		}

		// Route and count only, never a value (REQ-RRS-001).
		$verification = $this->fileService->getLastVerification();
		if ($verification !== null) {
			$responseData['verification'] = $verification;
		}

		return new JSONResponse(data: $responseData);
	}//end response()

	/**
	 * Log a finished anonymisation: its ids, counts and whether it was complete, never a value.
	 *
	 * @param array<string, mixed> $responseData The response body.
	 *
	 * @return void
	 */
	private function logAnonymized(array $responseData): void {
		$logSuffix = ' with residual entities';
		if ($responseData['complete'] === true) {
			$logSuffix = ' successfully';
		}

		$context = ['file' => __FILE__, 'line' => __LINE__];
		foreach (['original_file_id', 'anonymized_file_id', 'anonymized_path', 'entities_replaced', 'complete', 'residual_count'] as $key) {
			$context[$key] = $responseData[$key];
		}

		$this->logger->info(
			message: '[FileTextController] File anonymized' . $logSuffix,
			context: $context
		);
	}//end logAnonymized()

	/**
	 * The profile as the answer names it: without its mask forms.
	 *
	 * @param array<string, mixed>|null $profile The profile the run was under.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function profileSummary(?array $profile): ?array {
		if ($profile === null) {
			return null;
		}

		unset($profile['maskForms']);

		return $profile;
	}//end profileSummary()

}//end class
