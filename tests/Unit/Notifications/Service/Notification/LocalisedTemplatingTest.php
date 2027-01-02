<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\LocalisedTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\PlaceholderValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins the placeholder evaluator with the register's languages: a language
 * map is read in the message's own language first, then in the register's
 * languages in their order.
 */
#[CoversClass(LocalisedTemplating::class)]
#[UsesClass(NotificationTemplating::class)]
#[UsesClass(PlaceholderValues::class)]
final class LocalisedTemplatingTest extends TestCase {

	private const DATA = ['subject' => ['en' => 'Call client', 'nl' => 'Bel klant', 'de' => 'Kunde anrufen']];

	private function templating(array $languages): LocalisedTemplating {
		return new LocalisedTemplating(new NotificationTemplating($this->createMock(LoggerInterface::class)), $languages);
	}

	public function testTheMessageLanguageIsReadFirst(): void {
		$text = $this->templating(['nl', 'en'])->render(text: 'Task: {{subject}}', data: self::DATA, context: [], locale: 'de');

		$this->assertSame('Task: Kunde anrufen', $text);
	}

	public function testAMissingMessageLanguageFallsBackToTheRegistersDefault(): void {
		$text = $this->templating(['nl', 'en'])->render(text: 'Task: {{subject}}', data: self::DATA, context: [], locale: 'fr');

		$this->assertSame('Task: Bel klant', $text);
	}

	public function testTheRegistersLanguagesAreAskedInTheirOrder(): void {
		$text = $this->templating(['en', 'nl'])->render(text: 'Task: {{subject}}', data: self::DATA, context: [], locale: 'fr');

		$this->assertSame('Task: Call client', $text);
	}
}
