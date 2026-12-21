<?php

/**
 * Runs an object integration call on its provider and answers it.
 *
 * The provider is resolved from the integration catalogue (an unregistered
 * id throws NotImplementedException). A call answers 200 with its body (a
 * delete 204), an invalid argument 400 and an idempotency conflict 409. An operation the provider does not support answers 501 with the
 * QueryTimeContract envelope (404 when the integration is not registered at
 * all), an unavailable provider answers 503 with its details, an exception
 * carrying code 404 answers 404, and anything else is logged and answers 500.
 * Split out of ObjectIntegrationsController.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Exception\NotImplementedException;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Service\Integration\IdempotencyConflictException;
use OCA\OpenRegister\Service\Integration\IntegrationCatalogueInterface;
use OCA\OpenRegister\Service\Integration\QueryTimeContract;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Provider resolution, dispatch and the failure answers of the object integration endpoints.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class ObjectIntegrationDispatch {

	/**
	 * Constructor.
	 *
	 * @param IntegrationCatalogueInterface $registry Tells an unregistered integration from an unsupported operation.
	 * @param LoggerInterface               $logger   Logs the unexpected failures.
	 */
	public function __construct(
		private readonly IntegrationCatalogueInterface $registry,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Dispatch a delete: 204 when the provider deleted, the failure's status otherwise.
	 *
	 * Unlike dispatch(), an invalid argument is not a 400 here: every failure
	 * is answered by respondThrown(), as the delete endpoint always has.
	 *
	 * @param string   $integrationId Integration id.
	 * @param callable $callback      Function that receives the resolved provider and deletes.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function dispatchDelete(string $integrationId, callable $callback): JSONResponse {
		try {
			$callback($this->resolveProvider(integrationId: $integrationId));
			return new JSONResponse(null, Http::STATUS_NO_CONTENT);
		} catch (\Throwable $e) {
			return $this->respondThrown(exception: $e, integrationId: $integrationId);
		}
	}//end dispatchDelete()

	/**
	 * Shared dispatch helper for the non-DELETE methods.
	 *
	 * Called only once the access guard allowed the call (`guard ?? dispatch`),
	 * so the access check always comes before any provider call.
	 *
	 * @param string $integrationId Integration id.
	 * @param callable $callback Function that receives the resolved
	 *                           provider and returns the response body.
	 *
	 * @return JSONResponse 200 with the body, or the failure's status.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function dispatch(string $integrationId, callable $callback): JSONResponse {
		try {
			$provider = $this->resolveProvider(integrationId: $integrationId);
			$body = $callback($provider);
			return new JSONResponse($body, Http::STATUS_OK);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (IdempotencyConflictException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		} catch (\Throwable $e) {
			return $this->respondThrown(exception: $e, integrationId: $integrationId);
		}
	}//end dispatch()

	/**
	 * Resolve the named integration or throw an HttpException-ish
	 * 404 response via NotImplementedException-shaped fallback.
	 *
	 * @param string $integrationId Integration id.
	 *
	 * @return \OCA\OpenRegister\Service\Integration\IntegrationProvider
	 *
	 * @throws NotImplementedException When the id is not registered —
	 *                                 chosen for symmetry with the
	 *                                 query-time contract.
	 */
	private function resolveProvider(string $integrationId) {
		$provider = $this->registry->get($integrationId);
		if ($provider === null) {
			$registered = $this->registry->listIds();
			sort($registered);
			$hint = '(no providers registered)';
			if ($registered !== []) {
				$hint = implode(', ', $registered);
			}

			throw new NotImplementedException(
				message: sprintf("Integration '%s' is not registered. Registered: %s", $integrationId, $hint)
			);
		}

		return $provider;
	}//end resolveProvider()

	/**
	 * Whether a provider failure means "no such linked thing" (an exception carrying code 404).
	 *
	 * @param \Throwable $exception The failure.
	 *
	 * @return bool True for a not-found.
	 */
	private static function isNotFound(\Throwable $exception): bool {
		return $exception instanceof \Exception && $exception->getCode() === Http::STATUS_NOT_FOUND;
	}//end isNotFound()

	/**
	 * A provider call that threw, as its response: 501 or 404 for an unsupported or unknown
	 * integration, 503 for an unavailable provider, 404 or 500 for any other failure.
	 *
	 * @param \Throwable $exception     The failure.
	 * @param string     $integrationId Integration id.
	 *
	 * @return JSONResponse
	 */
	private function respondThrown(\Throwable $exception, string $integrationId): JSONResponse {
		if ($exception instanceof NotImplementedException) {
			return $this->respondNotImplemented(exception: $exception, integrationId: $integrationId);
		}

		if ($exception instanceof ProviderUnavailableException) {
			return $this->respondUnavailable(exception: $exception);
		}

		return $this->respondFailure(exception: $exception, integrationId: $integrationId);
	}//end respondThrown()

	/**
	 * Translate `NotImplementedException` to the 501 envelope shape
	 * documented in QueryTimeContract::buildHttpBody().
	 *
	 * @param NotImplementedException $exception Exception.
	 * @param string $integrationId Integration id.
	 *
	 * @return JSONResponse
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) QueryTimeContract is a final utility/value
	 *   class with only static constants and a static factory method; it has no
	 *   instance state and is not registered in the DI container, so injection
	 *   would require a needless wrapper class.
	 */
	private function respondNotImplemented(NotImplementedException $exception, string $integrationId): JSONResponse {
		$registered = $this->registry->get($integrationId);
		if ($registered === null) {
			// "Integration not registered" semantically belongs to 404
			// rather than 501. The QueryTimeContract envelope is only
			// the right shape when the integration EXISTS but doesn't
			// support the requested operation.
			return new JSONResponse(
				['message' => $exception->getMessage()],
				Http::STATUS_NOT_FOUND
			);
		}

		return new JSONResponse(
			QueryTimeContract::buildHttpBody($exception, $integrationId),
			QueryTimeContract::HTTP_NOT_IMPLEMENTED
		);
	}//end respondNotImplemented()

	/**
	 * Translate `ProviderUnavailableException` to a 503 envelope
	 * carrying the documented cause payload (AD-23).
	 *
	 * @param ProviderUnavailableException $exception Exception.
	 *
	 * @return JSONResponse
	 */
	private function respondUnavailable(ProviderUnavailableException $exception): JSONResponse {
		return new JSONResponse(
			[
				'message' => $exception->getMessage(),
				'code' => Http::STATUS_SERVICE_UNAVAILABLE,
				'details' => $exception->getDetails(),
			],
			Http::STATUS_SERVICE_UNAVAILABLE
		);
	}//end respondUnavailable()

	/**
	 * A provider failure as a response: 404 for a linked thing that is not found, 500 otherwise.
	 *
	 * @param \Throwable $exception Exception.
	 * @param string $integrationId Integration id.
	 *
	 * @return JSONResponse
	 */
	private function respondFailure(\Throwable $exception, string $integrationId): JSONResponse {
		if (self::isNotFound(exception: $exception) === true) {
			return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_NOT_FOUND);
		}

		return $this->respondInternalError(exception: $exception, integrationId: $integrationId);
	}//end respondFailure()

	/**
	 * Translate any other throwable to a generic 500.
	 *
	 * Per ADR-005 the real exception is logged server-side; the
	 * client gets a static message.
	 *
	 * @param \Throwable $exception Exception.
	 * @param string $integrationId Integration id.
	 *
	 * @return JSONResponse
	 */
	private function respondInternalError(\Throwable $exception, string $integrationId): JSONResponse {
		if ($exception->getCode() === Http::STATUS_NOT_FOUND) {
			return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_NOT_FOUND);
		}

		$this->logger->error(
			sprintf('[ObjectIntegrationsController] dispatch failed for %s', $integrationId),
			['exception' => $exception]
		);
		return new JSONResponse(
			['message' => 'Integration call failed'],
			Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end respondInternalError()
}//end class
