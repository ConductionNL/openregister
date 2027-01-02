<?php

/**
 * OpenRegister remote context refused
 *
 * Thrown when a JSON-LD document names a context that is not this instance's own.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rdf;


use ML\JsonLD\Exception\JsonLdException;

/**
 * A JSON-LD context URL outside this instance: never fetched, so the processor opens no socket.
 *
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-rdf-support-must-run-without-a-sidecar
 */
class RdfRemoteContextRefused extends JsonLdException {

	/**
	 * Constructor.
	 *
	 * @param string $url The context URL that was asked for.
	 */
	public function __construct(string $url) {
		parent::__construct(
			code: JsonLdException::LOADING_REMOTE_CONTEXT_FAILED,
			message: sprintf('The JSON-LD context "%s" is not this instance\'s own and is not fetched.', $url)
		);
	}//end __construct()
}//end class
