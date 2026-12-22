<?php

/**
 * CredentialListing — the credential metadata the index endpoint lists.
 *
 * Backs `GET /api/credentials`: the caller's own personal credentials, or with
 * `?scope=organisation` the credentials of an organisation the caller is a member of.
 * Metadata only; never a secret.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * The listing half of the credential controller.
 */
final class CredentialListing {
	/**
	 * The personal (owner-scoped) credential scope — the default when absent.
	 *
	 * @var string
	 */
	private const SCOPE_PERSONAL = 'personal';

	/**
	 * The organisation (membership-scoped) credential scope.
	 *
	 * @var string
	 */
	private const SCOPE_ORGANISATION = 'organisation';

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
	 * Every credential object, metadata only, or the 500 a failed listing answers.
	 *
	 * @return array|JSONResponse The credential objects, or the 500 answer.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function listCredentialObjects(): array|JSONResponse {
		try {
			$this->services->vault->objectService->setRegister(CredentialBrokerService::REGISTER)->setSchema(CredentialBrokerService::SCHEMA);
			return $this->services->vault->objectService->findAll();
		} catch (Throwable $e) {
			return new JSONResponse(['message' => 'Unable to list credentials'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end listCredentialObjects()

	/**
	 * The caller's own personal (scope-absent) credentials, serialised.
	 *
	 * @param array  $objects The credential objects.
	 * @param string $uid     The caller.
	 *
	 * @return array<int, array<string, mixed>> The caller's personal credentials.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function ownPersonal(array $objects, string $uid): array {
		$own = [];
		foreach ($objects as $object) {
			$data = $object->jsonSerialize();
			// Personal listing: the caller's own personal (scope-absent) credentials only.
			if (($data['scope'] ?? self::SCOPE_PERSONAL) === self::SCOPE_ORGANISATION) {
				continue;
			}

			if (($data['@self']['owner'] ?? null) === $uid) {
				$own[] = $data;
			}
		}

		return $own;
	}//end ownPersonal()

	/**
	 * List one organisation's credential metadata (members may read).
	 *
	 * Without an `organisation` param this is the caller's active organisation, of which
	 * the caller is a member by construction. With one (the organisation picker of the
	 * credential form), the caller must have access to that organisation, checked here
	 * rather than trusted from the client. No secret is ever included (design D4).
	 *
	 * @param string $uid The caller's UID.
	 *
	 * @return JSONResponse The organisation's credential metadata, or a static 403.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-organisation-credential-names-and-lets-the-admin-choose-its-organisation
	 */
	public function indexOrganisation(string $uid): JSONResponse {
		$activeOrg = $this->listedOrganisation(uid: $uid);
		if ($activeOrg === null) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		if ($activeOrg === '') {
			return new JSONResponse(['results' => []]);
		}

		$objects = $this->listCredentialObjects();
		if ($objects instanceof JSONResponse) {
			return $objects;
		}

		return new JSONResponse(['results' => $this->organisationCredentials(objects: $objects, organisation: $activeOrg)]);
	}//end indexOrganisation()

	/**
	 * The organisation whose credentials the index lists: the requested one, or the active one.
	 *
	 * @param string $uid The caller's UID.
	 *
	 * @return string|null The organisation uuid ('' for none), or null when the caller may not read the requested one.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-organisation-credential-names-and-lets-the-admin-choose-its-organisation
	 */
	private function listedOrganisation(string $uid): ?string {
		$organisations = $this->services->tokens->organisationService;
		$requested = trim((string)$this->request->getParam('organisation', ''));
		if ($requested === '') {
			return (string)($organisations->getActiveOrganisation()?->getUuid() ?? '');
		}

		if ($organisations->userHasAccessToOrganisation(organisationUuid: $requested, userId: $uid) === false) {
			return null;
		}

		return $requested;
	}//end listedOrganisation()

	/**
	 * The organisation-scoped credentials of one organisation, serialised.
	 *
	 * @param array  $objects      The credential objects.
	 * @param string $organisation The organisation uuid.
	 *
	 * @return array<int, array<string, mixed>> That organisation's credentials.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function organisationCredentials(array $objects, string $organisation): array {
		$results = [];
		foreach ($objects as $object) {
			$data = $object->jsonSerialize();
			if (($data['scope'] ?? self::SCOPE_PERSONAL) !== self::SCOPE_ORGANISATION) {
				continue;
			}

			if ((string)($data['organisation'] ?? '') === $organisation) {
				$results[] = $data;
			}
		}

		return $results;
	}//end organisationCredentials()

	/**
	 * Load a credential without RBAC (the management guard decides), or null when it does not load.
	 *
	 * @param string $id The credential UUID.
	 *
	 * @return ObjectEntity|null The credential, or null.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	public function loadCredential(string $id): ?ObjectEntity {
		try {
			return (new WriteCause())->asLookup(fn () => $this->services->vault->objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: CredentialBrokerService::REGISTER, schema: CredentialBrokerService::SCHEMA),
				_rbac: false
			));
		} catch (Throwable $e) {
			return null;
		}
	}//end loadCredential()
}//end class
