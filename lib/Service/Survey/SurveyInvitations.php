<?php

/**
 * Sends a survey invitation: a link that answers without an account, or a blocked record with its reason.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survey
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-002-an-invitation-is-answerable-without-an-account
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Survey;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Utility\ITimeFactory;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * One invitation per call, with the fatigue limit applied to its respondent first.
 *
 * The answering token is an access link (`access-by-link-not-by-account`) over the
 * invitation object, not a second token scheme. The invitation keeps the link's
 * uuid in `token`, never its anchor: whoever may read invitations must not be able
 * to answer on a respondent's behalf. The anchor is handed back once, to the caller
 * who sends it.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-002-an-invitation-is-answerable-without-an-account
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Survey records, the object write path and the link
 *                                                service are the three things an invitation is.
 */
class SurveyInvitations {

	/**
	 * The app config key holding how many invitations one respondent may get in the period; 0 is no limit.
	 */
	public const FATIGUE_MAXIMUM_KEY = 'survey_fatigue_maximum';

	/**
	 * The app config key holding the fatigue period, in days.
	 */
	public const FATIGUE_PERIOD_KEY = 'survey_fatigue_period_days';

	/**
	 * The fatigue period when none is configured.
	 */
	public const DEFAULT_FATIGUE_PERIOD_DAYS = 90;

	/**
	 * How long the link outlives the invitation's expiry.
	 *
	 * The link answers 404 once it expires, and a 404 does not say why. Kept a while
	 * longer, the link lets a respondent who comes late read that the invitation
	 * expired, which is what the invitation itself decides.
	 */
	public const LINK_GRACE_DAYS = 30;

	/**
	 * Constructor.
	 *
	 * @param SurveyRecords           $records The survey and the respondent's invitations.
	 * @param SurveyFatigueConfig     $fatigue The fatigue rule and the app config holding its limit.
	 * @param SurveyInvitationOutlets $outlets Writes the invitation and mints the answering link.
	 * @param ITimeFactory            $clock   The moment of sending.
	 */
	public function __construct(
		private readonly SurveyRecords $records,
		private readonly SurveyFatigueConfig $fatigue,
		private readonly SurveyInvitationOutlets $outlets,
		private readonly ITimeFactory $clock,
	) {
	}//end __construct()

	/**
	 * Send one invitation, or record it blocked when the respondent is over the fatigue limit.
	 *
	 * Every refusal of the request itself (no respondent, no readable or future expiry,
	 * no survey) is raised before anything is written. A fatigue block is not a refusal:
	 * it is written, with state `blocked` and its reason, so the gap in the response
	 * data has a reason.
	 *
	 * @param SurveyInvitationRequest $request The invitation to send.
	 *
	 * @return array{invitation: array<string, mixed>, blocked: bool, reason: string, anchor: string|null}
	 *         The written invitation, whether it was blocked and why, and the link anchor to send.
	 *
	 * @throws InvalidArgumentException When the request cannot be sent at all.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	public function invite(SurveyInvitationRequest $request): array {
		$data = self::dataOf(request: $request);
		$now = $this->clock->now();
		$expiry = self::expiryOf(expiresAt: $request->expiresAt, now: $now);
		$within = SurveyPlace::inRegister(register: $request->register);
		$table = $this->invitationTable(within: $within, surveyUuid: $request->survey);

		$reason = $this->fatigueRefusal(respondent: new SurveyRespondent(within: $within, address: $data['respondent']), now: $now);
		if ($reason !== null) {
			return $this->writeBlocked(draft: new InvitationDraft(table: $table, data: $data), reason: $reason);
		}

		return $this->writeSent(
			draft: new InvitationDraft(table: $table, data: $data),
			grant: new InvitationLinkGrant(minter: $request->minter, expiry: $expiry)
		);
	}//end invite()

	/**
	 * The data an invitation is written with: its survey, subject and the respondent's trimmed address.
	 *
	 * @param SurveyInvitationRequest $request The invitation to send.
	 *
	 * @return array{survey: mixed, subjectObject: mixed, respondent: string} The data.
	 *
	 * @throws InvalidArgumentException When there is no respondent address.
	 */
	private static function dataOf(SurveyInvitationRequest $request): array {
		return ['survey' => $request->survey, 'subjectObject' => $request->subjectObject, 'respondent' => self::respondentOf(request: $request)];
	}//end dataOf()

	/**
	 * The respondent's address, trimmed.
	 *
	 * @param SurveyInvitationRequest $request The invitation to send.
	 *
	 * @return string The address.
	 *
	 * @throws InvalidArgumentException When there is none.
	 */
	private static function respondentOf(SurveyInvitationRequest $request): string {
		$respondent = trim($request->respondent);
		if ($respondent === '') {
			throw new InvalidArgumentException('A survey invitation needs a respondent address.');
		}

		return $respondent;
	}//end respondentOf()

	/**
	 * Write the invitation as blocked, with its reason, and send no link.
	 *
	 * @param InvitationDraft $draft  The invitation table and the data so far.
	 * @param string          $reason Why it was blocked.
	 *
	 * @return array{invitation: array<string, mixed>, blocked: bool, reason: string, anchor: string|null}
	 *         The written invitation, blocked.
	 */
	private function writeBlocked(InvitationDraft $draft, string $reason): array {
		$data = $draft->data;
		$data['state'] = SurveyRules::BLOCKED;
		$data['blockedReason'] = $reason;

		return [
			'invitation' => $this->write(draft: new InvitationDraft(table: $draft->table, data: $data), uuid: null),
			'blocked' => true,
			'reason' => $reason,
			'anchor' => null,
		];
	}//end writeBlocked()

	/**
	 * Mint the answering link and write the invitation as sent, carrying the link's uuid.
	 *
	 * The link is minted first, over the uuid the invitation will get, so the
	 * invitation is written once and never exists without its token. A link
	 * left over by a write that failed opens nothing: its subject never existed.
	 *
	 * @param InvitationDraft     $draft The invitation table and the data so far.
	 * @param InvitationLinkGrant $grant The user the link is minted for and when the invitation expires.
	 *
	 * @return array{invitation: array<string, mixed>, blocked: bool, reason: string, anchor: string|null}
	 *         The written invitation and the link anchor to send.
	 */
	private function writeSent(InvitationDraft $draft, InvitationLinkGrant $grant): array {
		$uuid = Uuid::v4()->toRfc4122();
		$link = $this->mintLink(grant: $grant, uuid: $uuid);

		$data = $draft->data;
		$data['state'] = SurveyRules::SENT;
		$data['expiresAt'] = $grant->expiry->format(DateTimeInterface::ATOM);
		$data['token'] = $link['uuid'];

		return [
			'invitation' => $this->write(draft: new InvitationDraft(table: $draft->table, data: $data), uuid: $uuid),
			'blocked' => false,
			'reason' => '',
			'anchor' => $link['anchor'],
		];
	}//end writeSent()

	/**
	 * Mint the answering link over the invitation's uuid; it outlives the invitation by the grace period.
	 *
	 * @param InvitationLinkGrant $grant The user the link is minted for and when the invitation expires.
	 * @param string              $uuid  The uuid the invitation will get.
	 *
	 * @return array{uuid: string, anchor: string} The link's uuid and the anchor to hand out.
	 */
	private function mintLink(InvitationLinkGrant $grant, string $uuid): array {
		return $this->outlets->links->mintObjectLink(
			minter: $grant->minter,
			objectUuid: $uuid,
			expiresAt: $grant->expiry->add(new DateInterval('P'.self::LINK_GRACE_DAYS.'D'))->format(DateTimeInterface::ATOM),
			label: 'Survey invitation'
		);
	}//end mintLink()

	/**
	 * The fatigue limit as configured; a maximum of 0 is no limit.
	 *
	 * @return FatigueLimit The limit.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	public function fatigueLimit(): FatigueLimit {
		$period = $this->fatigue->appConfig->getValueInt('openregister', self::FATIGUE_PERIOD_KEY, self::DEFAULT_FATIGUE_PERIOD_DAYS);

		return new FatigueLimit(
			maximum: max(0, $this->fatigue->appConfig->getValueInt('openregister', self::FATIGUE_MAXIMUM_KEY, 0)),
			periodDays: max(1, $period)
		);
	}//end fatigueLimit()

	/**
	 * How many invitations the respondent was sent since a moment, whichever survey sent them.
	 *
	 * A blocked invitation was never sent, so it does not count: counting it would
	 * keep a respondent blocked by the record of having been blocked.
	 *
	 * @param SurveyRespondent  $respondent The respondent's address and the survey register.
	 * @param DateTimeImmutable $since      The start of the period; an invitation created at this moment counts.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	public function recentInvitations(SurveyRespondent $respondent, DateTimeImmutable $since): int {
		$start = $since->getTimestamp();
		$count = 0;
		foreach ($this->records->invitationsTo(within: $respondent->within, respondent: $respondent->address) as $invitation) {
			$state = (string)(((array)$invitation->getObject())['state'] ?? SurveyRules::SENT);
			$created = $invitation->getCreated();
			// An invitation with no creation time cannot be shown to be outside
			// the period, so it counts: a limit that leaks is no limit.
			if ($state !== SurveyRules::BLOCKED && ($created === null || $created->getTimestamp() >= $start)) {
				$count++;
			}
		}

		return $count;
	}//end recentInvitations()

	/**
	 * The fatigue refusal for this respondent now, or null when the limit allows another invitation.
	 *
	 * @param SurveyRespondent  $respondent The respondent's address and the survey register.
	 * @param DateTimeImmutable $now        The moment of sending.
	 *
	 * @return string|null The reason, or null.
	 */
	private function fatigueRefusal(SurveyRespondent $respondent, DateTimeImmutable $now): ?string {
		$limit = $this->fatigueLimit();
		if ($limit->maximum === 0) {
			return null;
		}

		return $this->fatigue->rules->refuseForFatigue(
			recentInvitations: $this->recentInvitations(
				respondent: $respondent,
				since: $now->sub(new DateInterval('P'.max(1, $limit->periodDays).'D'))
			),
			limit: $limit
		);
	}//end fatigueRefusal()

	/**
	 * The invitation table of the survey's register, once the survey is known to exist there.
	 *
	 * @param ObjectEntity $within     An object in the survey register.
	 * @param string       $surveyUuid The survey's uuid.
	 *
	 * @return RegisterSchema The invitation table.
	 *
	 * @throws InvalidArgumentException When the register holds no such survey or no invitation schema.
	 */
	private function invitationTable(ObjectEntity $within, string $surveyUuid): RegisterSchema {
		if ($this->surveyExists(within: $within, surveyUuid: $surveyUuid) === false) {
			throw new InvalidArgumentException(sprintf("'%s' is not a survey in this register.", $surveyUuid));
		}

		$table = $this->records->tableOf(within: $within, slug: SurveyRecords::INVITATION);
		if ($table === null) {
			throw new InvalidArgumentException('This register holds no survey invitations.');
		}

		return $table;
	}//end invitationTable()

	/**
	 * Whether the register holds the survey; a lookup that fails is a survey that is not there.
	 *
	 * @param ObjectEntity $within     An object in the survey register.
	 * @param string       $surveyUuid The survey's uuid.
	 *
	 * @return bool Whether it exists.
	 */
	private function surveyExists(ObjectEntity $within, string $surveyUuid): bool {
		try {
			return $this->records->survey(within: $within, surveyUuid: $surveyUuid) !== null;
		} catch (Throwable $missing) {
			unset($missing);
			return false;
		}
	}//end surveyExists()

	/**
	 * Write the invitation; the survey register's rules decide, not the caller's rights.
	 *
	 * @param InvitationDraft $draft The invitation table and the invitation.
	 * @param string|null     $uuid  The uuid to write it under, or null for a new one.
	 *
	 * @return array<string, mixed> The written invitation, with its id.
	 */
	private function write(InvitationDraft $draft, ?string $uuid): array {
		$saved = $this->outlets->objects->saveObject(
			object: $draft->data,
			options: self::saveOptions(draft: $draft, uuid: $uuid),
			_rbac: false,
			_multitenancy: false
		);

		return array_merge((array)$saved->getObject(), ['id' => (string)$saved->getUuid()]);
	}//end write()

	/**
	 * The save options for an invitation: its table's register and schema, and the uuid.
	 *
	 * @param InvitationDraft $draft The invitation table and the invitation.
	 * @param string|null     $uuid  The uuid to write it under, or null for a new one.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private static function saveOptions(InvitationDraft $draft, ?string $uuid): ObjectSaveOptions {
		$table = $draft->table;

		return new ObjectSaveOptions(
			target: new ObjectFindTarget(
				register: (string)$table->register->getId(),
				schema: (string)$table->schema->getId()
			),
			uuid: $uuid
		);
	}//end saveOptions()

	/**
	 * The expiry as a moment after now.
	 *
	 * @param string            $expiresAt The expiry as given.
	 * @param DateTimeImmutable $now       The moment of sending.
	 *
	 * @return DateTimeImmutable The expiry.
	 *
	 * @throws InvalidArgumentException When it is missing, unreadable or not after now.
	 */
	private static function expiryOf(string $expiresAt, DateTimeImmutable $now): DateTimeImmutable {
		$raw = trim($expiresAt);
		if ($raw === '') {
			throw new InvalidArgumentException('A survey invitation needs an expiry.');
		}

		$expiry = self::readDate(raw: $raw);
		if ($expiry <= $now) {
			throw new InvalidArgumentException('A survey invitation must expire in the future.');
		}

		return $expiry;
	}//end expiryOf()

	/**
	 * A date as given, read.
	 *
	 * @param string $raw The date, trimmed and not empty.
	 *
	 * @return DateTimeImmutable The date.
	 *
	 * @throws InvalidArgumentException When it is unreadable.
	 */
	private static function readDate(string $raw): DateTimeImmutable {
		try {
			return new DateTimeImmutable($raw);
		} catch (Exception $unreadable) {
			unset($unreadable);
			throw new InvalidArgumentException(sprintf("'%s' is not a date this instance can read.", $raw));
		}
	}//end readDate()
}//end class
