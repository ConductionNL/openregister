<?php

/**
 * Unit tests for DeckCardFieldReader, which reads a Deck card's due date, labels and assignees defensively.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Service\DeckCardFieldReader;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCP\App\IAppManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A readable card gives its fields mapped; a card whose getter is missing or fails gives null or an empty list, logged at debug.
 */
#[CoversClass(\OCA\OpenRegister\Service\DeckCardFieldReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkServiceRuntime::class)]
final class DeckCardFieldReaderTest extends TestCase {

	/**
	 * A card's due date is given as ATOM, and its labels and assignees through the caller's mappers.
	 *
	 * @return void
	 */
	public function testAReadableCardGivesItsFields(): void {
		$card = new class {
			/**
			 * The due date.
			 *
			 * @return DateTimeImmutable
			 */
			public function getDuedate(): DateTimeImmutable {
				return new DateTimeImmutable('2026-03-04T05:06:07+01:00');
			}

			/**
			 * The labels.
			 *
			 * @return array
			 */
			public function getLabels(): array {
				return [['title' => 'urgent'], ['title' => 'bug']];
			}

			/**
			 * The assignees.
			 *
			 * @return array
			 */
			public function getAssignedUsers(): array {
				return ['alice'];
			}
		};
		$reader = $this->reader(debugCalls: 0);

		$this->assertSame(expected: '2026-03-04T05:06:07+01:00', actual: $reader->extractDueDate(card: $card));
		$labels    = $reader->extractLabels(card: $card, mapLabel: static fn (array $label): string => $label['title']);
		$assignees = $reader->extractAssignees(card: $card, mapAssignee: static fn (string $uid): string => 'user:'.$uid);
		$this->assertSame(expected: ['urgent', 'bug'], actual: $labels);
		$this->assertSame(expected: ['user:alice'], actual: $assignees);
	}//end testAReadableCardGivesItsFields()

	/**
	 * A card without a due date, or with fields that are not lists, gives null and empty lists without logging.
	 *
	 * @return void
	 */
	public function testACardWithoutValuesGivesNothing(): void {
		$card = new class {
			/**
			 * The due date.
			 *
			 * @return ?string
			 */
			public function getDuedate(): ?string {
				return null;
			}

			/**
			 * The labels.
			 *
			 * @return ?array
			 */
			public function getLabels(): ?array {
				return null;
			}

			/**
			 * The assignees.
			 *
			 * @return string
			 */
			public function getAssignedUsers(): string {
				return 'alice';
			}
		};
		$reader = $this->reader(debugCalls: 0);

		$this->assertNull(actual: $reader->extractDueDate(card: $card));
		$this->assertSame(expected: [], actual: $reader->extractLabels(card: $card, mapLabel: static fn ($label) => $label));
		$this->assertSame(expected: [], actual: $reader->extractAssignees(card: $card, mapAssignee: static fn ($user) => $user));
	}//end testACardWithoutValuesGivesNothing()

	/**
	 * A card whose getters are missing or throw gives nothing, and each failure is logged at debug.
	 *
	 * @return void
	 */
	public function testACardThatCannotBeReadIsLoggedNotFatal(): void {
		$card = new class {
			/**
			 * The labels.
			 *
			 * @return array
			 */
			public function getLabels(): array {
				throw new RuntimeException('labels gone');
			}
		};
		$reader = $this->reader(debugCalls: 3);

		$this->assertNull(actual: $reader->extractDueDate(card: $card));
		$this->assertSame(expected: [], actual: $reader->extractLabels(card: $card, mapLabel: static fn ($label) => $label));
		$this->assertSame(expected: [], actual: $reader->extractAssignees(card: $card, mapAssignee: static fn ($user) => $user));
	}//end testACardThatCannotBeReadIsLoggedNotFatal()

	/**
	 * A reader whose logger expects the given number of debug lines.
	 *
	 * @param int $debugCalls The debug lines expected.
	 *
	 * @return DeckCardFieldReader
	 */
	private function reader(int $debugCalls): DeckCardFieldReader {
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->exactly(count: $debugCalls))->method('debug');
		$runtime = new LinkServiceRuntime(
			appManager: $this->createMock(type: IAppManager::class),
			userSession: $this->createMock(type: IUserSession::class),
			logger: $logger
		);

		return new DeckCardFieldReader(runtime: $runtime);
	}//end reader()
}//end class
