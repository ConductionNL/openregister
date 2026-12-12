<?php

/**
 * ConsumersController handles REST API endpoints for consumer management.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @psalm-suppress UnusedClass
 */

namespace OCA\OpenRegister\Controller;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Controller\Support\ConsumersControllerServices;
use OCA\OpenRegister\Db\Consumer;
use OCA\OpenRegister\Db\ConsumerMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Service\Consumer\ConsumerSecretMask;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCA\OpenRegister\Service\Rbac\TokenGrantRenewals;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Provides REST API endpoints for managing API consumers.
 *
 * @package OCA\OpenRegister\Controller
 *
 * @spec openspec/specs/openapi-generation/spec.md
 */
class ConsumersController extends Controller {
	/**
	 * The consumer database mapper
	 *
	 * @var ConsumerMapperInterface
	 */
	private readonly ConsumerMapperInterface $consumerMapper;

	/**
	 * The localization service
	 *
	 * @var IL10N
	 */
	private readonly IL10N $l10n;

	/**
	 * The verbs this instance knows, and why a token grant cannot be issued.
	 *
	 * @var ObjectGrantsInterface
	 */
	private readonly ObjectGrantsInterface $grants;

	/**
	 * Who is changing a consumer, for the recorded renewal.
	 *
	 * @var IUserSession|null
	 */
	private readonly ?IUserSession $userSession;

	/**
	 * Masks consumer secrets in responses and keeps them on save.
	 *
	 * @var ConsumerSecretMask
	 */
	private readonly ConsumerSecretMask $secretMask;

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request  The request object
	 * @param ConsumersControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		ConsumersControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->consumerMapper = $services->consumerMapper;
		$this->l10n = $services->l10n;
		$this->grants = $services->grants;
		$this->userSession = $services->userSession;
		$this->secretMask = new ConsumerSecretMask();
	}//end __construct()

	/**
	 * List all consumers, with their secrets masked.
	 *
	 * @return JSONResponse The list of consumers
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	public function index(): JSONResponse {
		$consumers = $this->consumerMapper->findAll();

		return new JSONResponse(
			[
				'results' => array_map(
					fn ($consumer): array => $this->secretMask->masked(consumer: $consumer),
					$consumers
				),
				'total' => $this->consumerMapper->getTotalCallCount(),
			]
		);

	}//end index()

	/**
	 * Get a single consumer, with its secrets masked.
	 *
	 * @param int $id The consumer ID
	 *
	 * @return JSONResponse The consumer data or error
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	public function show(int $id): JSONResponse {
		try {
			$consumer = $this->consumerMapper->find($id);
			return new JSONResponse($this->secretMask->masked(consumer: $consumer));
		} catch (DoesNotExistException $exception) {
			return new JSONResponse(['error' => $this->l10n->t('Consumer not found')], 404);
		}

	}//end show()

	/**
	 * Create a new consumer.
	 *
	 * The only response that carries the consumer's secrets in the clear.
	 *
	 * @return JSONResponse The created consumer
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	public function create(): JSONResponse {
		$data = $this->request->getParams();

		// Remove framework-injected params.
		unset($data['_route']);

		$refusal = $this->grantRefusal(data: $data);
		if ($refusal !== null) {
			return new JSONResponse(['error' => $refusal], 400);
		}

		$data['created'] = new DateTime();
		$data['updated'] = new DateTime();

		$consumer = $this->consumerMapper->createFromArray($data);

		return new JSONResponse($consumer, 201);
	}//end create()

	/**
	 * Update a consumer; a secret submitted as the mask keeps its stored value.
	 *
	 * @param int $id The consumer ID
	 *
	 * @return JSONResponse The updated consumer or error
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	public function update(int $id): JSONResponse {
		try {
			$data = $this->request->getParams();

			unset($data['_route'], $data['id']);

			$refusal = $this->grantRefusal(data: $data);
			if ($refusal !== null) {
				return new JSONResponse(['error' => $refusal], 400);
			}

			$data['updated'] = new DateTime();
			$data = $this->withStoredSecrets(id: $id, data: $this->withRecordedRenewal(id: $id, data: $data));

			$consumer = $this->consumerMapper->updateFromArray($id, $data);

			return new JSONResponse($this->secretMask->masked(consumer: $consumer));
		} catch (DoesNotExistException $exception) {
			return new JSONResponse(['error' => $this->l10n->t('Consumer not found')], 404);
		}

	}//end update()

	/**
	 * Why the token grant in a consumer's configuration may not be saved, or null when it may.
	 *
	 * Consumers are managed by admins, who hold every verb, so the issuer's
	 * verbs are the catalogue's.
	 *
	 * @param array<string, mixed> $data The submitted consumer.
	 *
	 * @return string|null The reason, or null when there is no grant or it may be saved.
	 */
	private function grantRefusal(array $data): ?string {
		// The grant is enforced from `authorizationConfiguration` (the column the
		// authorization service hands to the grant source); `configuration` is
		// the older spelling and is still checked so neither key skips the validator.
		foreach (['authorizationConfiguration', 'configuration'] as $key) {
			$configuration = ($data[$key] ?? null);
			if (is_array($configuration) === false || array_key_exists(ObjectGrantsInterface::TOKEN_GRANT_KEY, $configuration) === false) {
				continue;
			}

			$grant = $configuration[ObjectGrantsInterface::TOKEN_GRANT_KEY];
			if (is_array($grant) === false) {
				return 'a grant must be an object';
			}

			$refusal = $this->grants->tokenGrantRefusal(
				issue: new TokenGrantIssue(grant: $grant, issuerVerbs: $this->grants->verbs(), now: new DateTimeImmutable())
			);
			if ($refusal !== null) {
				return $refusal;
			}
		}

		return null;
	}//end grantRefusal()

	/**
	 * The submitted consumer with the renewal of its grant recorded.
	 *
	 * A changed end date on the grant in `authorizationConfiguration` appends
	 * one renewal (actor, moment, old and new end date) to the renewals the
	 * stored consumer carries; a submission without that grant is unchanged.
	 *
	 * @param int                  $id   The consumer being updated.
	 * @param array<string, mixed> $data The submitted consumer.
	 *
	 * @return array<string, mixed> The consumer to store.
	 *
	 * @throws DoesNotExistException When the consumer does not exist.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	private function withRecordedRenewal(int $id, array $data): array {
		$configuration = ($data['authorizationConfiguration'] ?? null);
		if (is_array($configuration) === false || is_array(($configuration[ObjectGrantsInterface::TOKEN_GRANT_KEY] ?? null)) === false) {
			return $data;
		}

		$stored = $this->consumerMapper->find($id)->getAuthorizationConfiguration();

		$configuration[TokenGrantRenewals::KEY] = TokenGrantRenewals::after(
			previousGrant: ($stored[ObjectGrantsInterface::TOKEN_GRANT_KEY] ?? null),
			grant: $configuration[ObjectGrantsInterface::TOKEN_GRANT_KEY],
			renewals: ($stored[TokenGrantRenewals::KEY] ?? []),
			actor: (string) $this->userSession?->getUser()?->getUID(),
			at: (new DateTimeImmutable())->format(DATE_ATOM)
		);
		$data['authorizationConfiguration'] = $configuration;

		return $data;
	}//end withRecordedRenewal()

	/**
	 * The submitted consumer with every masked secret replaced by the stored one.
	 *
	 * @param int                  $id   The consumer being updated.
	 * @param array<string, mixed> $data The submitted consumer.
	 *
	 * @return array<string, mixed> The consumer to store.
	 *
	 * @throws DoesNotExistException When the consumer does not exist.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	private function withStoredSecrets(int $id, array $data): array {
		$configuration = ($data['authorizationConfiguration'] ?? null);
		if (is_array($configuration) === false || $this->secretMask->carriesMask(configuration: $configuration) === false) {
			return $data;
		}

		$data['authorizationConfiguration'] = $this->secretMask->restored(
			submitted: $configuration,
			stored: $this->consumerMapper->find($id)->getAuthorizationConfiguration()
		);

		return $data;
	}//end withStoredSecrets()

	/**
	 * Delete a consumer.
	 *
	 * @param int $id The consumer ID
	 *
	 * @return JSONResponse Empty response or error
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	public function destroy(int $id): JSONResponse {
		try {
			$consumer = $this->consumerMapper->find($id);
			$this->consumerMapper->delete($consumer);

			return new JSONResponse([]);
		} catch (DoesNotExistException $exception) {
			return new JSONResponse(['error' => $this->l10n->t('Consumer not found')], 404);
		}

	}//end destroy()

	/**
	 * Partially update a consumer.
	 *
	 * @param int $id The consumer ID
	 *
	 * @return JSONResponse The updated consumer or error
	 *
	 * @spec openspec/specs/openapi-generation/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function patch(int $id): JSONResponse {
		return $this->update(id: $id);
	}//end patch()
}//end class
