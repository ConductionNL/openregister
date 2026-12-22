<?php

/**
 * OpenRegister scheduled report failures
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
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

namespace OCA\OpenRegister\Notifications\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Connection\ConnectionReportForbiddenException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * How the scheduled report endpoints answer a refusal or a failure.
 *
 * Split out of ScheduledReportsController (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */
final class ScheduledReportFailures {
	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Records the failures answered with a 500.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The answer to a create that threw: 422 for invalid input, else a logged 500.
	 *
	 * @param \Throwable $e What the service threw.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function ofCreate(\Throwable $e): JSONResponse {
		if ($e instanceof InvalidArgumentException) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 422);
		}

		$this->logger->error(
			message: '[ScheduledReportsController] Error creating scheduled report: ' . $e->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'trace' => $e->getTraceAsString()]
		);
		return new JSONResponse(data: ['error' => 'Failed to create scheduled report'], statusCode: 500);
	}//end ofCreate()

	/**
	 * The answer to an update that threw, checked in this order: forbidden (403),
	 * a missing report or any other runtime failure as not found, invalid input (422), else a logged 500.
	 *
	 * @param \Throwable $e  What the service threw.
	 * @param int        $id The scheduled report id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function ofUpdate(\Throwable $e, int $id): JSONResponse {
		$refusal = $this->updateRefusal(e: $e);
		if ($refusal !== null) {
			return $refusal;
		}

		$this->logger->error(
			message: '[ScheduledReportsController] Error updating scheduled report: ' . $e->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'id' => $id, 'trace' => $e->getTraceAsString()]
		);
		return new JSONResponse(data: ['error' => 'Failed to update scheduled report'], statusCode: 500);
	}//end ofUpdate()

	/**
	 * The refusal an update failure stands for, checked in this order: forbidden (403),
	 * a missing report or any other runtime failure as not found, invalid input (422); null for an unexpected failure.
	 *
	 * @param \Throwable $e The failure.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 */
	private function updateRefusal(\Throwable $e): ?JSONResponse {
		if ($e instanceof ConnectionReportForbiddenException) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 403);
		}

		if ($this->isMissing(e: $e) === true) {
			return $this->notFound();
		}

		if ($e instanceof InvalidArgumentException) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 422);
		}

		return null;
	}//end updateRefusal()

	/**
	 * Whether a failure says the report is missing or not the caller's: unknown and inaccessible reports answer the same 404.
	 *
	 * @param \Throwable $e The failure.
	 *
	 * @return bool True for a missing or inaccessible report.
	 */
	private function isMissing(\Throwable $e): bool {
		return $e instanceof DoesNotExistException || $e instanceof \RuntimeException;
	}//end isMissing()

	/**
	 * The answer for a report that does not exist or is not the caller's.
	 *
	 * @return JSONResponse 404.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function notFound(): JSONResponse {
		return new JSONResponse(data: ['error' => 'Scheduled report not found'], statusCode: 404);
	}//end notFound()

	/**
	 * The answer to a delete that threw: not found for a report that is not there or not the caller's, else a logged 500.
	 *
	 * @param \Throwable $e  The failure.
	 * @param int        $id The report.
	 *
	 * @return JSONResponse The answer.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function ofDelete(\Throwable $e, int $id): JSONResponse {
		if ($this->isMissing(e: $e) === true) {
			return $this->notFound();
		}

		$this->logger->error(
			message: '[ScheduledReportsController] Error deleting scheduled report: ' . $e->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'id' => $id, 'trace' => $e->getTraceAsString()]
		);
		return new JSONResponse(data: ['error' => 'Failed to delete scheduled report'], statusCode: 500);
	}//end ofDelete()

	/**
	 * The answer to a lookup that threw: not found for a report that is not there or not the caller's.
	 *
	 * Unknown and inaccessible reports answer the same 404; any other failure is not this method's to answer.
	 *
	 * @param \Throwable $e The failure.
	 *
	 * @return JSONResponse The 404.
	 *
	 * @throws \Throwable Any failure other than a missing or inaccessible report, unchanged.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function ofAccess(\Throwable $e): JSONResponse {
		if ($this->isMissing(e: $e) === true) {
			return $this->notFound();
		}

		throw $e;
	}//end ofAccess()

	/**
	 * The 403 for a non-administrator asking for a connection health report.
	 *
	 * @return JSONResponse The 403.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function connectionReportForbidden(): JSONResponse {
		return new JSONResponse(data: ['error' => (new ConnectionReportForbiddenException())->getMessage()], statusCode: 403);
	}//end connectionReportForbidden()
}//end class
