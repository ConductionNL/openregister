<?php

/**
 * The e-Depot transfer notifications are rendered, not dropped.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notification
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
use OCA\OpenRegister\Notification\SubjectRenderers;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;

final class TransferSubjectRendererTest extends TestCase {

	/** @var array<string, string> */
	private array $parsed = [];

	private function render(string $subject, array $parameters): void {
		$notification = $this->createMock(INotification::class);
		$notification->method('getSubject')->willReturn($subject);
		$notification->method('getSubjectParameters')->willReturn($parameters);
		foreach (['setParsedSubject', 'setParsedMessage', 'setIcon'] as $setter) {
			$notification->method($setter)->willReturnCallback(
				function (string $value) use ($notification, $setter): INotification {
					$this->parsed[$setter] = $value;
					return $notification;
				}
			);
		}

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willReturn('/apps/openregister/img/app.svg');
		$urls->method('getAbsoluteURL')->willReturnArgument(0);

		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$l->method('n')->willReturnCallback(
			static function (string $one, string $many, int $count): string {
				$text = $many;
				if ($count === 1) {
					$text = $one;
				}

				return str_replace('%n', (string)$count, $text);
			}
		);

		(new SubjectRenderers(urlGenerator: $urls, userManager: null))->render(notification: $notification, l: $l);
	}//end render()

	public function testANewTransferListAsksForApproval(): void {
		$this->render('edepot_transfer_list_created', ['uuid' => 'l-1', 'objectCount' => 3]);

		$this->assertSame('A transfer list waits for your approval', $this->parsed['setParsedSubject']);
		$this->assertStringStartsWith('3 records are ready', $this->parsed['setParsedMessage']);
	}//end testANewTransferListAsksForApproval()

	public function testAnExhaustedTransferSaysNothingIsRetried(): void {
		$this->render('edepot_transfer_failed', ['uuid' => 'l-1', 'objectCount' => 1, 'attempts' => 10]);

		$this->assertSame('A transfer to the e-Depot failed', $this->parsed['setParsedSubject']);
		$this->assertStringContainsString('after 10 attempts', $this->parsed['setParsedMessage']);
		$this->assertStringContainsString('Nothing is retried', $this->parsed['setParsedMessage']);
	}//end testAnExhaustedTransferSaysNothingIsRetried()

	public function testTheDutchCatalogueCarriesBoth(): void {
		$catalogue = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/nl.json'), true)['translations'];

		$this->assertArrayHasKey('A transfer list waits for your approval', $catalogue);
		$this->assertArrayHasKey('A transfer to the e-Depot failed', $catalogue);
		$key = '_The e-Depot could not be reached after %n attempt. Nothing is retried until you start the transfer again._'
			. '::_The e-Depot could not be reached after %n attempts. Nothing is retried until you start the transfer again._';
		$this->assertCount(2, $catalogue[$key]);
	}//end testTheDutchCatalogueCarriesBoth()
}//end class
