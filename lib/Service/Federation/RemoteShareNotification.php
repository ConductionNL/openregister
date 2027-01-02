<?php

/**
 * OpenRegister Remote Share Notification
 *
 * Applies a status change the other instance reports for a federated share:
 * the recipient accepted or declined what was sent from here, or the sender
 * withdrew what was received here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Federation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Federation;

use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapperInterface;
use OCP\Federation\Exceptions\ActionNotSupportedException;
use OCP\Federation\Exceptions\AuthenticationFailedException;
use OCP\Federation\Exceptions\BadRequestException;
use Throwable;

/**
 * A far-side status change, reflected on the share here.
 *
 * The notification comes from another instance, not from a signed-in user,
 * so the share's secret is the only credential: the share is found by it and
 * must also be the one the provider id names. A share that was declined or
 * revoked stays so.
 *
 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
 */
class RemoteShareNotification {

	/**
	 * The OCM notification types this applies, with the direction of the
	 * share they concern and the status they set.
	 *
	 * @var array<string, array{direction: string, status: string}>
	 */
	public const TRANSITIONS = [
		'SHARE_ACCEPTED' => ['direction' => 'outgoing', 'status' => 'accepted'],
		'SHARE_DECLINED' => ['direction' => 'outgoing', 'status' => 'declined'],
		'SHARE_UNSHARED' => ['direction' => 'incoming', 'status' => 'revoked'],
	];

	/**
	 * Statuses a share does not leave.
	 *
	 * @var string[]
	 */
	public const FINAL_STATUSES = ['declined', 'revoked'];

	/**
	 * Constructor.
	 *
	 * @param FederatedShareMapperInterface $shareMapper Federated-share persistence.
	 */
	public function __construct(
		private readonly FederatedShareMapperInterface $shareMapper,
	) {
	}//end __construct()

	/**
	 * Apply one notification from the other instance.
	 *
	 * @param string               $type         The OCM notification type.
	 * @param string               $providerId   The share id the notification names.
	 * @param array<string, mixed> $notification The payload, carrying `sharedSecret`.
	 *
	 * @return FederatedShare The share as it now stands.
	 *
	 * @throws ActionNotSupportedException When the type is not one this applies.
	 * @throws BadRequestException When the payload carries no secret.
	 * @throws AuthenticationFailedException When no share of that direction matches the secret and id.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	public function apply(string $type, string $providerId, array $notification): FederatedShare {
		$transition = (self::TRANSITIONS[$type] ?? null);
		if ($transition === null) {
			throw new ActionNotSupportedException($type);
		}

		$share = $this->shareFor(
			secret: self::secretOf(notification: $notification),
			notified: ['providerId' => $providerId, 'direction' => $transition['direction']]
		);
		if (in_array($share->getStatus(), self::FINAL_STATUSES, true) === true) {
			return $share;
		}

		$share->setStatus($transition['status']);

		return $this->shareMapper->update(entity: $share);
	}//end apply()

	/**
	 * The shared secret a notification carries.
	 *
	 * @param array $notification The OCM notification.
	 *
	 * @return string The non-empty shared secret.
	 *
	 * @throws BadRequestException When the notification carries no shared secret.
	 *
	 * @spec exclude Private step of apply(); the secret guard.
	 */
	private static function secretOf(array $notification): string {
		$secret = $notification['sharedSecret'] ?? null;
		if (is_string($secret) === false || $secret === '') {
			throw new BadRequestException(['sharedSecret']);
		}

		return $secret;
	}//end secretOf()

	/**
	 * The share the secret opens, when it is the one the id names and runs in that direction.
	 *
	 * An outgoing share is named by its id here; an incoming one by the id the
	 * sender gave it.
	 *
	 * @param string                                       $secret   The share secret.
	 * @param array{providerId: string, direction: string} $notified The id the notification names and the direction it concerns.
	 *
	 * @return FederatedShare The share.
	 *
	 * @throws AuthenticationFailedException When no such share exists.
	 */
	private function shareFor(string $secret, array $notified): FederatedShare {
		['providerId' => $providerId, 'direction' => $direction] = $notified;
		try {
			$share = $this->shareMapper->findByToken(shareToken: $secret);
		} catch (Throwable $e) {
			throw new AuthenticationFailedException();
		}

		$named = self::namedId(share: $share, direction: $direction);
		if ($share->getDirection() !== $direction || $providerId === '' || hash_equals($named, $providerId) === false) {
			throw new AuthenticationFailedException();
		}

		return $share;
	}//end shareFor()

	/**
	 * The id a notification must name for this share: our own share id for an outgoing
	 * share, the id the sender gave for an incoming one.
	 *
	 * @param FederatedShare $share     The share.
	 * @param string         $direction The direction the notification concerns.
	 *
	 * @return string The id.
	 */
	private static function namedId(FederatedShare $share, string $direction): string {
		if ($direction === 'outgoing') {
			return (string)$share->getId();
		}

		return (string)$share->getRemoteProviderId();
	}//end namedId()
}//end class
