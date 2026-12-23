<?php

/**
 * OpenRegister audit lookup failure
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

use OCA\OpenRegister\Kernel\Contracts\Core\ExternalDatabaseFailureInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Answers an object-history lookup that failed: a database fault rethrows, anything else is a 404.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AuditLookupFailure {

	/**
	 * Logger instance.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param AuditTrailControllerServices $services The audit-trail controller services.
	 */
	public function __construct(AuditTrailControllerServices $services) {
		$this->logger = $services->log->logger;
	}//end __construct()

	/**
	 * Answer an object history lookup that failed with a 404, logging anything but a plain miss.
	 *
	 * @param \Exception $failure The failure.
	 *
	 * @return JSONResponse The 404 answer.
	 *
	 * @throws ExternalDatabaseFailureInterface For ObjectSourceErrorMiddleware to answer.
	 */
	public function failed(\Exception $failure): JSONResponse {
		if ($failure instanceof ExternalDatabaseFailureInterface) {
			throw $failure;
		}

		if ($failure instanceof DoesNotExistException === false) {
			$this->logger->error(
				message: '[AuditTrailController] Object history lookup failed',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $failure->getMessage()]
			);
		}

		return new JSONResponse(data: ['message' => 'Object not found'], statusCode: 404);
	}//end failed()

	/**
	 * The 409 for an identifier that matches more than one object.
	 *
	 * @param string $id The identifier asked for.
	 *
	 * @return JSONResponse
	 */
	public function ambiguous(string $id): JSONResponse {
		return new JSONResponse(
			data: [
				'message' => sprintf('Identifier "%s" matches more than one object in this register and schema', $id),
				'error' => 'ambiguous-identifier',
			],
			statusCode: 409
		);
	}//end ambiguous()
}//end class
