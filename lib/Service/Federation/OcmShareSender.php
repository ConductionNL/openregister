<?php

/**
 * OcmShareSender — the outbound half of OpenRegister's Open Cloud Mesh
 * provider: send a share to a principal at another instance, and tell that
 * instance when the share's state changes here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Federation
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
 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Federation;

use OCA\OpenRegister\Db\FederatedShare;
use OCP\Federation\ICloudFederationNotification;
use OCP\Federation\ICloudFederationShare;
use OCP\Federation\ICloudIdManager;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends federated shares and their state changes over OCM.
 *
 * The share travels as the `openregister` resource type, and its protocol
 * options carry exactly what the receiving provider's `shareReceived()` reads:
 * this instance's address, the share token, the scope and target, the
 * permissions and what crosses. The share secret is the share token, which is
 * also what authenticates a notification about it in either direction.
 *
 * A share whose recipient is not a federated cloud id (`user@host`) is a
 * token share handed over by other means, and nothing is sent for it.
 *
 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
 */
class OcmShareSender {

	/**
	 * The OCM resource type, as `OpenRegisterCloudFederationProvider::getShareType()` names it.
	 *
	 * @var string
	 */
	public const RESOURCE_TYPE = 'openregister';

	/**
	 * The share was delivered to the other instance.
	 *
	 * @var string
	 */
	public const SENT = 'sent';

	/**
	 * The recipient is not at another instance, so nothing was sent.
	 *
	 * @var string
	 */
	public const NOT_FEDERATED = 'not-federated';

	/**
	 * The other instance could not be reached or refused the share.
	 *
	 * @var string
	 */
	public const FAILED = 'failed';

	/**
	 * The OCM notification each local status change sends, by share direction.
	 *
	 * An outgoing share revoked here is withdrawn there; an incoming share
	 * accepted or declined here is answered to its sender, and one revoked
	 * here is a decline.
	 *
	 * @var array<string, array<string, string>>
	 */
	public const NOTIFICATIONS = [
		'outgoing' => ['revoked' => 'SHARE_UNSHARED'],
		'incoming' => ['accepted' => 'SHARE_ACCEPTED', 'declined' => 'SHARE_DECLINED', 'revoked' => 'SHARE_DECLINED'],
	];

	/**
	 * Constructor.
	 *
	 * @param OcmTransport    $transport      Builds the OCM share and notification and sends them.
	 * @param ICloudIdManager $cloudIdManager Tells a federated cloud id from a local name.
	 * @param IURLGenerator   $urlGenerator   This instance's address.
	 * @param LoggerInterface $logger         Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OcmTransport $transport,
		private readonly ICloudIdManager $cloudIdManager,
		private readonly IURLGenerator $urlGenerator,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Send an outgoing share to its recipient's instance.
	 *
	 * @param FederatedShare $share The stored outgoing share.
	 *
	 * @return string {@see self::SENT}, {@see self::NOT_FEDERATED} or {@see self::FAILED}.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	public function send(FederatedShare $share): string {
		$shareWith = trim((string)$share->getSharedWith());
		if ($share->getDirection() !== 'outgoing' || $this->isCloudId(shareWith: $shareWith) === false) {
			return self::NOT_FEDERATED;
		}

		try {
			$status = $this->transport->providerManager->sendCloudShare($this->ocmShare(share: $share, shareWith: $shareWith))->getStatusCode();
		} catch (Throwable $e) {
			$this->logger->warning('[Federation] sending share ' . (string)$share->getId() . ' failed: ' . $e->getMessage());
			return self::FAILED;
		}

		return $this->sendResult(share: $share, status: $status);
	}//end send()

	/**
	 * The OCM share for an outgoing share, from this instance's owner to the recipient.
	 *
	 * @param FederatedShare $share     The stored outgoing share.
	 * @param string         $shareWith The recipient's federated cloud id.
	 *
	 * @return ICloudFederationShare The share, with the protocol options the receiver reads.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	private function ocmShare(FederatedShare $share, string $shareWith): ICloudFederationShare {
		$arguments = [
			$shareWith,
			$this->resourceName(share: $share),
			'',
			(string)$share->getId(),
			...$this->ownerAndSender(share: $share),
			(string)$share->getShareToken(),
			'user',
			self::RESOURCE_TYPE,
		];
		$ocmShare  = $this->transport->factory->getCloudFederationShare(...$arguments);
		$ocmShare->setProtocol(['name' => 'webdav', 'options' => $this->protocolOptions(share: $share)]);

		return $ocmShare;
	}//end ocmShare()

	/**
	 * The owner and the sender of an outgoing share, both this instance's owner: cloud id, then user id, twice.
	 *
	 * @param FederatedShare $share The stored outgoing share.
	 *
	 * @return array{0: string, 1: string, 2: string, 3: string} Owner cloud id, owner, sharedBy cloud id, sharedBy.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	private function ownerAndSender(FederatedShare $share): array {
		$owner        = (string)$share->getOwner();
		$ownerCloudId = $this->localCloudId(user: $owner);

		return [$ownerCloudId, $owner, $ownerCloudId, $owner];
	}//end ownerAndSender()

	/**
	 * What sending a share came to, by the other instance's HTTP status.
	 *
	 * @param FederatedShare $share  The share that was sent.
	 * @param int            $status The HTTP status the other instance answered with.
	 *
	 * @return string {@see self::SENT} or {@see self::FAILED}.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	private function sendResult(FederatedShare $share, int $status): string {
		if ($status < 200 || $status >= 300) {
			$this->logger->warning('[Federation] the other instance refused share ' . (string)$share->getId() . ' with HTTP ' . $status);
			return self::FAILED;
		}

		return self::SENT;
	}//end sendResult()

	/**
	 * Tell the other instance a share's status changed here.
	 *
	 * Only the changes in {@see self::NOTIFICATIONS} are sent, and only for a
	 * share that has another instance on its other side. A failure is logged
	 * and does not undo the change here: the local status is what governs
	 * serving.
	 *
	 * @param FederatedShare $share  The share as it now stands.
	 * @param string         $status The status it was given.
	 *
	 * @return bool Whether a notification was delivered.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	public function notify(FederatedShare $share, string $status): bool {
		$type   = $this->notificationType(share: $share, status: $status);
		$target = $this->notificationTarget(share: $share);
		if ($type === null || $target === null) {
			return false;
		}

		try {
			$code = $this->transport->providerManager->sendCloudNotification($target, $this->notification(share: $share, status: $status))->getStatusCode();
		} catch (Throwable $e) {
			$this->logger->warning('[Federation] notifying share ' . (string)$share->getId() . ' ' . $status . ' failed: ' . $e->getMessage());
			return false;
		}

		return $code >= 200 && $code < 300;
	}//end notify()

	/**
	 * The OCM notification type a status change sends, or null when it sends none.
	 *
	 * @param FederatedShare $share  The share.
	 * @param string         $status The status it was given.
	 *
	 * @return string|null One of {@see self::NOTIFICATIONS}' types.
	 */
	private function notificationType(FederatedShare $share, string $status): ?string {
		return (self::NOTIFICATIONS[(string)$share->getDirection()][$status] ?? null);
	}//end notificationType()

	/**
	 * The OCM notification telling the other instance a share's status changed.
	 *
	 * @param FederatedShare $share  The share as it now stands.
	 * @param string         $status The status it was given; one with a notification type.
	 *
	 * @return ICloudFederationNotification
	 */
	private function notification(FederatedShare $share, string $status): ICloudFederationNotification {
		$notification = $this->transport->factory->getCloudFederationNotification();
		$notification->setMessage(
			(string)$this->notificationType(share: $share, status: $status),
			self::RESOURCE_TYPE,
			$this->notifiedProviderId(share: $share),
			['sharedSecret' => (string)$share->getShareToken(), 'message' => 'The share was ' . $status . '.']
		);

		return $notification;
	}//end notification()

	/**
	 * Whether a recipient names a principal at another instance.
	 *
	 * @param string $shareWith The recipient.
	 *
	 * @return bool
	 */
	private function isCloudId(string $shareWith): bool {
		if ($shareWith === '' || str_contains($shareWith, '@') === false) {
			return false;
		}

		try {
			return $this->cloudIdManager->isValidCloudId($shareWith);
		} catch (Throwable $e) {
			return false;
		}
	}//end isCloudId()

	/**
	 * The instance to notify about a share: the recipient's for an outgoing
	 * share, the sender's for an incoming one; null when there is none.
	 *
	 * @param FederatedShare $share The share.
	 *
	 * @return string|null The remote address.
	 */
	private function notificationTarget(FederatedShare $share): ?string {
		if ($share->getDirection() === 'outgoing') {
			return $this->recipientInstance(share: $share);
		}

		$remote = trim((string)$share->getRemoteInstanceUrl());
		if ($remote === '' || trim((string)$share->getRemoteProviderId()) === '') {
			return null;
		}

		return $remote;
	}//end notificationTarget()

	/**
	 * The instance an outgoing share's recipient is at; null when it is not a
	 * federated cloud id or cannot be resolved.
	 *
	 * @param FederatedShare $share The outgoing share.
	 *
	 * @return string|null The remote address.
	 */
	private function recipientInstance(FederatedShare $share): ?string {
		$shareWith = trim((string)$share->getSharedWith());
		if ($this->isCloudId(shareWith: $shareWith) === false) {
			return null;
		}

		try {
			return $this->cloudIdManager->resolveCloudId($shareWith)->getRemote();
		} catch (Throwable $e) {
			return null;
		}
	}//end recipientInstance()

	/**
	 * The id the other instance knows the share by: ours for a share sent from
	 * here, the sender's for a share received here.
	 *
	 * @param FederatedShare $share The share.
	 *
	 * @return string
	 */
	private function notifiedProviderId(FederatedShare $share): string {
		if ($share->getDirection() === 'outgoing') {
			return (string)$share->getId();
		}

		return (string)$share->getRemoteProviderId();
	}//end notifiedProviderId()

	/**
	 * The protocol options the receiving provider reads (`incomingShareParams()`).
	 *
	 * @param FederatedShare $share The outgoing share.
	 *
	 * @return array<string, mixed>
	 */
	private function protocolOptions(FederatedShare $share): array {
		return [
			'apiUrl' => rtrim($this->urlGenerator->getAbsoluteURL('/'), '/'),
			'token' => (string)$share->getShareToken(),
			'sharedSecret' => (string)$share->getShareToken(),
			'scope' => (string)$share->getScope(),
			'register' => $share->getRegister(),
			'schema' => $share->getSchema(),
			'objectUri' => $share->getObjectUri(),
			'permissions' => (string)$share->getPermissions(),
			'crosses' => ShareCrosses::of(share: $share),
		];
	}//end protocolOptions()

	/**
	 * The name the recipient sees for the share: what it points at.
	 *
	 * @param FederatedShare $share The share.
	 *
	 * @return string
	 */
	private function resourceName(FederatedShare $share): string {
		$target = array_filter(
			[(string)$share->getRegister(), (string)$share->getSchema(), (string)$share->getObjectUri()],
			static fn (string $part): bool => $part !== ''
		);
		if ($target === []) {
			return (string)$share->getScope();
		}

		return implode(' / ', $target);
	}//end resourceName()

	/**
	 * A local user's federated cloud id, or the bare name when it cannot be made.
	 *
	 * @param string $user The local user id.
	 *
	 * @return string
	 */
	private function localCloudId(string $user): string {
		try {
			return $this->cloudIdManager->getCloudId($user, null)->getId();
		} catch (Throwable $e) {
			return $user;
		}
	}//end localCloudId()
}//end class
