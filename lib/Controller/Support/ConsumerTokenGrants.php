<?php

/**
 * OpenRegister ConsumerTokenGrants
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

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCA\OpenRegister\Service\Rbac\RenewalStamp;
use OCA\OpenRegister\Service\Rbac\TokenGrantRenewals;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * The token grant of a consumer: why it may not be saved, and its recorded renewals.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */
final class ConsumerTokenGrants {
	/**
	 * Constructor.
	 *
	 * @param ConsumersControllerServices $services The consumers controller's collaborators.
	 */
	public function __construct(
		private readonly ConsumersControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Why the token grant in a consumer's configuration may not be saved, or null when it may.
	 *
	 * Consumers are managed by admins, who hold every verb, so the issuer's
	 * verbs are the catalogue's.
	 *
	 * @param array<string, mixed> $data The submitted consumer.
	 *
	 * @return string|null The reason, or null when there is no grant or it may be saved.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function refusal(array $data): ?string {
		// The grant is enforced from `authorizationConfiguration` (the column the
		// authorization service hands to the grant source); `configuration` is
		// the older spelling and is still checked so neither key skips the validator.
		foreach (['authorizationConfiguration', 'configuration'] as $key) {
			$refusal = $this->configurationRefusal(configuration: ($data[$key] ?? null));
			if ($refusal !== null) {
				return $refusal;
			}
		}

		return null;
	}//end refusal()

	/**
	 * Why the grant in one configuration may not be saved, or null when it may.
	 *
	 * @param mixed $configuration The submitted configuration.
	 *
	 * @return string|null The reason, or null.
	 */
	private function configurationRefusal(mixed $configuration): ?string {
		if (is_array($configuration) === false || array_key_exists(ObjectGrantsInterface::TOKEN_GRANT_KEY, $configuration) === false) {
			return null;
		}

		$grant = $configuration[ObjectGrantsInterface::TOKEN_GRANT_KEY];
		if (is_array($grant) === false) {
			return 'a grant must be an object';
		}

		$grants = $this->services->grants;

		return $grants->tokenGrantRefusal(
			issue: new TokenGrantIssue(grant: $grant, issuerVerbs: $grants->verbs(), now: new DateTimeImmutable())
		);
	}//end configurationRefusal()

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
	public function withRecordedRenewal(int $id, array $data): array {
		$configuration = ($data['authorizationConfiguration'] ?? null);
		if (is_array($configuration) === false || is_array(($configuration[ObjectGrantsInterface::TOKEN_GRANT_KEY] ?? null)) === false) {
			return $data;
		}

		$data['authorizationConfiguration'] = $this->renewed(
			configuration: $configuration,
			stored: $this->services->consumerMapper->find($id)->getAuthorizationConfiguration()
		);

		return $data;
	}//end withRecordedRenewal()

	/**
	 * The configuration with the renewal of its grant appended.
	 *
	 * @param array<string, mixed> $configuration The submitted configuration, carrying a grant.
	 * @param array<string, mixed> $stored        The stored configuration.
	 *
	 * @return array<string, mixed> The configuration to store.
	 */
	private function renewed(array $configuration, array $stored): array {
		$configuration[TokenGrantRenewals::KEY] = TokenGrantRenewals::after(
			previousGrant: ($stored[ObjectGrantsInterface::TOKEN_GRANT_KEY] ?? null),
			grant: $configuration[ObjectGrantsInterface::TOKEN_GRANT_KEY],
			renewals: ($stored[TokenGrantRenewals::KEY] ?? []),
			stamp: new RenewalStamp(
				actor: (string) $this->services->userSession?->getUser()?->getUID(),
				at: (new DateTimeImmutable())->format(DATE_ATOM)
			)
		);

		return $configuration;
	}//end renewed()
}//end class
