<?php

/**
 * OpenRegister TokenGrantLapseJob
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use DateTime;
use DateTimeInterface;
use OCA\OpenRegister\Service\Rbac\StoredTokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Daily: warns the holder of every Consumer token whose grant ends within the warning window.
 *
 * The holder is the user the Consumer acts as. One notification per token:
 * the previous one for the same Consumer is replaced, so a daily sweep updates
 * the days left rather than stacking a warning per day. A grant without an end
 * date is not warned about here; it is refused at use.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */
class TokenGrantLapseJob extends TimedJob {

	/**
	 * The notification subject.
	 *
	 * @var string
	 */
	public const SUBJECT = 'token_grant_lapsing';

	/**
	 * The notification object type; the object id is the Consumer's uuid.
	 *
	 * @var string
	 */
	public const OBJECT_TYPE = 'token_grant';

	/**
	 * Once a day.
	 *
	 * @var int
	 */
	private const INTERVAL_SECONDS = 86400;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory           $time          Time factory for TimedJob, and the sweep's clock.
	 * @param LoggerInterface        $logger        Diagnostics.
	 * @param TokenGrantLapseSources $sources       The grants, whether one lapses soon, and whether its holder exists.
	 * @param INotificationManager   $notifications Sends the warning.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly LoggerInterface $logger,
		private readonly TokenGrantLapseSources $sources,
		private readonly INotificationManager $notifications,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
		$this->setTimeSensitivity(sensitivity: self::TIME_INSENSITIVE);
	}//end __construct()

	/**
	 * Warn the holder of every Consumer token about to lapse.
	 *
	 * It never throws: a job that raises is retried and eventually disabled,
	 * and one missed warning is smaller than a sweep that can never run again.
	 *
	 * @param mixed $argument The job argument (unused).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The TimedJob contract; the sweep takes no argument.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	#[\Override]
	protected function run($argument): void {
		try {
			$now    = $this->time->getDateTime();
			$warned = 0;
			foreach ($this->sources->consumers->consumerGrants() as $consumer) {
				$warned += $this->warnFor(consumer: $consumer, now: $now);
			}

			foreach (($this->sources->personalGrants?->all() ?? []) as $token) {
				$warned += $this->warnForPersonal(token: $token, now: $now);
			}

			$this->logger->info('[TokenGrantLapseJob] Warned {count} holders of lapsing tokens', ['count' => $warned]);
		} catch (Throwable $e) {
			$this->logger->warning('[TokenGrantLapseJob] Sweep failed: {error}', ['error' => $e->getMessage(), 'exception' => $e]);
		}
	}//end run()

	/**
	 * Warn the holder of one Consumer when its grant lapses within the window.
	 *
	 * @param array{tokenId: string, holder: string, name: string, stored: mixed} $consumer The Consumer, as the Consumer grants listing gives it.
	 * @param DateTimeInterface                                                   $now      The sweep's moment.
	 *
	 * @return int 1 when the holder was warned, else 0.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function warnFor(array $consumer, DateTimeInterface $now): int {
		$grant = StoredTokenGrant::read(stored: $consumer['stored'], tokenId: $consumer['tokenId']);

		return $this->notifyIfLapsing(
			warning: ['grant' => $grant, 'holder' => $consumer['holder'], 'name' => $consumer['name']],
			now: $now
		);
	}//end warnFor()

	/**
	 * Warn the owner of one personal token when its grant lapses within the window.
	 *
	 * @param array{uid: string, tokenId: string} $token The token: its owner and its id, as the personal grant store lists it.
	 * @param DateTimeInterface                   $now   The sweep's moment.
	 *
	 * @return int 1 when the owner was warned, else 0.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function warnForPersonal(array $token, DateTimeInterface $now): int {
		$uid   = $token['uid'];
		$grant = $this->sources->personalGrants?->grantFor(uid: $uid, tokenId: $token['tokenId']);
		if ($grant === null) {
			return 0;
		}

		return $this->notifyIfLapsing(warning: ['grant' => $grant, 'holder' => $uid, 'name' => $grant->tokenId], now: $now);
	}//end warnForPersonal()

	/**
	 * Notify the holder when the grant lapses within the warning window.
	 *
	 * The notification's object is the grant's token id, so a new warning
	 * replaces the previous one for the same token instead of stacking.
	 *
	 * @param array{grant: TokenGrant|null, holder: string, name: string} $warning The grant or null, the user to warn, the token's name.
	 * @param DateTimeInterface                                           $now     The sweep's moment.
	 *
	 * @return int 1 when the holder was warned, else 0.
	 */
	private function notifyIfLapsing(array $warning, DateTimeInterface $now): int {
		['grant' => $grant, 'holder' => $holder, 'name' => $name] = $warning;
		if ($this->lapsesSoon(grant: $grant, now: $now) === false || $this->isUser(uid: $holder) === false) {
			return 0;
		}

		$this->deliver(
			notification: $this->notificationFor(holder: $holder, tokenId: $grant->tokenId)->setSubject(
				self::SUBJECT,
				['token' => $name, 'endsAt' => $grant->expiresAt->format('Y-m-d'), 'daysLeft' => (int)$grant->daysLeft(now: $now)]
			)
		);

		return 1;
	}//end notifyIfLapsing()

	/**
	 * Whether there is a grant with an end date that falls within the warning window.
	 *
	 * @param TokenGrant|null   $grant The grant, or null for none.
	 * @param DateTimeInterface $now   The sweep's moment.
	 *
	 * @return bool True when the grant lapses soon.
	 *
	 * @psalm-assert-if-true TokenGrant $grant
	 * @psalm-assert-if-true !null $grant->expiresAt
	 */
	private function lapsesSoon(?TokenGrant $grant, DateTimeInterface $now): bool {
		return $grant !== null && $grant->expiresAt !== null && $this->sources->validator->lapsesSoon(grant: $grant, now: $now) === true;
	}//end lapsesSoon()

	/**
	 * Whether the uid names an existing user, with exactly that uid.
	 *
	 * @param string $uid The uid.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	private function isUser(string $uid): bool {
		return $uid !== '' && $this->sources->users->get($uid)?->getUID() === $uid;
	}//end isUser()

	/**
	 * A lapse warning to the holder about the token, without its subject yet.
	 *
	 * @param string $holder  The user to warn.
	 * @param string $tokenId The token.
	 *
	 * @return INotification
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	private function notificationFor(string $holder, string $tokenId): INotification {
		return $this->notifications->createNotification()
			->setApp('openregister')
			->setUser($holder)
			->setObject(self::OBJECT_TYPE, $tokenId);
	}//end notificationFor()

	/**
	 * Replace any earlier warning about the same token, then send this one, dated now.
	 *
	 * @param INotification $notification The warning.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	private function deliver(INotification $notification): void {
		$this->notifications->markProcessed($notification);
		$this->notifications->notify($notification->setDateTime(new DateTime()));
	}//end deliver()
}//end class
