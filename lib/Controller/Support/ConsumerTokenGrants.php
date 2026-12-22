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
use OCA\OpenRegister\Db\ConsumerMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCA\OpenRegister\Service\Rbac\TokenGrantRenewals;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUserSession;

/**
 * The token grant of a consumer: why it may not be saved, and its recorded renewals.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */
final class ConsumerTokenGrants {
	/**
	 * Constructor.
	 *
	 * @param ConsumerMapperInterface $consumerMapper The consumer database mapper
	 * @param ObjectGrantsInterface   $grants         The verbs this instance knows, and why a token grant cannot be issued
	 * @param IUserSession|null       $userSession    Who is changing a consumer, for the recorded renewal
	 */
	public function __construct(
		private readonly ConsumerMapperInterface $consumerMapper,
		private readonly ObjectGrantsInterface $grants,
		private readonly ?IUserSession $userSession = null,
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
	}//end refusal()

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
}//end class
