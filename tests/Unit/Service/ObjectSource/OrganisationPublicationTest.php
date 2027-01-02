<?php

/**
 * Unit tests for OrganisationPublication: published organisations, failing closed to none.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/organisation-projection/spec.md#requirement-an-organisation-an-app-has-published-is-readable-by-anyone-req-orp-108
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Event\OrganisationPublicationRequestedEvent;
use OCA\OpenRegister\Service\ObjectSource\OrganisationPublication;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * What an app publishes is readable by anyone; a failed question publishes nothing.
 */
#[CoversClass(OrganisationPublication::class)]
#[UsesClass(OrganisationPublicationRequestedEvent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
final class OrganisationPublicationTest extends TestCase {
	private OrganisationMapperInterface&MockObject $mapper;
	private IEventDispatcher&MockObject $dispatcher;
	private LoggerInterface&MockObject $logger;
	private OrganisationPublication $publication;

	protected function setUp(): void {
		$this->mapper      = $this->createMock(OrganisationMapperInterface::class);
		$this->dispatcher  = $this->createMock(IEventDispatcher::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
		$this->publication = new OrganisationPublication(
			organisationMapper: $this->mapper,
			eventDispatcher: $this->dispatcher,
			logger: $this->logger
		);
	}

	/**
	 * Make the listeners publish the given uuids (each the event accepts).
	 *
	 * @param array<int, string> $uuids The uuids a listener publishes.
	 */
	private function listenersPublish(array $uuids): void {
		$this->dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (OrganisationPublicationRequestedEvent $event) use ($uuids): void {
				foreach ($uuids as $uuid) {
					$event->publish($uuid);
				}
			}
		);
	}

	private function organisation(string $uuid): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		return $organisation;
	}

	public function testAPublishedOrganisationIsPublished(): void {
		$this->listenersPublish(['org-1']);

		self::assertTrue($this->publication->isPublished('org-1'));
	}

	public function testAnOrganisationNoListenerPublishedIsNot(): void {
		$this->listenersPublish([]);

		self::assertFalse($this->publication->isPublished('org-1'));
	}

	public function testAListenerThatThrowsPublishesNothingAndIsLogged(): void {
		$this->dispatcher->method('dispatchTyped')->willThrowException(new RuntimeException('listener broke'));
		$this->logger->expects(self::once())->method('warning')->with(self::stringContains('listener broke'));

		self::assertFalse($this->publication->isPublished('org-1'));
	}

	public function testNothingPublishedListsNothingAndReadsNothing(): void {
		$this->listenersPublish([]);
		$this->mapper->expects(self::never())->method('findMultipleByUuid');

		self::assertSame([], $this->publication->publishedOrganisations([]));
	}

	public function testPublishedOrganisationsTheCallerAlreadySeesAreLeftOut(): void {
		$this->listenersPublish(['own-1', 'pub-1', 'pub-2']);
		$published = [$this->organisation('pub-1'), $this->organisation('pub-2')];
		$this->mapper->expects(self::once())->method('findMultipleByUuid')
			->with(['pub-1', 'pub-2'])
			->willReturn($published);

		$result = $this->publication->publishedOrganisations([$this->organisation('own-1')]);

		self::assertSame($published, $result);
	}

	public function testEverythingPublishedAlreadySeenReadsNothing(): void {
		$this->listenersPublish(['own-1']);
		$this->mapper->expects(self::never())->method('findMultipleByUuid');

		self::assertSame([], $this->publication->publishedOrganisations([$this->organisation('own-1')]));
	}

	public function testAMapperThatCannotAnswerPublishesNothingAndIsLogged(): void {
		$this->listenersPublish(['pub-1']);
		$this->mapper->method('findMultipleByUuid')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects(self::once())->method('warning')->with(self::stringContains('db down'));

		self::assertSame([], $this->publication->publishedOrganisations([]));
	}

	public function testTheResultIsReindexedFromZero(): void {
		$this->listenersPublish(['pub-1']);
		$organisation = $this->organisation('pub-1');
		$this->mapper->method('findMultipleByUuid')->willReturn([7 => $organisation]);

		self::assertSame([0 => $organisation], $this->publication->publishedOrganisations([]));
	}
}
