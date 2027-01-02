<?php

/**
 * Tests for the delegation consent prompt's scope and expiry.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notification\ConsentPromptDraft;
use OCA\OpenRegister\Notification\DelegationConsentRenderer;
use OCA\OpenRegister\Notification\DisplayNames;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Notification\IAction;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DelegationConsentRenderer::class)]
#[CoversClass(ConsentPromptDraft::class)]
#[CoversClass(DisplayNames::class)]
class DelegationConsentRendererTest extends TestCase {

	/**
	 * Render a consent prompt and return what it wrote.
	 *
	 * @param array $parameters The notification's subject parameters.
	 *
	 * @return array{rich: string, richParameters: array, parsed: string}
	 */
	private function render(array $parameters): array {
		$written = ['rich' => '', 'richParameters' => [], 'parsed' => ''];

		$notification = $this->createMock(INotification::class);
		$notification->method('getSubject')->willReturn('delegation_consent_requested');
		$notification->method('getSubjectParameters')->willReturn($parameters);
		$notification->method('setRichSubject')->willReturnSelf();
		$notification->method('setParsedSubject')->willReturnSelf();
		$notification->method('setRichMessage')->willReturnCallback(
			function (string $message, array $richParameters = []) use (&$written, $notification): INotification {
				$written['rich'] = $message;
				$written['richParameters'] = $richParameters;

				return $notification;
			}
		);
		$notification->method('setParsedMessage')->willReturnCallback(
			function (string $message) use (&$written, $notification): INotification {
				$written['parsed'] = $message;

				return $notification;
			}
		);
		$notification->method('setIcon')->willReturnSelf();
		$notification->method('createAction')->willReturn($this->createMock(IAction::class));

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, $args = []): string => vsprintf($text, array_map('strval', (array)$args))
		);
		$l10n->method('l')->willReturnCallback(
			static fn (string $type, $data): string => $type . ':' . $data->format('Y-m-d H:i')
		);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturn('https://example.test/answer');
		$urls->method('imagePath')->willReturn('/img/app.svg');

		$renderer = new DelegationConsentRenderer($urls, new DisplayNames(null));
		$renderer->render($notification, $l10n);

		return $written;
	}//end render()

	public function testTheMessageNamesTheScopeAndTheExpiryFromTheParameters(): void {
		$written = $this->render(
			['principal' => 'alice', 'actingAs' => 'mayor', 'grantUuid' => 'g-1', 'scope' => 'register: zaken', 'expiresAt' => '2031-02-03T04:05:06+00:00']
		);

		$this->assertStringContainsString('Covers: register: zaken. Ends: datetime:2031-02-03 04:05.', $written['parsed']);
		$this->assertSame('register: zaken', $written['richParameters']['scope']['name']);
		$this->assertSame('datetime:2031-02-03 04:05', $written['richParameters']['expiry']['name']);
		$this->assertStringContainsString('{scope}', $written['rich']);
		$this->assertStringContainsString('{expiry}', $written['rich']);
	}//end testTheMessageNamesTheScopeAndTheExpiryFromTheParameters()

	public function testAMissingScopeAndExpiryAreSaidToBeMissing(): void {
		$written = $this->render(['principal' => 'alice', 'actingAs' => 'mayor', 'grantUuid' => 'g-1', 'scope' => '', 'expiresAt' => '']);

		$this->assertStringContainsString('Covers: no limit is recorded. Ends: no end date is recorded.', $written['parsed']);
		$this->assertSame('no limit is recorded', $written['richParameters']['scope']['name']);
		$this->assertSame('no end date is recorded', $written['richParameters']['expiry']['name']);
	}//end testAMissingScopeAndExpiryAreSaidToBeMissing()

	public function testAPromptSentBeforeTheTermsExistedStatesNothingAboutThem(): void {
		$written = $this->render(['principal' => 'alice', 'actingAs' => 'mayor', 'grantUuid' => 'g-1']);

		$this->assertStringNotContainsString('Covers', $written['parsed']);
		$this->assertStringNotContainsString('{scope}', $written['rich']);
		$this->assertArrayNotHasKey('scope', $written['richParameters']);
	}//end testAPromptSentBeforeTheTermsExistedStatesNothingAboutThem()

	public function testAnUnreadableExpiryIsShownAsStored(): void {
		$written = $this->render(['principal' => 'alice', 'grantUuid' => 'g-1', 'scope' => 'x: y', 'expiresAt' => 'not a date']);

		$this->assertSame('not a date', $written['richParameters']['expiry']['name']);
	}//end testAnUnreadableExpiryIsShownAsStored()

	public function testTheRichAndPlainFormsSayTheSameThing(): void {
		$written = $this->render(['principal' => 'alice', 'grantUuid' => 'g-1', 'scope' => 'a: b', 'expiresAt' => '2031-02-03T04:05:06+00:00']);

		$rich = str_replace(
			['{scope}', '{expiry}', '{requester}'],
			[$written['richParameters']['scope']['name'], $written['richParameters']['expiry']['name'], $written['richParameters']['requester']['name']],
			$written['rich']
		);

		$this->assertSame($written['parsed'], $rich);
	}//end testTheRichAndPlainFormsSayTheSameThing()
}//end class
