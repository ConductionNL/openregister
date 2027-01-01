<?php

/**
 * OpenRegister ProvidedTextReader
 *
 * Reads the text a caller provides for a file from the request.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Files\Service\ProvidedTextRequest;
use OCP\IRequest;

/**
 * Turns the request body of the provide-text route into a provided-text request.
 *
 * Moved out of FileTextController unchanged: the body is read by
 * ProvidedTextBody and the policy context by PolicyContextParam.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class ProvidedTextReader {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The provided-text request for a file, from the request body.
	 *
	 * @param int $fileId The file the text is provided for.
	 *
	 * @return ProvidedTextRequest The request to store.
	 */
	public function requestFor(int $fileId): ProvidedTextRequest {
		$body = new ProvidedTextBody(policyContext: (new PolicyContextParam())->from(request: $this->request));

		return $body->toRequest(fileId: $fileId, params: $this->request->getParams());
	}//end requestFor()
}//end class
