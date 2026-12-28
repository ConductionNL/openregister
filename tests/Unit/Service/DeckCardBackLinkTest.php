<?php

/**
 * DeckCardBackLinkTest
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/nextcloud-entity-relations/spec.md#scenario-delete-object-with-deck-card-links
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Service\DeckCardBackLink;
use OCA\OpenRegister\Service\DeckPlatform;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCP\App\IAppManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The back-link a card gets when it is made from an object, and its removal when the object goes.
 */
class DeckCardBackLinkTest extends TestCase {
	private const UUID = 'abc-123';
	private const LINE = '[Object: abc-123](/apps/openregister/objects/abc-123)';

	/**
	 * Deck's card service as the class under test sees it: find() gives the card, update() is recorded.
	 *
	 * @var object
	 */
	private object $cardService;

	/**
	 * The logger, to check a failed rewrite is logged.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	protected function setUp(): void {
		if (class_exists('OCA\\Deck\\Service\\CardService') === false) {
			class_alias(\stdClass::class, 'OCA\\Deck\\Service\\CardService');
		}

		$this->cardService = new class {
			public ?object $card = null;
			public ?\Throwable $failure = null;
			public array $updates = [];

			public function find(int $id): object {
				if ($this->failure !== null) {
					throw $this->failure;
				}

				return $this->card;
			}

			public function update(mixed ...$arguments): object {
				$this->updates[] = $arguments;
				return $this->card;
			}
		};
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function backLink(): DeckCardBackLink {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\\Deck\\Service\\CardService')->willReturn($this->cardService);

		return new DeckCardBackLink(
			new DeckPlatform($this->createMock(IUserManager::class), $container),
			new LinkServiceRuntime($this->createMock(IAppManager::class), $this->createMock(IUserSession::class), $this->logger)
		);
	}

	private function card(string $description): object {
		return new class($description) {
			public function __construct(private string $description) {
			}

			public function getDescription(): string {
				return $this->description;
			}

			public function getTitle(): string {
				return 'Fix the lamp';
			}

			public function getStackId(): int {
				return 4;
			}

			public function getType(): string {
				return 'plain';
			}

			public function getOwner(): string {
				return 'alice';
			}

			public function getOrder(): int {
				return 7;
			}

			public function getDuedate(): DateTimeImmutable {
				return new DateTimeImmutable('2027-01-15T09:00:00+00:00');
			}

			public function getDeletedAt(): int {
				return 0;
			}

			public function getArchived(): bool {
				return false;
			}
		};
	}

	public function testANewCardGetsTheBackLinkAfterItsTextOrAlone(): void {
		$backLink = $this->backLink();

		$this->assertSame("Check the wiring\n\n".self::LINE, $backLink->appendTo('Check the wiring', self::UUID));
		$this->assertSame(self::LINE, $backLink->appendTo('', self::UUID));
	}

	public function testRemovingTheBackLinkKeepsTheRestOfTheText(): void {
		$backLink = $this->backLink();

		$this->assertSame('Check the wiring', $backLink->removeFrom("Check the wiring\n\n".self::LINE, self::UUID));
		$this->assertSame('', $backLink->removeFrom(self::LINE, self::UUID));
		$this->assertSame("Before\n\nAfter", $backLink->removeFrom("Before\n\n".self::LINE."\n\nAfter", self::UUID));
	}

	public function testAnotherObjectsBackLinkStays(): void {
		$other = '[Object: abc-1234](/apps/openregister/objects/abc-1234)';

		$this->assertSame("Text\n\n".$other, $this->backLink()->removeFrom("Text\n\n".$other, self::UUID));
	}

	public function testTheCardIsRewrittenWithoutTheBackLinkAndKeepsItsOtherFields(): void {
		$this->cardService->card = $this->card("Check the wiring\n\n".self::LINE);

		$this->assertTrue($this->backLink()->removeFromCard(12, self::UUID));
		$this->assertSame(
			[[12, 'Fix the lamp', 4, 'plain', 'alice', 'Check the wiring', 7, '2027-01-15T09:00:00+00:00', 0, false]],
			$this->cardService->updates
		);
	}

	public function testACardWithoutTheBackLinkIsNotUpdated(): void {
		$this->cardService->card = $this->card('Only my own notes');

		$this->assertFalse($this->backLink()->removeFromCard(12, self::UUID));
		$this->assertSame([], $this->cardService->updates);
	}

	public function testACardDeckCannotReadIsLoggedAndLeft(): void {
		$this->cardService->failure = new RuntimeException('card 12 not found');
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('card 12 not found'),
			['cardId' => 12, 'objectUuid' => self::UUID]
		);

		$this->assertFalse($this->backLink()->removeFromCard(12, self::UUID));
		$this->assertSame([], $this->cardService->updates);
	}

	public function testALinkWithoutACardIdTouchesNoCard(): void {
		$this->cardService->card = $this->card(self::LINE);

		$this->assertFalse($this->backLink()->removeFromCard(0, self::UUID));
		$this->assertSame([], $this->cardService->updates);
	}
}
