<?php

/**
 * OpenRegister dsar case outcome recorder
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
 *
 * @spec openspec/specs/dsar-case-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessorInterface;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * Saves a decided outcome on a case and answers with it, or with why it could not be saved.
 *
 * @spec openspec/specs/dsar-case-api/spec.md
 */
final class DsarCaseOutcomeRecorder {

	/**
	 * Constructor.
	 *
	 * @param CaseObjectAccessorInterface $accessor  Saves the case.
	 * @param DsarCaseResponses           $responses Builds the answer for a save that failed.
	 */
	public function __construct(
		private readonly CaseObjectAccessorInterface $accessor,
		private readonly DsarCaseResponses $responses,
	) {
	}//end __construct()

	/**
	 * Save the case with the outcome recorded and answer with the outcome.
	 *
	 * A failed save does not undo the DECISION: it is answered as a 400 that names the decided
	 * status, rather than pretending the case was updated.
	 *
	 * @param ObjectEntity         $case    The case.
	 * @param array<string, mixed> $data    The case data with the outcome recorded.
	 * @param string               $status  The decided outcome status.
	 * @param array<string, mixed> $payload The answer when the save succeeds.
	 *
	 * @return JSONResponse The payload, or a 400 naming why the save failed.
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function record(ObjectEntity $case, array $data, string $status, array $payload): JSONResponse {
		try {
			$this->accessor->save(case: $case, data: $data);
		} catch (Throwable $e) {
			return $this->responses->unsavedOutcome(message: $e->getMessage(), status: $status);
		}

		return new JSONResponse(data: $payload);
	}//end record()
}//end class
