<?php

/**
 * ViewResponsesInterface
 *
 * The JSON answers of the saved-views API, as the views controller and its helpers call them.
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
use OCP\AppFramework\Http\JSONResponse;

/**
 * The refusal, not-found and failure answers of ViewsController. Implemented by ViewResponses.
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
interface ViewResponsesInterface {

	/**
	 * The 400 answer for a share list with findings, each finding's message joined into the error.
	 *
	 * @param array<int, array<string, mixed>> $findings The share findings.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function invalidShares(array $findings): JSONResponse;

	/**
	 * The answer to a refused save: the alert's own status naming its field, 400 otherwise.
	 *
	 * @param InvalidArgumentException $e The refusal.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function refusalFor(InvalidArgumentException $e): JSONResponse;

	/**
	 * The 403 answer naming the view fields the caller may not change.
	 *
	 * @param list<string> $refused The refused field names.
	 *
	 * @return JSONResponse The 403 response.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function forbiddenFields(array $refused): JSONResponse;

	/**
	 * The 401 answer for a caller who is not signed in.
	 *
	 * @return JSONResponse The 401 response.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function unauthenticated(): JSONResponse;

	/**
	 * The 400 answer for a calendar request without its visible date range.
	 *
	 * @return JSONResponse The 400 response.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function rangeRequired(): JSONResponse;

	/**
	 * The 404 answer for a view that is missing or does not reach the caller.
	 *
	 * @return JSONResponse The 404 response.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function viewNotFound(): JSONResponse;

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
	public function failed(array $what, \Exception $e): JSONResponse;
}//end interface
