<?php

/**
 * Turns an object-integrations provider call that threw into its response.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/changes/integrations-refusal-403/specs/generic-integrations/spec.md#requirement-the-object-integrations-endpoint-answers-a-provider-refusal-with-403
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Exception\NotImplementedException;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Service\Integration\IntegrationCatalogueInterface;
use OCA\OpenRegister\Service\Integration\QueryTimeContract;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * The failure answers of ObjectIntegrationsController: 501 or 404 for an unsupported or unknown
 * integration, 403 for a provider refusal, 503 for an unavailable provider, 404 or 500 otherwise.
 *
 * @spec openspec/changes/integrations-refusal-403/specs/generic-integrations/spec.md#requirement-the-object-integrations-endpoint-answers-a-provider-refusal-with-403
 */
final class IntegrationFailureResponses {

	/**
	 * Constructor.
	 *
	 * @param IntegrationCatalogueInterface $registry Tells an unknown integration from an unsupported operation.
	 * @param LoggerInterface               $logger   Logs an unexpected failure.
	 */
	public function __construct(
		private readonly IntegrationCatalogueInterface $registry,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * A provider call that threw, as its response: 501 or 404 for an unsupported or unknown
	 * integration, 403 for a provider refusal, 503 for an unavailable provider, 404 or 500 for any other failure.
	 *
	 * @param \Throwable $exception     The failure.
	 * @param string     $integrationId Integration id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/integrations-refusal-403/specs/generic-integrations/spec.md#requirement-the-object-integrations-endpoint-answers-a-provider-refusal-with-403
	 */
	public function respond(\Throwable $exception, string $integrationId): JSONResponse {
		if ($exception instanceof NotImplementedException) {
			return $this->notImplemented(exception: $exception, integrationId: $integrationId);
		}

		if ($exception instanceof ProviderUnavailableException) {
			return $this->unavailable(exception: $exception);
		}

		return $this->failure(exception: $exception, integrationId: $integrationId);
	}//end respond()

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
	private function notImplemented(NotImplementedException $exception, string $integrationId): JSONResponse {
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
	}//end notImplemented()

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
	private function unavailable(ProviderUnavailableException $exception): JSONResponse {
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
	}//end unavailable()

	/**
	 * A provider failure as a response: 404 for a linked thing that is not found, 500 otherwise.
	 *
	 * @param \Throwable $exception Exception.
	 * @param string $integrationId Integration id.
	 *
	 * @return JSONResponse
	 */
	private function failure(\Throwable $exception, string $integrationId): JSONResponse {
		if (self::isNotFound(exception: $exception) === true) {
			return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_NOT_FOUND);
		}

		return $this->internalError(exception: $exception, integrationId: $integrationId);
	}//end failure()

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
	private function internalError(\Throwable $exception, string $integrationId): JSONResponse {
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
	}//end internalError()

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
}//end class
