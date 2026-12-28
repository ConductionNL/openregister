<?php

/**
 * The messages for which a reader allowed remote references.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\InboundMessage
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\InboundMessage;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\OperatorActionAuditInterface;
use OCP\IConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One reader's per-message choice to load remote references, kept as a user preference and audited.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */
final class RemoteContentConsent {

	/**
	 * The user preference holding the allowed file ids.
	 */
	public const PREFERENCE = 'inbound_remote_content_allowed';

	/**
	 * The audit action of an allowance.
	 */
	public const AUDIT_ACTION = 'message.remote_content_allowed';

	/**
	 * How many allowances a reader keeps; the oldest goes first.
	 */
	private const KEPT = 500;

	/**
	 * Constructor.
	 *
	 * @param IConfig                      $config The user preferences.
	 * @param OperatorActionAuditInterface $audit  The audit trail, written as the reader.
	 * @param LoggerInterface              $logger Records an audit row that could not be written.
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly OperatorActionAuditInterface $audit,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the reader allowed remote references for this message.
	 *
	 * @param string $uid    The reader.
	 * @param int    $fileId The message's file.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 */
	public function isAllowed(string $uid, int $fileId): bool {
		return in_array($fileId, $this->allowed(uid: $uid), true);
	}//end isAllowed()

	/**
	 * Record that the reader allows remote references for this message.
	 *
	 * @param string                          $uid     The reader.
	 * @param array{fileId: int, held: int} $message The message's file, and how many references the reader saw held.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 */
	public function allow(string $uid, array $message): void {
		['fileId' => $fileId, 'held' => $held] = $message;
		$allowed   = array_values(array_diff($this->allowed(uid: $uid), [$fileId]));
		$allowed[] = $fileId;
		$allowed   = array_slice($allowed, -self::KEPT);
		$this->config->setUserValue($uid, AppIdentity::APP_ID, self::PREFERENCE, (string) json_encode($allowed));

		try {
			$this->audit->record(action: self::AUDIT_ACTION, changed: ['fileId' => $fileId, 'heldReferences' => $held]);
		} catch (Throwable $failure) {
			$this->logger->error('RemoteContentConsent: the allowance for file ' . $fileId . ' could not be audited: ' . $failure->getMessage());
		}
	}//end allow()

	/**
	 * The file ids the reader allowed, oldest first.
	 *
	 * @param string $uid The reader.
	 *
	 * @return list<int>
	 */
	private function allowed(string $uid): array {
		$raw     = $this->config->getUserValue($uid, AppIdentity::APP_ID, self::PREFERENCE, '[]');
		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_values(array_filter(array_map('intval', $decoded), static fn (int $id): bool => $id > 0));
	}//end allowed()
}//end class
