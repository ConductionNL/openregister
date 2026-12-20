<?php

/**
 * OpenRegister ApiTokenUserRequests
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

use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;

/**
 * The "who am I" requests the API token tests send to GitHub and GitLab.
 * Used by ApiTokenSettingsController, which reads the answers.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
final class ApiTokenUserRequests {
	/**
	 * Constructor.
	 *
	 * @param IClientService $clientService HTTP client factory for the token probes.
	 */
	public function __construct(
		private readonly IClientService $clientService,
	) {
	}//end __construct()

	/**
	 * Ask GitHub who the token belongs to.
	 *
	 * @param mixed $token The token to test.
	 *
	 * @return IResponse The GitHub answer.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function gitHubUser(mixed $token): IResponse {
		return $this->clientService->newClient()->get(
			'https://api.github.com/user',
			[
				'headers' => [
					'Accept' => 'application/vnd.github+json',
					'Authorization' => 'Bearer ' . $token,
					'X-GitHub-Api-Version' => '2022-11-28',
				],
			]
		);
	}//end gitHubUser()

	/**
	 * Ask GitLab who the token belongs to.
	 *
	 * @param ApiTokenProbe $probe The probe, aimed at the base URL to call.
	 *
	 * @return IResponse The GitLab answer.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function gitLabUser(ApiTokenProbe $probe): IResponse {
		return $this->clientService->newClient()->get(
			$probe->apiUrl . '/user',
			['headers' => ['PRIVATE-TOKEN' => $probe->token]]
		);
	}//end gitLabUser()
}//end class
