<?php

/**
 * CredentialUpdates: the update and share-save half of the credential controller.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialUpdateRequestInterface;
use OCA\OpenRegister\Service\Credential\CredentialUpdateRequests;
use OCA\OpenRegister\Service\Sharing\SharePrincipalDeriverInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Applies an update to a checked credential row, rotates its secret and saves the metadata and share list.
 */
final class CredentialUpdates {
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
	 * Apply the update request to a credential the guard checked, rotating its secret when it carries one.
	 *
	 * @param ObjectEntity $existing The credential the management guard checked.
	 * @param string       $id       The credential identifier as the route named it.
	 *
	 * @return JSONResponse The updated credential metadata, or a static error.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) CredentialUpdateRequests is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function update(ObjectEntity $existing, string $id): JSONResponse {
		// Raw property bag (no `@self` envelope / `id`): the update carries only
		// metadata, never a secret. The write goes to the row the guard checked, by its uuid.
		$stored = $existing->getObject();
		$update = CredentialUpdateRequests::fromRequest(request: $this->request);
		$data   = $this->acceptedUpdate(update: $update, stored: $stored);
		if ($data === null) {
			return new JSONResponse(['message' => 'Invalid credential request'], Http::STATUS_BAD_REQUEST);
		}

		$scope  = (string) ($stored['scope'] ?? 'personal');
		$target = new CredentialUpdateTarget(
			id: $id,
			uuid: (string) $existing->getUuid(),
			scope: ($scope === 'organisation') ? 'organisation' : 'personal',
			rotated: $update->rotatedSecret()
		);

		return $this->rotateAndSave(data: $data, target: $target);
	}//end update()

	/**
	 * Rotate the secret when the update carries one, then save the metadata.
	 *
	 * @param array                  $data   The data with the update applied.
	 * @param CredentialUpdateTarget $target The credential and the secret it rotates in.
	 *
	 * @return JSONResponse The updated credential metadata, or the 500.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function rotateAndSave(array $data, CredentialUpdateTarget $target): JSONResponse {
		$refusal = $this->rotateSecret(target: $target);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->saveUpdate(data: $data, target: $target);
	}//end rotateAndSave()

	/**
	 * The stored data with the update applied, or null when the update is refused.
	 *
	 * Refused when it would repoint the host, break the bounds, or widen an app-declared
	 * provider's credential to another app.
	 *
	 * @param CredentialUpdateRequestInterface $update The update.
	 * @param array<string, mixed>             $stored The credential data as stored.
	 *
	 * @return array<string, mixed>|null The updated data, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/app-declared-credential-providers/spec.md#requirement-a-declared-provider-is-usable-only-by-the-app-that-declared-it
	 */
	private function acceptedUpdate(CredentialUpdateRequestInterface $update, array $stored): ?array {
		$data = $update->applyTo(data: $stored);
		if ($this->isInvalidUpdate(update: $update, data: $data) === true
			|| (new CredentialProviderAdmission(services: $this->services))->widensDeclaredProvider(before: $stored, after: $data) === true
		) {
			return null;
		}

		return $data;
	}//end acceptedUpdate()

	/**
	 * Whether the updated data would repoint the credential's host or break its bounds.
	 *
	 * @param CredentialUpdateRequestInterface $update The update.
	 * @param array                            $data   The data with the update applied.
	 *
	 * @return bool True when the update is refused as an invalid request.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function isInvalidUpdate(CredentialUpdateRequestInterface $update, array $data): bool {
		return $update->wouldRepointHost(data: $data) === true || $update->exceedsBounds(data: $data) === true;
	}//end isInvalidUpdate()

	/**
	 * Write the rotated secret to the vault, when the update carries one.
	 *
	 * The secret is written before the metadata, as OAuth2RefreshService::persist
	 * does: a failed rotation then leaves the whole credential as it was, so the
	 * 500 is true. Caught, and logged by class only: a vault fault escaping here
	 * would reach Nextcloud's own handler, which logs the trace with its
	 * arguments, and the core CredentialsManager::store frame below put() holds
	 * the secret unredacted.
	 *
	 * @param CredentialUpdateTarget $target The credential and the secret it rotates in.
	 *
	 * @return JSONResponse|null The 500 when the rotation failed, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function rotateSecret(CredentialUpdateTarget $target): ?JSONResponse {
		if ($target->rotated === null) {
			return null;
		}

		try {
			$this->services->vault->credentialStore->put($target->uuid, $target->rotated, $target->scope);
		} catch (Throwable $e) {
			$this->services->session->logger->error(
				'[CredentialController] could not rotate a credential secret: ' . $e::class,
				['credentialId' => $target->id]
			);

			return new JSONResponse(['message' => 'Unable to update credential'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return null;
	}//end rotateSecret()

	/**
	 * Save the updated metadata to the checked row and answer with it.
	 *
	 * @param array                  $data   The data with the update applied.
	 * @param CredentialUpdateTarget $target The credential and whether its secret was rotated.
	 *
	 * @return JSONResponse The updated credential metadata, or the 500.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function saveUpdate(array $data, CredentialUpdateTarget $target): JSONResponse {
		try {
			$saved = $this->saveCredentialData(data: $data, uuid: $target->uuid);
		} catch (Throwable $e) {
			$this->services->session->logger->error(
				'[CredentialController] could not save a credential update: ' . $e::class,
				['credentialId' => $target->id]
			);

			return new JSONResponse(['message' => $this->failedUpdateMessage(target: $target)], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($saved->jsonSerialize());
	}//end saveUpdate()

	/**
	 * What a failed metadata save tells the caller.
	 *
	 * The secret is already rotated when the update carried one, so say that rather than
	 * "nothing changed".
	 *
	 * @param CredentialUpdateTarget $target The credential and whether its secret was rotated.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function failedUpdateMessage(CredentialUpdateTarget $target): string {
		if ($target->rotated !== null) {
			return 'The secret was rotated, but the other changes could not be saved';
		}

		return 'Unable to update credential';
	}//end failedUpdateMessage()

	/**
	 * Store the share list on the credential, with its derived principal lists recomputed.
	 *
	 * @param ObjectEntity                     $existing   The credential the guard checked.
	 * @param array<int, array<string, mixed>> $sharedWith The validated share entries.
	 *
	 * @return JSONResponse The stored share list, or the static 500.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-a-brokered-credential-carries-a-principal-share-list
	 */
	public function saveShares(ObjectEntity $existing, array $sharedWith): JSONResponse {
		$data = $existing->getObject();
		$data[SharePrincipalDeriverInterface::PROP_SHARED_WITH] = $sharedWith;
		$data = $this->services->tokens->shareDeriver->apply(object: $data);

		try {
			$saved = $this->saveCredentialData(data: $data, uuid: (string) $existing->getUuid());
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Unable to update shares'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$savedData = $saved->getObject();

		return new JSONResponse(
			(new CredentialShareRequest(services: $this->services, request: $this->request))->sharePayload(
				sharedWith: ($savedData[SharePrincipalDeriverInterface::PROP_SHARED_WITH] ?? []),
				data: $savedData
			)
		);
	}//end saveShares()

	/**
	 * Save credential data to the credential row with this uuid.
	 *
	 * @param array<string, mixed> $data The credential data.
	 * @param string               $uuid The row's uuid.
	 *
	 * @return ObjectEntity The saved credential.
	 *
	 * @throws Throwable When the save fails.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function saveCredentialData(array $data, string $uuid): ObjectEntity {
		return $this->services->vault->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: CredentialBrokerService::REGISTER, schema: CredentialBrokerService::SCHEMA),
				uuid: $uuid
			)
		);
	}//end saveCredentialData()
}//end class
