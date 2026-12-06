<?php

/**
 * Direct tests for OrganisationPublication::publishedOrganisations and isPublished.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/organisation-public-read/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Event\OrganisationPublicationRequestedEvent;
use OCA\OpenRegister\Service\ObjectSource\OrganisationPublication;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\ObjectSource\OrganisationPublication
 * @uses   \OCA\OpenRegister\Event\OrganisationPublicationRequestedEvent
 * @uses   \OCA\OpenRegister\Db\Organisation
 */
final class OrganisationPublicationDirectTest extends TestCase {

	/**
	 * A listing asks for everything published, drops the caller's own and reads the rest by uuid.
	 *
	 * @return void
	 */
	public function testAListingReadsThePublishedOnesTheCallerDoesNotAlreadyHave(): void {
		$asked  = [];
		$mapper = $this->createMock(OrganisationMapperInterface::class);
		$mapper->expects($this->once())->method('findMultipleByUuid')->with(['pub-b'])->willReturn([5 => $this->organisation('pub-b')]);

		$publication = new OrganisationPublication(
			organisationMapper: $mapper,
			eventDispatcher: $this->publishing(['own-a', 'pub-b'], $asked),
			logger: $this->createMock(LoggerInterface::class)
		);

		$result = $publication->publishedOrganisations(own: [$this->organisation('own-a')]);

		$this->assertSame([null], $asked, 'a listing asks with no candidates');
		$this->assertSame([0], array_keys($result), 'the rows come back as a list');
		$this->assertSame('pub-b', $result[0]->getUuid());
	}//end testAListingReadsThePublishedOnesTheCallerDoesNotAlreadyHave()

	/**
	 * Nothing published beyond the caller's own reads nothing.
	 *
	 * @return void
	 */
	public function testNothingNewPublishedReadsNothing(): void {
		$asked  = [];
		$mapper = $this->createMock(OrganisationMapperInterface::class);
		$mapper->expects($this->never())->method('findMultipleByUuid');

		$publication = new OrganisationPublication(
			organisationMapper: $mapper,
			eventDispatcher: $this->publishing(['own-a'], $asked),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame([], $publication->publishedOrganisations(own: [$this->organisation('own-a')]));
	}//end testNothingNewPublishedReadsNothing()

	/**
	 * A mapper that cannot read the published rows publishes nothing and says so.
	 *
	 * @return void
	 */
	public function testAFailingReadPublishesNothing(): void {
		$asked  = [];
		$mapper = $this->createMock(OrganisationMapperInterface::class);
		$mapper->method('findMultipleByUuid')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('could not read published organisations: db down'));

		$publication = new OrganisationPublication(organisationMapper: $mapper, eventDispatcher: $this->publishing(['pub-b'], $asked), logger: $logger);

		$this->assertSame([], $publication->publishedOrganisations(own: []));
	}//end testAFailingReadPublishesNothing()

	/**
	 * A listener that throws publishes nothing, so no row is read.
	 *
	 * @return void
	 */
	public function testAFailingListenerPublishesNothing(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willThrowException(new RuntimeException('listener broke'));
		$mapper = $this->createMock(OrganisationMapperInterface::class);
		$mapper->expects($this->never())->method('findMultipleByUuid');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('nothing published: listener broke'));

		$publication = new OrganisationPublication(organisationMapper: $mapper, eventDispatcher: $dispatcher, logger: $logger);

		$this->assertSame([], $publication->publishedOrganisations(own: []));
	}//end testAFailingListenerPublishesNothing()

	/**
	 * A detail question asks about that one uuid only.
	 *
	 * @return void
	 */
	public function testADetailQuestionNamesTheOneCandidate(): void {
		$asked       = [];
		$publication = new OrganisationPublication(
			organisationMapper: $this->createMock(OrganisationMapperInterface::class),
			eventDispatcher: $this->publishing(['pub-b', 'other'], $asked),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertTrue($publication->isPublished('pub-b'));
		$this->assertFalse($publication->isPublished('hidden'));
		$this->assertSame([['pub-b'], ['hidden']], $asked);
	}//end testADetailQuestionNamesTheOneCandidate()

	/**
	 * A dispatcher whose listener publishes the given uuids and records each question's candidates.
	 *
	 * @param array<int, string>                    $uuids The uuids the listener publishes.
	 * @param array<int, array<int, string>|null> $asked The candidates of every question asked.
	 *
	 * @return IEventDispatcher
	 */
	private function publishing(array $uuids, array &$asked): IEventDispatcher {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (OrganisationPublicationRequestedEvent $event) use ($uuids, &$asked): void {
				$asked[] = $event->getCandidates();
				foreach ($uuids as $uuid) {
					$event->publish($uuid);
				}
			}
		);
		return $dispatcher;
	}//end publishing()

	/**
	 * An organisation with the given uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return Organisation
	 */
	private function organisation(string $uuid): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		return $organisation;
	}//end organisation()
}//end class
