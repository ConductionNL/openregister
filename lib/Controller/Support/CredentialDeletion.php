<?php

/**
 * CredentialDeletion — deleting a credential and refusing while it is still referenced.
 *
 * Backs `DELETE /api/credentials/{id}`: answers 409 with the references while an app still
 * points at the credential (#2706, unless force=true), otherwise deletes the object and its
 * vault secret.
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

use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * The delete half of the credential controller.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
 */
final class CredentialDeletion {
	/**
	 * The answer when the credential is deleted but its stored secret is not.
	 */
	private const SECRET_LEFT = 'The credential was deleted, but its stored secret could not be removed. '
		.'An administrator must remove it from the credential store.';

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
	 * Delete the credential row and then its vault secret.
	 *
	 * The secret goes only once the row is gone, so a failed delete keeps both.
	 *
	 * @param string $uuid  The credential UUID.
	 * @param string $scope The credential's scope (its vault owner).
	 *
	 * @return JSONResponse An empty success payload, or the static 500.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/changes/credential-delete-secret-failure/specs/credential-broker/spec.md
	 */
	public function deleteCredential(string $uuid, string $scope): JSONResponse {
		try {
			$this->services->vault->objectService->deleteObject(
				deletion: new ObjectDeletion(
					uuid: $uuid,
					target: new ObjectFindTarget(register: CredentialBrokerStoreInterface::REGISTER, schema: CredentialBrokerStoreInterface::SCHEMA)
				)
			);
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Unable to delete credential'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return $this->removeSecret(uuid: $uuid, scope: $scope);
	}//end deleteCredential()

	/**
	 * Remove a deleted credential's stored secret, naming the credential when the store cannot.
	 *
	 * The object is already gone, so a failure here would otherwise leave the secret
	 * stored with nothing pointing at it and nobody told which one it was.
	 *
	 * @param string $uuid  The credential UUID.
	 * @param string $scope The credential's scope (its vault owner).
	 *
	 * @return JSONResponse The success payload, or a 500 naming the credential.
	 *
	 * @spec openspec/changes/credential-delete-secret-failure/specs/credential-broker/spec.md
	 */
	private function removeSecret(string $uuid, string $scope): JSONResponse {
		try {
			$this->services->vault->credentialStore->delete($uuid, $scope);
		} catch (Throwable $e) {
			return new JSONResponse(['message' => self::SECRET_LEFT, 'id' => $uuid], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(['message' => 'Deleted']);
	}//end removeSecret()

	/**
	 * Refuse deleting a credential something still points at, unless `force=true` is sent.
	 *
	 * A deleted credential that an app still references fails only at run time,
	 * with a message that reads as "your key is missing" (#2706). The 409 names
	 * every reference, so the owner repoints them first. `force=true` deletes
	 * anyway, for a reference left by an app that is gone.
	 *
	 * @param string $uuid The credential UUID.
	 *
	 * @return JSONResponse|null A 409 with the references, or null to go ahead.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
	 */
	public function stillReferenced(string $uuid): ?JSONResponse {
		$finder = $this->services->platform->references;
		if ($finder === null || $this->forceRequested() === true) {
			return null;
		}

		$references = $finder->of(credentialId: $uuid);
		if ($references === []) {
			return null;
		}

		return new JSONResponse(
			[
				'message'    => $this->stillInUseMessage(),
				'references' => $references,
			],
			Http::STATUS_CONFLICT
		);
	}//end stillReferenced()

	/**
	 * Whether the delete request carries `force=true` (or `force=1`).
	 *
	 * @return bool True to delete a credential that is still referenced.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
	 */
	private function forceRequested(): bool {
		return in_array($this->request->getParam('force'), [true, 'true', '1'], true);
	}//end forceRequested()

	/**
	 * The still-in-use refusal, in the caller's language when l10n is wired.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
	 */
	private function stillInUseMessage(): string {
		$message = 'This credential is still in use. Point these settings at another credential first, or delete with force=true.';
		if ($this->services->platform->l10n === null) {
			return $message;
		}

		return $this->services->platform->l10n->t($message);
	}//end stillInUseMessage()
}//end class
