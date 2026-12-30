<?php

/**
 * OpenRegister credential references
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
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

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Event\CredentialReferencesEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The places that still point at a credential, so deleting it can be refused instead of leaving them dangling.
 *
 * Two sources. Every app's config values are searched for the credential id,
 * because that is where apps keep a credentialRef in practice (Hermiq's
 * `llm.anthropicConfig.credentialId` was found pointing at a deleted
 * credential, #2706). And a CredentialReferencesEvent asks the apps that keep it elsewhere.
 * Ruben's decision (8 Dec 2026): deleting a referenced credential returns 409
 * with its references.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
 */
final class CredentialReferences {

	/**
	 * Bind the config store, the dispatcher and the logger.
	 *
	 * @param IAppConfig       $appConfig  Every app's config values.
	 * @param IEventDispatcher $dispatcher Asks other apps for their references.
	 * @param LoggerInterface  $logger     Logs a config read that failed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IEventDispatcher $dispatcher,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Every place that still references the credential.
	 *
	 * @param string $credentialId The credential UUID.
	 *
	 * @return array<int, array{app: string, location: string, label: string}> Empty when nothing points at it.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-credential-that-is-still-referenced-is-not-deleted
	 */
	public function of(string $credentialId): array {
		if (trim($credentialId) === '') {
			return [];
		}

		$event = new CredentialReferencesEvent(credentialId: $credentialId);
		$this->dispatcher->dispatchTyped($event);

		return array_values(array_merge($this->inAppConfig(credentialId: $credentialId), $event->getReferences()));
	}//end of()

	/**
	 * The app config keys whose value holds the credential id.
	 *
	 * @param string $credentialId The credential UUID.
	 *
	 * @return array<int, array{app: string, location: string, label: string}>
	 */
	private function inAppConfig(string $credentialId): array {
		$references = [];
		try {
			$apps = $this->appConfig->getApps();
		} catch (Throwable $e) {
			$this->logger->warning(message: '[CredentialReferences] Could not list app config', context: ['error' => $e->getMessage()]);
			return [];
		}

		foreach ($apps as $app) {
			$references = array_merge($references, $this->inAppValues(app: (string) $app, credentialId: $credentialId));
		}

		return $references;
	}//end inAppConfig()

	/**
	 * The config values of one app that hold the credential id.
	 *
	 * An app whose values cannot be read holds none.
	 *
	 * @param string $app          The app id.
	 * @param string $credentialId The credential id.
	 *
	 * @return array<int, array{app: string, location: string, label: string}>
	 */
	private function inAppValues(string $app, string $credentialId): array {
		try {
			$values = $this->appConfig->getAllValues($app);
		} catch (Throwable $e) {
			return [];
		}

		$references = [];
		foreach ($values as $key => $value) {
			if ($this->holds(value: $value, credentialId: $credentialId) === true) {
				$references[] = ['app' => $app, 'location' => 'config:' . $key, 'label' => ''];
			}
		}

		return $references;
	}//end inAppValues()

	/**
	 * Whether a stored config value contains the credential id.
	 *
	 * @param mixed  $value        The value, scalar or decoded JSON.
	 * @param string $credentialId The credential UUID.
	 *
	 * @return bool
	 */
	private function holds(mixed $value, string $credentialId): bool {
		if (is_array($value) === true) {
			$value = json_encode($value);
		}

		return is_string($value) === true && str_contains($value, $credentialId) === true;
	}//end holds()
}//end class
