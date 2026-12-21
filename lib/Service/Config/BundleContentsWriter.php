<?php

/**
 * Writes a signed bundle file into a GitHub repository through the credential broker.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use RuntimeException;

/**
 * Commits one bundle file with the contents API. The broker makes the call
 * with the token it custodies (Doriath/NC vault); this class never sees it.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
class BundleContentsWriter {

	/**
	 * Constructor.
	 *
	 * @param FederatedConfigTransport $transport Its broker makes the GitHub call.
	 */
	public function __construct(
		private readonly FederatedConfigTransport $transport,
	) {
	}//end __construct()

	/**
	 * Write the signed bundle into the target repo through the broker. A path, never a full URL.
	 *
	 * @param ConfigPublishRequest $request The type and the brokered target.
	 * @param array                $bundle  The signed bundle.
	 *
	 * @return int The HTTP status of the write.
	 *
	 * @throws RuntimeException When the push fails.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function write(ConfigPublishRequest $request, array $bundle): int {
		$target = $request->destination->target;
		$result = $this->brokerCall(
			destination: $request->destination,
			call: GitHubApiCall::put(
				path: sprintf('/repos/%s/contents/%s', $target->repo, ltrim($target->path, '/')),
				body: self::contentsBody(request: $request, bundle: $bundle)
			)
		);

		$status = (int)($result['status'] ?? 0);
		if ($status < 200 || $status >= 300) {
			throw new RuntimeException(sprintf('GitHub publish failed (%d).', $status));
		}

		return $status;
	}//end write()

	/**
	 * The contents-API request body that commits the bundle file.
	 *
	 * @param ConfigPublishRequest $request The type and the brokered target.
	 * @param array                $bundle  The signed bundle.
	 *
	 * @return string The JSON body.
	 */
	private static function contentsBody(ConfigPublishRequest $request, array $bundle): string {
		return (string)json_encode(
			[
				'message' => sprintf('Publish %s configuration', $request->typeId),
				'content' => base64_encode((string)json_encode($bundle, JSON_PRETTY_PRINT)),
				'branch' => $request->destination->target->branch,
			]
		);
	}//end contentsBody()

	/**
	 * One GitHub call through the credential broker, as the destination's app and user.
	 *
	 * @param BrokeredPublishTarget $destination The broker credential and the identity to call as.
	 * @param GitHubApiCall         $call        The method, path and body of the request.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The broker's answer.
	 */
	private function brokerCall(BrokeredPublishTarget $destination, GitHubApiCall $call): array {
		return $this->transport->broker->request(
			credentialId: $destination->credentialId,
			appId: $destination->identity->appId,
			method: $call->method,
			path: $call->path,
			headers: ['Accept' => 'application/vnd.github+json'],
			body: $call->body,
			actingUserId: $destination->identity->actingUserId
		);
	}//end brokerCall()
}//end class
