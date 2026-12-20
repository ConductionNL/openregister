<?php

/**
 * CredentialShareRequest — the share list a credential share request carries, and the share payload it answers.
 *
 * Validates the `sharedWith` entries of `PUT /api/credentials/{id}/shares` (user or group,
 * non-blank id, default permission `use`) and shapes the `{sharedWith, sharedUsers, sharedGroups}`
 * answer of the share endpoints.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Sharing\SharePrincipalDeriverInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The share-list request and answer shapes of the credential controller.
 */
final class CredentialShareRequest {
	/**
	 * Constructor.
	 *
	 * @param CredentialControllerServices $services The credential controller services.
	 * @param IRequest                     $request  The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The share list the request asks for, validated, with each entry's permission defaulted.
	 *
	 * Rejects rather than silently drops: an owner who mistypes a principal should be told,
	 * not left believing they granted access they did not.
	 *
	 * @return array<int, array<string, mixed>>|JSONResponse The entries, or the static 400.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-a-brokered-credential-carries-a-principal-share-list
	 */
	public function requestedShareEntries(): array|JSONResponse {
		$requested = $this->request->getParam(SharePrincipalDeriverInterface::PROP_SHARED_WITH);
		if (is_array($requested) === false) {
			return new JSONResponse(['message' => 'sharedWith must be an array'], Http::STATUS_BAD_REQUEST);
		}

		$valid = $this->services->tokens->shareDeriver->validEntries(sharedWith: $requested);
		if (count($valid) !== count($requested)) {
			return new JSONResponse(
				['message' => 'Every share entry needs a type of user or group and a non-blank id'],
				Http::STATUS_BAD_REQUEST
			);
		}

		return $this->withDefaultPermission(entries: $valid);
	}//end requestedShareEntries()

	/**
	 * The share entries with a missing permission set to `use`.
	 *
	 * An entry without a permission means `use`, the only thing a credential share grants;
	 * stored as null it failed the schema (permission is a string) with a 500.
	 *
	 * @param array<int, array<string, mixed>> $entries The valid share entries.
	 *
	 * @return array<int, array<string, mixed>> The entries, each with a permission.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-a-brokered-credential-carries-a-principal-share-list
	 */
	private function withDefaultPermission(array $entries): array {
		foreach ($entries as $index => $entry) {
			$entries[$index]['permission'] = ($entry['permission'] ?? 'use');
		}

		return $entries;
	}//end withDefaultPermission()

	/**
	 * The share-list answer: the entries and the principal lists derived from them.
	 *
	 * @param mixed                $sharedWith The share entries to answer with.
	 * @param array<string, mixed> $data       The credential data holding the derived lists.
	 *
	 * @return array<string, mixed> `{sharedWith, sharedUsers, sharedGroups}`.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
	 */
	public function sharePayload(mixed $sharedWith, array $data): array {
		return [
			'sharedWith' => $sharedWith,
			'sharedUsers' => ($data[SharePrincipalDeriverInterface::PROP_SHARED_USERS] ?? []),
			'sharedGroups' => ($data[SharePrincipalDeriverInterface::PROP_SHARED_GROUPS] ?? []),
		];
	}//end sharePayload()
}//end class
