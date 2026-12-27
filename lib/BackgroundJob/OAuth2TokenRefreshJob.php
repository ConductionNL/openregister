<?php

/**
 * OAuth2TokenRefreshJob — refreshes brokered OAuth2 connections before they lapse.
 *
 * The read path already refreshes a token set whose expiry is inside the margin, so
 * a connection something calls every day never needs this job. A connection nothing
 * has called for a month does: its access token expired long ago, and for several
 * providers the refresh token expires too if it is never spent. Without a sweep, the
 * failure surfaces the first time a person actually tries to publish, which is the
 * worst possible moment to discover it.
 *
 * The sweep takes the SAME per-credential lock as the read path, so a live call and
 * a sweep never both exchange, and it treats `invalid_grant` exactly as the read
 * path does: the connection moves to `relink_needed` once and its owner is told,
 * rather than the job retrying a grant that is gone every day forever.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-daily-job-refreshes-active-token-sets-before-they-expire
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Service\Credential\CredentialRelinkRequiredException;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialSweepInterface;
use OCA\OpenRegister\Service\Credential\ProviderCatalogueInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\BackgroundJob\Support\OAuth2TokenRefreshServices;

/**
 * Daily sweep that rotates active OAuth2 token sets ahead of their expiry.
 */
class OAuth2TokenRefreshJob extends TimedJob {

	/**
	 * How often the sweep runs, in seconds.
	 *
	 * Once a day. The window the sweep refreshes within is two days wide, so a
	 * missed tick, on an instance whose cron was down, still leaves a full day of
	 * slack before anything lapses.
	 *
	 * @var integer
	 */
	private const INTERVAL_SECONDS = 86400;

	/**
	 * The credential kind this job is about.
	 *
	 * @var string
	 */
	private const KIND = 'oauth2-token-set';

	/**
	 * Lists the brokered credentials.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Resolves each credential's provider entry.
	 *
	 * @var ProviderCatalogueInterface
	 */
	private readonly ProviderCatalogueInterface $catalogue;

	/**
	 * Performs the rotation, under the shared lock.
	 *
	 * @var OAuth2CredentialSweepInterface
	 */
	private readonly OAuth2CredentialSweepInterface $refresh;

	/**
	 * Logger, taken from the JobRuntime.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param JobRuntime $runtime The job runtime: scheduler clock and run log.
	 * @param OAuth2TokenRefreshServices $services Token-set objects, provider catalogue and refresh sweep.
	 *
	 * @return void
	 */
	public function __construct(
		JobRuntime $runtime,
		OAuth2TokenRefreshServices $services,
	) {
		$this->logger = $runtime->logger;
		$this->objectService = $services->objectService;
		$this->catalogue = $services->catalogue;
		$this->refresh = $services->refresh;
		parent::__construct(time: $runtime->time);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);

	}//end __construct()

	/**
	 * Refresh every active token set whose expiry is inside the sweep window.
	 *
	 * @param mixed $argument Job argument (unused).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-daily-job-refreshes-active-token-sets-before-they-expire
	 */
	#[\Override]
	protected function run($argument): void {
		$credentials = $this->listedCredentials();
		if ($credentials === null) {
			return;
		}

		$this->logSwept(swept: count($credentials), tally: $this->sweepAll(credentials: $credentials));
	}//end run()

	/**
	 * Sweep every listed credential and count the outcomes.
	 *
	 * @param array<string, array<string, mixed>> $credentials The credentials to sweep.
	 *
	 * @return array{refreshed: int, failed: int} How many were refreshed and how many failed.
	 */
	private function sweepAll(array $credentials): array {
		$tally = ['refreshed' => 0, 'failed' => 0];
		foreach ($credentials as $credentialId => $data) {
			$outcome = $this->sweepOne(credentialId: $credentialId, data: $data);
			if ($outcome !== null) {
				$tally[$outcome]++;
			}
		}

		return $tally;
	}//end sweepAll()

	/**
	 * The credentials to sweep; null, logged, when they cannot be listed.
	 *
	 * @return array<string, array<string, mixed>>|null
	 */
	private function listedCredentials(): ?array {
		try {
			return $this->activeTokenSetCredentials();
		} catch (Throwable $listFailure) {
			$this->logger->warning('[OAuth2TokenRefreshJob] could not list credentials: ' . $listFailure->getMessage());
			return null;
		}
	}//end listedCredentials()

	/**
	 * Sweep one credential, containing its failure.
	 *
	 * @param int|string           $credentialId The credential id.
	 * @param array<string, mixed> $data         The stored credential.
	 *
	 * A grant that needs re-authorisation is already recorded on the credential
	 * and already notified to its owner by the refresh service, so it does not
	 * count as a failure: a healthy sweep of a dead grant would otherwise look
	 * like a broken sweep. Any other failure is counted and does not stop the
	 * others, so one credential's provider being down leaves the rest swept.
	 *
	 * @return string|null `refreshed` or `failed`; null when nothing was refreshed
	 *                     (not a token set, not due, or it needs re-authorisation).
	 */
	private function sweepOne(int|string $credentialId, array $data): ?string {
		try {
			if ($this->refreshCredential(credentialId: $credentialId, data: $data) === true) {
				return 'refreshed';
			}
		} catch (CredentialRelinkRequiredException $relink) {
			$this->logger->info('[OAuth2TokenRefreshJob] credential ' . $credentialId . ' needs re-authorisation');
		} catch (Throwable $failure) {
			$this->logger->warning('[OAuth2TokenRefreshJob] refresh failed for ' . $credentialId . ': ' . $failure->getMessage());
			return 'failed';
		}

		return null;
	}//end sweepOne()

	/**
	 * Refresh one credential when its provider issues token sets.
	 *
	 * @param int|string           $credentialId The credential id.
	 * @param array<string, mixed> $data         The stored credential.
	 *
	 * @return bool Whether the token set was refreshed.
	 *
	 * @throws CredentialRelinkRequiredException When the grant needs re-authorisation.
	 * @throws Throwable When the refresh fails.
	 */
	private function refreshCredential(int|string $credentialId, array $data): bool {
		$provider = $this->catalogue->get((string)($data['provider'] ?? ''));
		if ($provider === null || (string)($provider['kind'] ?? '') !== self::KIND) {
			return false;
		}

		return $this->refresh->sweepCredential(
			credential: $data,
			provider: $provider,
			credentialId: (string)$credentialId,
			scope: (string)($data['scope'] ?? 'personal')
		) === true;
	}//end refreshCredential()

	/**
	 * Log the outcome of a sweep.
	 *
	 * @param int                $swept How many connections were swept.
	 * @param array<string, int> $tally How many were refreshed and how many failed.
	 *
	 * @return void
	 */
	private function logSwept(int $swept, array $tally): void {
		$this->logger->info(
			'[OAuth2TokenRefreshJob] swept ' . $swept . ' connection(s), refreshed ' . $tally['refreshed']
			. ', failed ' . $tally['failed']
		);
	}//end logSwept()

	/**
	 * List the credentials this sweep is allowed to touch, keyed by UUID.
	 *
	 * Runs without RBAC because there is no session: the sweep acts for the instance,
	 * and the authorization that matters (who may USE a credential) is enforced at
	 * call time by the broker's guard chain, not here. A credential that is not an
	 * active token set is dropped before anything is read from the custody leaf.
	 *
	 * @return array<string, array<string, mixed>> The candidate credentials.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-daily-job-refreshes-active-token-sets-before-they-expire
	 */
	private function activeTokenSetCredentials(): array {
		$candidates = [];
		foreach ($this->credentialObjects() as $object) {
			$data = $object->jsonSerialize();
			$uuid = (string)$object->getUuid();
			if ($uuid !== '' && self::isActiveTokenSet(data: $data) === true) {
				$candidates[$uuid] = $data;
			}
		}

		return $candidates;
	}//end activeTokenSetCredentials()

	/**
	 * Every stored credential, read without RBAC or multitenancy.
	 *
	 * @return iterable<mixed> The credential objects.
	 */
	private function credentialObjects(): iterable {
		return $this->objectService
			->setRegister(CredentialBrokerStoreInterface::REGISTER)
			->setSchema(CredentialBrokerStoreInterface::SCHEMA)
			->findAll(config: [], _rbac: false, _multitenancy: false);
	}//end credentialObjects()

	/**
	 * Whether a stored credential is an active token set.
	 *
	 * @param array<string, mixed> $data The stored credential.
	 *
	 * @return bool
	 */
	private static function isActiveTokenSet(array $data): bool {
		return (string)($data['kind'] ?? '') === self::KIND && (string)($data['status'] ?? '') === 'active';
	}//end isActiveTokenSet()
}//end class
