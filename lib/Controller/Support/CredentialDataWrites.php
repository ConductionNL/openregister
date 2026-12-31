<?php

/**
 * CredentialDataWrites: the credential row and share-list writes of the credential controller.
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
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Writes a credential row and its share list for the credential controller.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialDataWrites {
	/**
	 * The property the share list lives in (SharePrincipalDeriverInterface::PROP_SHARED_WITH).
	 *
	 * @var string
	 */
	private const SHARED_WITH = 'sharedWith';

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
		$data[self::SHARED_WITH] = $sharedWith;
		$data = $this->services->tokens->shareDeriver->apply(object: $data);

		try {
			$saved = $this->saveCredentialData(data: $data, uuid: (string) $existing->getUuid());
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Unable to update shares'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($this->payloadOf(saved: $saved));
	}//end saveShares()

	/**
	 * The share payload of a saved credential.
	 *
	 * @param ObjectEntity $saved The saved credential.
	 *
	 * @return array<string, mixed> The share payload.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-a-brokered-credential-carries-a-principal-share-list
	 */
	private function payloadOf(ObjectEntity $saved): array {
		$data  = $saved->getObject();
		$share = new CredentialShareRequest(services: $this->services, request: $this->request);

		return $share->sharePayload(sharedWith: ($data[self::SHARED_WITH] ?? []), data: $data);
	}//end payloadOf()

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
				target: new ObjectFindTarget(register: CredentialBrokerStoreInterface::REGISTER, schema: CredentialBrokerStoreInterface::SCHEMA),
				uuid: $uuid
			)
		);
	}//end saveCredentialData()
}//end class
