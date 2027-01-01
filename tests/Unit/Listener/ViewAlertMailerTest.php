<?php

/**
 * ViewAlertMailer: one alert email per recipient, in their language.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;
use OCA\OpenRegister\Listener\ViewAlertDeliveryRun;
use OCA\OpenRegister\Listener\ViewAlertMail;
use OCA\OpenRegister\Listener\ViewAlertMailer;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Each recipient gets the subject and body in their own language; an undelivered email is logged.
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-alert-fires-once-per-crossing-and-re-arms
 */
#[CoversClass(ViewAlertMailer::class)]
#[UsesClass(\OCA\OpenRegister\Listener\ViewAlertDeliveryRun::class)]
#[UsesClass(\OCA\OpenRegister\Listener\ViewAlertMail::class)]
final class ViewAlertMailerTest extends TestCase {

	/**
	 * The emails sent: uid, subject and body.
	 *
	 * @var list<array{uid: string, subject: string, body: string}>
	 */
	private array $sent = [];

	/**
	 * The outcome send() gives per uid; dispatched when not listed.
	 *
	 * @var array<string, string>
	 */
	private array $outcomes = [];

	/**
	 * A mailer whose translations prefix the language, for users whose language is their uid's language part.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return ViewAlertMailer
	 */
	private function mailer(LoggerInterface $logger): ViewAlertMailer {
		$email = $this->createMock(MessageChannelsInterface::class);
		$email->method('send')->willReturnCallback(function (string $uid, string $subject, string $body): string {
			$this->sent[] = ['uid' => $uid, 'subject' => $subject, 'body' => $body];
			return ($this->outcomes[$uid] ?? MessageChannelsInterface::OUTCOME_DISPATCHED);
		});

		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(function (string $uid): IUser {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			return $user;
		});

		$factory = $this->createMock(IFactory::class);
		$factory->method('getUserLanguage')->willReturnCallback(static fn (?IUser $user): string => explode('-', (string) $user?->getUID())[0]);
		$factory->method('get')->willReturnCallback(function (string $app, ?string $lang): IL10N {
			$this->assertSame('openregister', $app);
			$l = $this->createMock(IL10N::class);
			$l->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => '['.$lang.'] '.vsprintf($text, $parameters));
			return $l;
		});

		return new ViewAlertMailer(new ViewAlertMail($email, $factory, $users), $logger);
	}//end mailer()

	private function deliveryRun(string $operator, string ...$uids): ViewAlertDeliveryRun {
		$run             = new ViewAlertDeliveryRun();
		$run->uids       = $uids;
		$run->parameters = ['view' => 'Open cases', 'viewId' => 'v-7', 'count' => '42', 'threshold' => '40', 'operator' => $operator];
		return $run;
	}//end deliveryRun()

	public function testEveryRecipientGetsTheAlertInTheirLanguage(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$this->mailer($logger)->mailAll($this->deliveryRun(ViewAlertsInterface::GTE, 'nl-anna', 'de-bert'));

		$this->assertSame(
			[
				['uid' => 'nl-anna', 'subject' => '[nl] Open cases is at 42', 'body' => '[nl] The view Open cases counts 42, at or above its threshold of 40.'],
				['uid' => 'de-bert', 'subject' => '[de] Open cases is at 42', 'body' => '[de] The view Open cases counts 42, at or above its threshold of 40.'],
			],
			$this->sent
		);
	}//end testEveryRecipientGetsTheAlertInTheirLanguage()

	public function testABelowThresholdAlertSaysAtOrBelow(): void {
		$this->mailer($this->createMock(LoggerInterface::class))->mailAll($this->deliveryRun(ViewAlertsInterface::LTE, 'en-carol'));

		$this->assertSame('[en] The view Open cases counts 42, at or below its threshold of 40.', $this->sent[0]['body']);
	}//end testABelowThresholdAlertSaysAtOrBelow()

	public function testAnUndeliveredEmailIsLoggedAndTheOthersStillGo(): void {
		$this->outcomes = ['nl-dirk' => 'kill_switch'];
		$logger         = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('was not sent'),
			['view' => 'v-7', 'uid' => 'nl-dirk', 'outcome' => 'kill_switch']
		);

		$this->mailer($logger)->mailAll($this->deliveryRun(ViewAlertsInterface::GTE, 'nl-dirk', 'en-eve'));

		$this->assertSame(['nl-dirk', 'en-eve'], array_column($this->sent, 'uid'));
	}//end testAnUndeliveredEmailIsLoggedAndTheOthersStillGo()

	public function testARunWithoutRecipientsSendsNothing(): void {
		$this->mailer($this->createMock(LoggerInterface::class))->mailAll($this->deliveryRun(ViewAlertsInterface::GTE));

		$this->assertSame([], $this->sent);
	}//end testARunWithoutRecipientsSendsNothing()
}//end class
