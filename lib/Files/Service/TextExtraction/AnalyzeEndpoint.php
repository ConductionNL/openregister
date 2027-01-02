<?php

/**
 * Where an analyze request goes: its URL, the service's name and the extra headers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

/**
 * The destination of one analyze request: the URL to call, the human-readable
 * service name its log lines use, and extra header lines such as credentials.
 *
 * @spec openspec/specs/text-extraction/spec.md
 */
final readonly class AnalyzeEndpoint {
	/**
	 * Bundle the destination.
	 *
	 * @param string             $url          The full URL to call.
	 * @param string             $serviceName  Human-readable service name for log messages.
	 * @param array<int, string> $extraHeaders Additional header lines, such as credentials.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	public function __construct(
		public string $url,
		public string $serviceName,
		public array $extraHeaders=[],
	) {
	}//end __construct()
}//end class
