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
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}

	private function backLink(): DeckCardBackLink {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with('OCA\\Deck\\Service\\CardService')->willReturn($this->cardService);

		return new DeckCardBackLink(
			deck: new DeckPlatform(userManager: $this->createMock(originalClassName: IUserManager::class), container: $container),
			runtime: new LinkServiceRuntime(
				appManager: $this->createMock(originalClassName: IAppManager::class),
				userSession: $this->createMock(originalClassName: IUserSession::class),
				logger: $this->logger
			)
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

		$this->assertSame(
			expected: "Check the wiring\n\n".self::LINE,
			actual: $backLink->appendTo(description: 'Check the wiring', objectUuid: self::UUID)
		);
		$this->assertSame(expected: self::LINE, actual: $backLink->appendTo(description: '', objectUuid: self::UUID));
	}

	public function testRemovingTheBackLinkKeepsTheRestOfTheText(): void {
		$backLink = $this->backLink();

		$this->assertSame(
			expected: 'Check the wiring',
			actual: $backLink->removeFrom(description: "Check the wiring\n\n".self::LINE, objectUuid: self::UUID)
		);
		$this->assertSame(expected: '', actual: $backLink->removeFrom(description: self::LINE, objectUuid: self::UUID));
		$this->assertSame(
			expected: "Before\n\nAfter",
			actual: $backLink->removeFrom(description: "Before\n\n".self::LINE."\n\nAfter", objectUuid: self::UUID)
		);
	}

	public function testAnotherObjectsBackLinkStays(): void {
		$other = '[Object: abc-1234](/apps/openregister/objects/abc-1234)';

		$this->assertSame(
			expected: "Text\n\n".$other,
			actual: $this->backLink()->removeFrom(description: "Text\n\n".$other, objectUuid: self::UUID)
		);
	}

	public function testTheCardIsRewrittenWithoutTheBackLinkAndKeepsItsOtherFields(): void {
		$this->cardService->card = $this->card(description: "Check the wiring\n\n".self::LINE);

		$this->assertTrue(condition: $this->backLink()->removeFromCard(cardId: 12, objectUuid: self::UUID));
		$this->assertSame(
			expected: [[12, 'Fix the lamp', 4, 'plain', 'alice', 'Check the wiring', 7, '2027-01-15T09:00:00+00:00', 0, false]],
			actual: $this->cardService->updates
		);
	}

	public function testACardWithoutTheBackLinkIsNotUpdated(): void {
		$this->cardService->card = $this->card(description: 'Only my own notes');

		$this->assertFalse(condition: $this->backLink()->removeFromCard(cardId: 12, objectUuid: self::UUID));
		$this->assertSame(expected: [], actual: $this->cardService->updates);
	}

	public function testACardDeckCannotReadIsLoggedAndLeft(): void {
		$this->cardService->failure = new RuntimeException(message: 'card 12 not found');
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'card 12 not found'),
			['cardId' => 12, 'objectUuid' => self::UUID]
		);

		$this->assertFalse(condition: $this->backLink()->removeFromCard(cardId: 12, objectUuid: self::UUID));
		$this->assertSame(expected: [], actual: $this->cardService->updates);
	}

	public function testALinkWithoutACardIdTouchesNoCard(): void {
		$this->cardService->card = $this->card(description: self::LINE);

		$this->assertFalse(condition: $this->backLink()->removeFromCard(cardId: 0, objectUuid: self::UUID));
		$this->assertSame(expected: [], actual: $this->cardService->updates);
	}
}
