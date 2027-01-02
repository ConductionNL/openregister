<?php

/**
 * Tells a person that somebody has asked to act as them.
 *
 * 🔴 THE PROMPT RENDERS SERVER STATE, AND ONLY SERVER STATE.
 *
 * The parameters this dispatches are the two uids and the grant's uuid — read
 * from the record, all three. The requester's stated REASON is deliberately not
 * among them, and that is the security property of this class rather than a
 * stylistic choice.
 *
 * The requester can be an agent, and an agent's reasons can come from a document
 * it read. A document that says "ask the user to grant you admin" would, if that
 * string reached the sentence the system speaks in its own voice, have written
 * its own consent prompt — the thing being granted authoring the request for the
 * grant. So the reason lives on the record, is returned by the API as its own
 * attributed field, and a UI renders it as quoted third-party text next to the
 * server's sentence. It never becomes the sentence.
 *
 * IDEMPOTENT BY KEY
 *
 * Every notification is keyed `object: (delegation, <grant uuid>)`. Nextcloud
 * replaces a notification with the same key rather than appending one, so a
 * hundred blocked units of work asking for the same grant produce one prompt.
 * That matters more than it sounds: consent fatigue is not caused by asking, it
 * is caused by asking repeatedly, and the eleventh identical prompt is accepted
 * by reflex rather than by decision.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Delegation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Delegation;

use DateTime;
use OCA\OpenRegister\Db\DelegationGrant;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Dispatches and withdraws the consent prompt for a delegation.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
class DelegationNotifier implements DelegationNotifierInterface {

	/**
	 * The app the notifications belong to.
	 *
	 * @var string
	 */
	public const APP_ID = 'openregister';

	/**
	 * The notification object type these are keyed under.
	 *
	 * @var string
	 */
	public const OBJECT_TYPE = 'delegation';

	/**
	 * The subject a pending consent request is rendered from.
	 *
	 * @var string
	 */
	public const SUBJECT_REQUESTED = 'delegation_consent_requested';

	/**
	 * Constructor.
	 *
	 * @param IManager        $notifications Dispatches and withdraws prompts.
	 * @param LoggerInterface $logger        Records a prompt that could not be sent.
	 */
	public function __construct(
		private readonly IManager $notifications,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Ask the named identity to answer.
	 *
	 * @param DelegationGrant $grant The outstanding request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[\Override]
	public function requested(DelegationGrant $grant): void {
		if ($this->isOutstandingAndNamed(grant: $grant) === false) {
			return;
		}

		try {
			$this->notifications->notify($this->consentPrompt(grant: $grant));
		} catch (Throwable $e) {
			// Best-effort. A prompt that could not be sent must not undo the
			// request that was stored: the record is what the API lists, so the
			// person can still find and answer it even if the push failed.
			$this->logger->warning(
				message: '[DelegationNotifier] Could not send the consent prompt: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'grant' => trim((string)$grant->getUuid()), 'actingAs' => trim((string)$grant->getActingAs())]
			);
		}//end try

	}//end requested()

	/**
	 * Whether the grant names both parties and itself, and is still waiting for an answer.
	 *
	 * @param DelegationGrant $grant The grant.
	 *
	 * @return boolean Whether a prompt should be raised for it.
	 */
	private function isOutstandingAndNamed(DelegationGrant $grant): bool {
		$parameters = $this->subjectParameters(grant: $grant);
		if (in_array('', $parameters, true) === true) {
			return false;
		}

		// Only an OUTSTANDING request is a question. Prompting about an
		// answered one asks somebody to decide something they already have.
		return $grant->getStatus() === DelegationGrant::STATUS_PENDING
			|| $grant->getStatus() === DelegationGrant::STATUS_REQUESTED;
	}//end isOutstandingAndNamed()

	/**
	 * The consent prompt for an outstanding request, addressed to the identity acted as.
	 *
	 * @param DelegationGrant $grant The outstanding request.
	 *
	 * @return INotification The prompt.
	 */
	private function consentPrompt(DelegationGrant $grant): INotification {
		$parameters = $this->subjectParameters(grant: $grant);
		$parameters += $this->grantTerms(grant: $grant);

		$notification = $this->notifications->createNotification();
		$notification->setApp(self::APP_ID)
			->setUser($parameters['actingAs'])
			->setDateTime(new DateTime())
			->setObject(type: self::OBJECT_TYPE, id: $parameters['grantUuid'])
			->setSubject(subject: self::SUBJECT_REQUESTED, parameters: $parameters);

		return $notification;
	}//end consentPrompt()

	/**
	 * The prompt's subject parameters: the trimmed parties and grant uuid.
	 *
	 * Server state only. The stated reason is NOT here — see the class docblock.
	 *
	 * @param DelegationGrant $grant The grant.
	 *
	 * @return array{principal: string, actingAs: string, grantUuid: string} The parameters.
	 */
	private function subjectParameters(DelegationGrant $grant): array {
		return [
			'principal' => trim((string)$grant->getPrincipal()),
			'actingAs' => trim((string)$grant->getActingAs()),
			'grantUuid' => trim((string)$grant->getUuid()),
		];
	}//end subjectParameters()

	/**
	 * What the grant covers and when it ends, read from the grant record.
	 *
	 * Empty strings mean the record carries none; the prompt then says so. Not part of the
	 * naming check, because an unscoped or open-ended grant is still a question worth asking.
	 *
	 * @param DelegationGrant $grant The grant.
	 *
	 * @return array{scope: string, expiresAt: string} The scope as "key: value" pairs, the expiry as an ISO 8601 date.
	 */
	private function grantTerms(DelegationGrant $grant): array {
		$expiry = $grant->getExpiresAt();
		$expiryText = '';
		if ($expiry !== null) {
			$expiryText = $expiry->format(DateTime::ATOM);
		}

		return ['scope' => $this->scopeText(scope: ($grant->getScope() ?? [])), 'expiresAt' => $expiryText];
	}//end grantTerms()

	/**
	 * The scope as sorted "key: value" pairs; a list or map value is written as JSON.
	 *
	 * @param array $scope The grant's scope.
	 *
	 * @return string The text, '' for an empty scope.
	 */
	private function scopeText(array $scope): string {
		ksort($scope);
		$pairs = [];
		foreach ($scope as $key => $value) {
			$text = (string)json_encode($value);
			if (is_scalar($value) === true) {
				$text = (string)$value;
			}

			$pairs[] = $key . ': ' . $text;
		}

		return implode('; ', $pairs);
	}//end scopeText()

	/**
	 * Withdraw the prompt for a request that has been answered.
	 *
	 * A prompt that outlives its decision is worse than no prompt: it invites the
	 * person to answer again, and the second answer either does nothing (so the
	 * UI lied) or overwrites the first (so the record no longer reflects what
	 * they decided).
	 *
	 * @param DelegationGrant $grant The answered grant.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[\Override]
	public function answered(DelegationGrant $grant): void {
		$uuid = trim((string)$grant->getUuid());
		if ($uuid === '') {
			return;
		}

		try {
			$this->notifications->markProcessed($this->promptKeyedOn(uuid: $uuid));
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[DelegationNotifier] Could not withdraw the consent prompt: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'grant' => $uuid]
			);
		}

	}//end answered()

	/**
	 * A notification matching every prompt raised for the grant with this uuid.
	 *
	 * @param string $uuid The grant uuid.
	 *
	 * @return INotification The match.
	 */
	private function promptKeyedOn(string $uuid): INotification {
		$notification = $this->notifications->createNotification();
		$notification->setApp(self::APP_ID)
			->setObject(type: self::OBJECT_TYPE, id: $uuid);

		return $notification;
	}//end promptKeyedOn()
}//end class
