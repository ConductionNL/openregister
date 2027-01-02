<?php

/**
 * ViewResponses
 *
 * The JSON answers of the saved-views API: refusals, not-found and failures.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Search\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\InvalidViewAlertException;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Builds the error answers of ViewsController, so the controller keeps its routes only.
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
final class ViewResponses implements ViewResponsesInterface {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Where a failure is logged.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The 400 answer for a share list with findings, each finding's message joined into the error.
	 *
	 * @param array<int, array<string, mixed>> $findings The share findings.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function invalidShares(array $findings): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'The view cannot be shared this way: '.implode(' ', array_column($findings, 'message')),
				'findings' => $findings,
			],
			statusCode: 400
		);
	}//end invalidShares()

	/**
	 * The answer to a refused save: the alert's own status naming its field, 400 otherwise.
	 *
	 * @param InvalidArgumentException $e The refusal.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function refusalFor(InvalidArgumentException $e): JSONResponse {
		if ($e instanceof InvalidViewAlertException) {
			return new JSONResponse(data: ['error' => $e->getMessage(), 'field' => $e->getField()] + $e->getDetails(), statusCode: $e->getStatus());
		}

		return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 400);
	}//end refusalFor()

	/**
	 * The 403 answer naming the view fields the caller may not change.
	 *
	 * @param list<string> $refused The refused field names.
	 *
	 * @return JSONResponse The 403 response.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function forbiddenFields(array $refused): JSONResponse {
		$data = [
			'error'  => 'You may not change these fields on this view: '.implode(', ', $refused),
			'fields' => $refused,
		];

		return new JSONResponse(data: $data, statusCode: 403);
	}//end forbiddenFields()

	/**
	 * The 401 answer for a caller who is not signed in.
	 *
	 * @return JSONResponse The 401 response.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function unauthenticated(): JSONResponse {
		return new JSONResponse(data: ['error' => 'User not authenticated'], statusCode: 401);
	}//end unauthenticated()

	/**
	 * The 400 answer for a calendar request without its visible date range.
	 *
	 * @return JSONResponse The 400 response.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function rangeRequired(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'Both start and end (the visible date range) are required',
			],
			statusCode: 400
		);
	}//end rangeRequired()

	/**
	 * The 404 answer for a view that is missing or does not reach the caller.
	 *
	 * @return JSONResponse The 404 response.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function viewNotFound(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'View not found',
			],
			statusCode: 404
		);
	}//end viewNotFound()

	/**
	 * Log a failure and answer it with a 500 naming what failed and the exception's message.
	 *
	 * @param array{action: string, error: string, id?: string} $what What was being done, the
	 *                                                                error to show and the view id.
	 * @param \Exception                                        $e    The failure.
	 *
	 * @return JSONResponse The 500 response.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function failed(array $what, \Exception $e): JSONResponse {
		$context = ['file' => __FILE__, 'line' => __LINE__];
		if (isset($what['id']) === true) {
			$context['id'] = $what['id'];
		}

		$context['exception'] = $e->getMessage();
		$this->logger->error(message: '[ViewsController] Error '.$what['action'], context: $context);

		return new JSONResponse(
			data: [
				'error' => $what['error'],
				'message' => $e->getMessage(),
			],
			statusCode: 500
		);
	}//end failed()
}//end class
