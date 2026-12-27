<?php

/**
 * Break-glass take steps: the declaration, the taking user, the use record, the limit and the notices, shared into BreakGlassService.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\IUser;
use Throwable;

/**
 * Break-glass take steps shared into BreakGlassService.
 */
trait BreakGlassTakeSteps {

	/**
	 * Uses already recorded in this request, keyed by record, grantee, verb and take.
	 *
	 * @var array<string, true>
	 */
	private array $recordedUses = [];

	/**
	 * The schema's break-glass declaration, refused when it offers none.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return BreakGlassDeclaration The declaration.
	 *
	 * @throws NotAuthorizedException When the schema declares no emergency access.
	 */
	private function declarationOffered(Schema $schema): BreakGlassDeclaration {
		$declaration = BreakGlassDeclaration::fromSchema(schema: $schema);
		if ($declaration === null) {
			throw new NotAuthorizedException(
				message: 'Schema "' . ((string)($schema->getSlug() ?? $schema->getId())) . '" does not offer emergency access'
			);
		}

		return $declaration;
	}//end declarationOffered()

	/**
	 * The signed-in user taking emergency access, refused without a reason or the right groups.
	 *
	 * @param BreakGlassDeclaration $declaration The schema's declaration.
	 * @param mixed                 $reason      Why; required.
	 *
	 * @return IUser The user.
	 *
	 * @throws NotAuthorizedException When nobody is signed in or the caller may not take it.
	 * @throws InvalidArgumentException When no reason is given.
	 */
	private function takingUser(BreakGlassDeclaration $declaration, mixed $reason): IUser {
		$user = $this->people->userSession->getUser();
		if ($user === null) {
			throw new NotAuthorizedException(message: 'Emergency access is taken by a signed-in user');
		}

		if (is_string($reason) === false || trim($reason) === '') {
			throw new InvalidArgumentException('A reason is required to take emergency access');
		}

		if ($declaration->mayBeTakenBy(callerGroups: $this->people->groupManager->getUserGroupIds($user)) === false) {
			throw new NotAuthorizedException(message: 'You may not take emergency access on this schema');
		}

		return $user;
	}//end takingUser()

	/**
	 * Record a use of the grant on the chained trail, once per verb per take per request.
	 *
	 * @param BreakGlassAsk  $ask  The record and the verb used.
	 * @param BreakGlassTake $take The take relied on.
	 *
	 * @return void
	 */
	private function recordUse(BreakGlassAsk $ask, BreakGlassTake $take): void {
		$key = $ask->object->getUuid() . '|' . $take->grantee . '|' . $ask->verb . '|' . $take->takenAt;
		if (isset($this->recordedUses[$key]) === true) {
			return;
		}

		$this->recordedUses[$key] = true;
		$this->trail->createAuditTrailEntry(
			object: $ask->object,
			action: self::USED_ACTION,
			context: $this->useContext(ask: $ask, take: $take),
			actorId: $take->grantee
		);
	}//end recordUse()

	/**
	 * The context a recorded use carries: who, which verb, and the take's window.
	 *
	 * @param BreakGlassAsk  $ask  The record and the verb used.
	 * @param BreakGlassTake $take The take relied on.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function useContext(BreakGlassAsk $ask, BreakGlassTake $take): array {
		return [
			'grantee' => $take->grantee,
			'verb' => $ask->verb,
			'takenAt' => BreakGlassTake::moment(timestamp: $take->takenAt),
			'until' => BreakGlassTake::moment(timestamp: $take->until),
		];
	}//end useContext()

	/**
	 * The administered limit on one run, in seconds; null when none is administered or it is malformed.
	 *
	 * @return int|null The limit.
	 */
	private function limitSeconds(): ?int {
		try {
			$configured = $this->runtime->appConfig->getValueString(AppIdentity::APP_ID, self::LIMIT_CONFIG_KEY, '');
		} catch (Throwable $e) {
			return null;
		}

		return BreakGlassDeclaration::durationSecondsOf(value: $configured);
	}//end limitSeconds()

	/**
	 * Tell every declared recipient at this moment.
	 *
	 * A recipient who cannot be told is logged, not fatal: the take is already
	 * sealed on the trail, and refusing the help at the counter because a
	 * notification failed would punish the person being helped.
	 *
	 * @param BreakGlassDeclaration $declaration The declaration naming the recipients.
	 * @param array<string, mixed>  $subject     The notice's subject parameters ({@see noticeSubject()}).
	 *
	 * @return void
	 */
	private function announce(BreakGlassDeclaration $declaration, array $subject): void {
		foreach ($this->recipients(declaration: $declaration, grantee: (string)$subject['grantee']) as $recipient) {
			try {
				$this->tell(recipient: $recipient, subject: $subject);
			} catch (Throwable $e) {
				$this->runtime->logger->warning(
					message: '[BreakGlassService] Could not tell a recipient about emergency access',
					context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $subject['objectUuid'], 'error' => $e->getMessage()]
				);
			}//end try
		}//end foreach
	}//end announce()

	/**
	 * Send one recipient the notice of a take.
	 *
	 * @param string               $recipient The recipient's uid.
	 * @param array<string, mixed> $subject   The notice's subject parameters.
	 *
	 * @return void
	 */
	private function tell(string $recipient, array $subject): void {
		$notification = $this->people->notifications->createNotification();
		$notification->setApp(AppIdentity::APP_ID);
		$notification->setUser($recipient);
		$notification->setDateTime(new DateTime('@' . $this->runtime->clock->getTime()));
		$notification->setObject('object', $subject['objectUuid']);
		$notification->setSubject(self::NOTIFICATION_SUBJECT, $subject);
		$this->people->notifications->notify($notification);
	}//end tell()

	/**
	 * The subject parameters of the notice a take sends: the record and the take.
	 *
	 * @param ObjectEntity         $object  The record.
	 * @param array<string, mixed> $context The take.
	 *
	 * @return array{objectTitle: string, objectUuid: string, grantee: mixed, verbs: string, until: mixed, reason: mixed} The parameters.
	 */
	private function noticeSubject(ObjectEntity $object, array $context): array {
		return [
			'objectTitle' => ($object->getName() ?? (string)$object->getUuid()),
			'objectUuid' => (string)$object->getUuid(),
			'grantee' => $context['grantee'],
			'verbs' => implode(', ', $context['verbs']),
			'until' => $context['until'],
			'reason' => $context['reason'],
		];
	}//end noticeSubject()

	/**
	 * The declared users and the members of the declared groups, each once.
	 *
	 * The grantee is told too when declared: the notice is the record that the
	 * grant was taken, and somebody taking it on their own team is still news.
	 *
	 * @param BreakGlassDeclaration $declaration The declaration.
	 * @param string                $grantee     Who took it.
	 *
	 * @return array<int, string> The recipients' uids.
	 */
	private function recipients(BreakGlassDeclaration $declaration, string $grantee): array {
		$recipients = $declaration->notifyUsers;
		foreach ($declaration->notifyGroups as $groupId) {
			$recipients = array_merge($recipients, $this->groupMembers(groupId: $groupId, grantee: $grantee));
		}

		return array_values(array_unique($recipients));
	}//end recipients()

	/**
	 * The uids of one declared group's members; none, with a warning, when the group does not exist.
	 *
	 * @param string $groupId The group id.
	 * @param string $grantee Who took the access, for the log.
	 *
	 * @return array<int, string> The uids.
	 */
	private function groupMembers(string $groupId, string $grantee): array {
		$group = $this->people->groupManager->get($groupId);
		if ($group === null) {
			$this->runtime->logger->warning(
				message: '[BreakGlassService] A declared recipient group does not exist',
				context: ['file' => __FILE__, 'line' => __LINE__, 'group' => $groupId, 'grantee' => $grantee]
			);
			return [];
		}

		return array_values(array_map(static fn ($member) => $member->getUID(), $group->getUsers()));
	}//end groupMembers()
}//end trait
