<?php

/**
 * AnalyzeCall: one HTTP POST to an analyze endpoint.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Service\Anonymisation\TextDisclosureSource;

/**
 * One analyze request: where it goes, what it sends and how it is logged.
 *
 * @spec openspec/specs/text-extraction/spec.md
 */
final readonly class AnalyzeCall {
	/**
	 * The full URL to POST to.
	 *
	 * @var string
	 */
	public string $url;

	/**
	 * Human-readable service name for log messages.
	 *
	 * @var string
	 */
	public string $serviceName;

	/**
	 * Additional header lines, such as credentials.
	 *
	 * @var array<int, string>
	 */
	public array $extraHeaders;

	/**
	 * Bundle the request.
	 *
	 * @param AnalyzeEndpoint           $endpoint    The URL, the service name and the extra headers.
	 * @param array                     $requestBody The request body to JSON-encode.
	 * @param TextDisclosureSource|null $source      The document the text belongs to, recorded before the call.
	 */
	public function __construct(
		AnalyzeEndpoint $endpoint,
		public array $requestBody,
		public ?TextDisclosureSource $source=null,
	) {
		$this->url          = $endpoint->url;
		$this->serviceName  = $endpoint->serviceName;
		$this->extraHeaders = $endpoint->extraHeaders;
	}//end __construct()
}//end class
