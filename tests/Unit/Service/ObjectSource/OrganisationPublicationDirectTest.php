<?php

/**
 * Direct unit tests for OrganisationPublication (REQ-ORP-108).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Event\OrganisationPublicationRequestedEvent;
use OCA\OpenRegister\Service\ObjectSource\OrganisationPublication;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * isPublished and publishedOrganisations called by name: the caller's own
 * organisations are left out, nothing to read skips the mapper, and a failing
 * listener or mapper publishes nothing.
 */
#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\OrganisationPublication::class)]
#[UsesClass(\OCA\OpenRegister\Event\OrganisationPublicationRequestedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
final class OrganisationPublicationDirectTest extends TestCase {

	/**
	 * The organisation mapper double.
	 *
	 * @var OrganisationMapperInterface&MockObject
	 */
	private $mapper;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * The candidates each dispatched question carried.
	 *
	 * @var array<int, array<int, string>|null>
	 */
	private array $asked = [];

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(OrganisationMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->asked  = [];
	}//end setUp()

	/**
	 * A publication whose listeners publish the given uuids.
	 *
	 * @param array<int, string> $publishes The uuids the listeners publish.
	 *
	 * @return OrganisationPublication
	 */
	private function publication(array $publishes): OrganisationPublication {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event) use ($publishes): void {
				self::assertInstanceOf(OrganisationPublicationRequestedEvent::class, $event);
				$this->asked[] = $event->getCandidates();
				foreach ($publishes as $uuid) {
					$event->publish($uuid);
				}
			}
		);

		return new OrganisationPublication(
			organisationMapper: $this->mapper,
			eventDispatcher: $dispatcher,
			logger: $this->logger
		);
	}//end publication()

	/**
	 * A publication whose dispatcher throws.
	 *
	 * @return OrganisationPublication
	 */
	private function failingPublication(): OrganisationPublication {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willThrowException(new RuntimeException('listener broke'));

		return new OrganisationPublication(
			organisationMapper: $this->mapper,
			eventDispatcher: $dispatcher,
			logger: $this->logger
		);
	}//end failingPublication()

	/**
	 * A real organisation with this uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return Organisation
	 */
	private function organisation(string $uuid): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		$organisation->setName('Org ' . $uuid);
		return $organisation;
	}//end organisation()

	/**
	 * IsPublished asks about the one uuid and answers true when it is published.
	 *
	 * @return void
	 */
	public function testIsPublishedAsksAboutTheOneUuid(): void {
		$publication = $this->publication(publishes: ['org-a']);

		self::assertTrue($publication->isPublished('org-a'));
		self::assertSame([['org-a']], $this->asked);
	}//end testIsPublishedAsksAboutTheOneUuid()

	/**
	 * IsPublished answers false for a uuid nobody published, and false when
	 * the question fails, logging the failure.
	 *
	 * @return void
	 */
	public function testIsPublishedFailsClosed(): void {
		self::assertFalse($this->publication(publishes: ['org-a'])->isPublished('org-b'));

		$this->logger->expects(self::once())->method('warning')
			->with(self::stringContains('publication question failed, nothing published: listener broke'));
		self::assertFalse($this->failingPublication()->isPublished('org-a'));
	}//end testIsPublishedFailsClosed()

	/**
	 * PublishedOrganisations asks for every published uuid, leaves out the
	 * caller's own and reads the rest in one mapper call, keyed from zero.
	 *
	 * @return void
	 */
	public function testPublishedOrganisationsLeavesOutTheCallersOwn(): void {
		$b = $this->organisation(uuid: 'org-b');
		$c = $this->organisation(uuid: 'org-c');
		$this->mapper->expects(self::once())->method('findMultipleByUuid')
			->with(['org-b', 'org-c'])
			->willReturn([5 => $b, 9 => $c]);

		$result = $this->publication(publishes: ['org-a', 'org-b', 'org-c'])
			->publishedOrganisations([$this->organisation(uuid: 'org-a')]);

		self::assertSame([$b, $c], $result);
		self::assertSame([null], $this->asked);
	}//end testPublishedOrganisationsLeavesOutTheCallersOwn()

	/**
	 * With nothing left to read the mapper is not asked.
	 *
	 * @return void
	 */
	public function testPublishedOrganisationsSkipsTheMapperWhenNothingIsLeft(): void {
		$this->mapper->expects(self::never())->method('findMultipleByUuid');

		self::assertSame([], $this->publication(publishes: ['org-a'])->publishedOrganisations([$this->organisation(uuid: 'org-a')]));
		self::assertSame([], $this->publication(publishes: [])->publishedOrganisations([]));
	}//end testPublishedOrganisationsSkipsTheMapperWhenNothingIsLeft()

	/**
	 * A mapper that cannot answer publishes nothing and logs why.
	 *
	 * @return void
	 */
	public function testPublishedOrganisationsFailsClosedOnAMapperError(): void {
		$this->mapper->method('findMultipleByUuid')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects(self::once())->method('warning')
			->with(self::stringContains('could not read published organisations: db down'));

		self::assertSame([], $this->publication(publishes: ['org-b'])->publishedOrganisations([]));
	}//end testPublishedOrganisationsFailsClosedOnAMapperError()

	/**
	 * A failing question publishes nothing and leaves the mapper alone.
	 *
	 * @return void
	 */
	public function testPublishedOrganisationsFailsClosedOnAFailingQuestion(): void {
		$this->mapper->expects(self::never())->method('findMultipleByUuid');

		self::assertSame([], $this->failingPublication()->publishedOrganisations([]));
	}//end testPublishedOrganisationsFailsClosedOnAFailingQuestion()
}//end class
