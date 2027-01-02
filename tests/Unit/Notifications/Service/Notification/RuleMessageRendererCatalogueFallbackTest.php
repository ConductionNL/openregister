<?php

/**
 * Unit tests for RuleMessageRenderer's l10n catalogue fallback (openregister#4300 points 2 and 3).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\Service\Notification\MessageTarget;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\RuleFiring;
use OCA\OpenRegister\Notifications\Service\Notification\LocalisedTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\RuleMessageRenderer;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A recipient whose language a rule's text map does not carry reads the map's
 * English text through OpenRegister's catalogue when the catalogue translates
 * it; otherwise the map's own fallback chain still decides. The auto-derived
 * body goes through the catalogue as well.
 */
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\RuleMessageRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\LocalisedTemplating::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\MessageTarget::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\PlaceholderValues::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RuleFiring::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\NotificationRunTally::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
final class RuleMessageRendererCatalogueFallbackTest extends TestCase {

	/**
	 * The languages the factory was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

	/**
	 * A factory whose catalogue translates the given English texts into Russian.
	 *
	 * @param array<string, string> $catalogue English => Russian.
	 *
	 * @return IFactory
	 */
	private function factory(array $catalogue): IFactory {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf(($catalogue[$text] ?? $text), $parameters)
		);
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturnCallback(
			function (string $app, ?string $lang = null) use ($l10n): IL10N {
				$this->asked[] = $app.':'.(string)$lang;
				return $l10n;
			}
		);

		return $factory;
	}

	/**
	 * @param array<string, mixed> $spec The rule.
	 * @param array<string, mixed> $data The object's data.
	 */
	private function firing(array $spec, array $data = []): RuleFiring {
		$object = new ObjectEntity();
		$object->setObject($data);
		$firing = new RuleFiring(new \OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule('rule-1', $spec, new Schema(), 'object_created'), $object, []);
		$firing->originApp = 'decidiq';

		return $firing;
	}

	private function renderer(?IFactory $factory): RuleMessageRenderer {
		$logger = $this->createMock(LoggerInterface::class);

		return new RuleMessageRenderer(new LocalisedTemplating(new NotificationTemplating(logger: $logger), ['nl', 'en']), null, $logger, $factory);
	}

	public function testAMissingLanguageReadsTheEnglishTextThroughTheCatalogue(): void {
		$firing = $this->firing(['subject' => ['nl' => 'Nieuwe zaak', 'en' => 'New case']]);

		$subject = $this->renderer($this->factory(['New case' => 'Новое дело']))->subject(new MessageTarget($firing, 'ru'));

		$this->assertSame('Новое дело', $subject);
		$this->assertSame(['openregister:ru'], $this->asked);
	}

	public function testWithoutACatalogueTranslationTheDeclaredDefaultStillWins(): void {
		$firing = $this->firing(['subject' => ['nl' => 'Nieuwe zaak', 'en' => 'New case']]);

		$subject = $this->renderer($this->factory([]))->subject(new MessageTarget($firing, 'ru'));

		$this->assertSame('Nieuwe zaak', $subject);
	}

	public function testTheRecipientsOwnLanguageInTheMapIsNeverOverridden(): void {
		$firing = $this->firing(['subject' => ['nl' => 'Nieuwe zaak', 'en' => 'New case']]);

		$subject = $this->renderer($this->factory(['New case' => 'Nieuwe zaak (catalogus)']))->subject(new MessageTarget($firing, 'nl'));

		$this->assertSame('Nieuwe zaak', $subject);
		$this->assertSame([], $this->asked);
	}

	public function testAMapWithoutEnglishOrATextWithAPercentIsNotLookedUp(): void {
		$noEnglish = $this->firing(['subject' => ['nl' => 'Nieuwe zaak']]);
		$percent = $this->firing(['subject' => ['nl' => 'Korting', 'en' => '50% off']]);
		$renderer = $this->renderer($this->factory(['50% off' => 'never']));

		$this->assertSame('Nieuwe zaak', $renderer->subject(new MessageTarget($noEnglish, 'ru')));
		$this->assertSame('Korting', $renderer->subject(new MessageTarget($percent, 'ru')));
		$this->assertSame([], $this->asked);
	}

	public function testATranslatedTemplateStillInterpolatesItsPlaceholders(): void {
		$firing = $this->firing(['subject' => ['en' => 'Case {{ title }}']], ['title' => 'Bouwvergunning']);

		$subject = $this->renderer($this->factory(['Case {{ title }}' => 'Дело {{ title }}']))
			->subject(new MessageTarget($firing, 'ru'));

		$this->assertSame('Дело Bouwvergunning', $subject);
	}

	public function testABroadcastWithoutALanguageKeepsTheMapChain(): void {
		$firing = $this->firing(['subject' => ['nl' => 'Nieuwe zaak', 'en' => 'New case']]);

		$subject = $this->renderer($this->factory(['New case' => 'Новое дело']))->subject(new MessageTarget($firing, null));

		$this->assertSame('Nieuwe zaak', $subject);
		$this->assertSame([], $this->asked);
	}

	public function testTheDerivedBodyGoesThroughTheCatalogue(): void {
		$firing = $this->firing([]);
		$firing->actions = [['url' => '/apps/decidiq/x']];

		$body = $this->renderer($this->factory(['Open in %s.' => 'Открыть в %s.']))->body(new MessageTarget($firing, 'ru'));

		$this->assertSame('Открыть в Decidiq.', $body);
	}

	public function testWithoutAFactoryOrWhenTheCatalogueFailsTheBodyIsEnglish(): void {
		$firing = $this->firing([]);
		$firing->actions = [['url' => '/apps/decidiq/x']];
		$failing = $this->createMock(IFactory::class);
		$failing->method('get')->willThrowException(new RuntimeException('no catalogue'));

		$this->assertSame('Open in Decidiq.', $this->renderer(null)->body(new MessageTarget($firing, 'ru')));
		$this->assertSame('Open in Decidiq.', $this->renderer($failing)->body(new MessageTarget($firing, 'ru')));
		$this->assertSame('New case', $this->renderer($failing)->subject(
			new MessageTarget($this->firing(['subject' => ['en' => 'New case']]), 'ru')
		));
	}
}//end class
