<?php

/**
 * OpenRegister integration dispatch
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

use OCA\OpenRegister\Exception\NotImplementedException;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Service\Integration\IdempotencyConflictException;
use OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationCatalogueInterface;
use OCA\OpenRegister\Service\Integration\QueryTimeContract;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Calls an object integration's provider for ObjectIntegrationsController
 * and answers its outcome: 200 (or 204 for a delete) with the body, 400 for
 * an invalid argument, 409 for an idempotency conflict, 404 for an unknown
 * integration or a not-found, 501 per the query-time contract, 503 when the
 * provider is unavailable and 500 otherwise.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class IntegrationDispatch {

	/**
	 * Dispatches through the integration registry and logs internal errors.
	 *
	 * @param IntegrationCatalogueInterface $registry The integration registry.
	 * @param LoggerInterface               $logger   Logs a call that failed with an internal error.
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public function __construct(
		private readonly IntegrationCatalogueInterface $registry,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
	 * A provider call that threw, as its response: 501 or 404 for an unsupported or unknown
	 * integration, 403 for a provider refusal, 503 for an unavailable provider, 404 or 500 for any other failure.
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
	 * Translate `ProviderUnavailableException` to its envelope carrying the
	 * documented cause payload (AD-23): 403 when the provider refused the
	 * caller (cause `provider-auth`, the upstream answered 401 or 403), so
	 * "you may not see this" stays apart from "the service is down"; 503
	 * for every other cause.
	 *
	 * @param ProviderUnavailableException $exception Exception.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/integrations-refusal-403/specs/generic-integrations/spec.md#requirement-the-object-integrations-endpoint-answers-a-provider-refusal-with-403
	 */
	private function respondUnavailable(ProviderUnavailableException $exception): JSONResponse {
		$status = Http::STATUS_SERVICE_UNAVAILABLE;
		if ($exception->getCause() === ProviderUnavailableException::CAUSE_PROVIDER_AUTH) {
			$status = Http::STATUS_FORBIDDEN;
		}

		return new JSONResponse(
			[
				'message' => $exception->getMessage(),
				'code' => $status,
				'details' => $exception->getDetails(),
			],
			$status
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
