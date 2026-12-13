<?php

/**
 * ProviderUnavailableException — external provider can't be reached.
 *
 * Thrown by ExternalIntegrationRouter when the upstream service or
 * the OpenConnector source itself is unavailable. The `cause` field
 * distinguishes connector-down ("Reconfigure connector") from
 * upstream-down ("Service offline") so the UI renders the right
 * actionable message (AD-23).
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

/**
 * External-integration call failed because the upstream or the
 * connector itself is unavailable.
 */
class ProviderUnavailableException extends \RuntimeException {

	/**
	 * Permitted cause values.
	 */
	public const CAUSE_OPENCONNECTOR_DOWN = 'openconnector-down';
	public const CAUSE_OPENCONNECTOR_SOURCE_MISSING = 'openconnector-source-missing';
	public const CAUSE_UPSTREAM_SERVICE_DOWN = 'upstream-service-down';
	public const CAUSE_PROVIDER_AUTH = 'provider-auth';
	public const CAUSE_CONNECTOR_CANNOT_WITHHOLD_BODIES = 'connector-cannot-withhold-bodies';

	/**
	 * The cause classification.
	 *
	 * @var string
	 */
	private string $cause;

	/**
	 * The HTTP status the upstream answered, when the failure came from one.
	 *
	 * @var integer|null
	 */
	private ?int $upstreamStatus;

	/**
	 * Constructor.
	 *
	 * @param string $message Human-readable explanation.
	 * @param string $cause One of the CAUSE_* constants.
	 * @param \Throwable|null $previous Optional wrapped throwable.
	 * @param int|null $upstreamStatus The HTTP status the upstream answered, when it did.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-exception-all/tasks.md#task-2
	 */
	public function __construct(string $message, string $cause, ?\Throwable $previous = null, ?int $upstreamStatus = null) {
		parent::__construct(message: $message, code: 0, previous: $previous);
		$this->cause          = $cause;
		$this->upstreamStatus = $upstreamStatus;
	}//end __construct()

	/**
	 * The HTTP status the upstream answered, or null when the failure did not come from an answer.
	 *
	 * @return integer|null
	 */
	public function getUpstreamStatus(): ?int {
		return $this->upstreamStatus;
	}//end getUpstreamStatus()

	/**
	 * Whether the upstream answered that the requested item does not exist (404 or 410).
	 *
	 * @return bool
	 */
	public function isUpstreamNotFound(): bool {
		return $this->upstreamStatus === 404 || $this->upstreamStatus === 410;
	}//end isUpstreamNotFound()

	/**
	 * Return the cause classification.
	 *
	 * @return string One of openconnector-down |
	 *                openconnector-source-missing | upstream-service-down |
	 *                provider-auth | connector-cannot-withhold-bodies.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-exception-all/tasks.md#task-2
	 */
	public function getCause(): string {
		return $this->cause;
	}//end getCause()

	/**
	 * Convenience getter producing the structured details payload that
	 * the UI renders (per AD-23: `details.cause`).
	 *
	 * @return array{cause: string}
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-exception-all/tasks.md#task-2
	 */
	public function getDetails(): array {
		return ['cause' => $this->cause];
	}//end getDetails()
}//end class
