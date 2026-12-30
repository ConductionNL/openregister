<?php

/**
 * RelationsController: a missing optional service, a calendar failure for a
 * relation type other than tasks, and a timeline entry that carries no results.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\RelationsController;
use OCA\OpenRegister\Controller\Support\RelationTimeline;
use OCA\OpenRegister\Controller\Support\RelationTypeLookup;
use OCA\OpenRegister\Exception\NoVtodoCalendarException;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarTasksInterface;
use OCA\OpenRegister\Notifications\Service\EmailService;
use OCA\OpenRegister\Service\ContactService;
use OCA\OpenRegister\Service\DeckCardService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\RelationsControllerFactory;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Controller\RelationsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RelationsCollaboration::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RelationsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RelationsObjectLookup::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RelationsPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RelationsRecords::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RelationTypeLookup::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NoVtodoCalendarException::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RelationTimeline::class)]
class RelationsControllerPrivatePathsTest extends TestCase {

	/**
	 * A controller on the given container and logger.
	 *
	 * @param ContainerInterface $container The container.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @return RelationsController
	 */
	private function controller(ContainerInterface $container, LoggerInterface $logger): RelationsController {
		return RelationsControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$this->createMock(ObjectService::class),
			$this->createMock(NoteService::class),
			$this->createMock(ObjectCalendarTasksInterface::class),
			$this->createMock(EmailService::class),
			$this->createMock(ObjectCalendarEventsInterface::class),
			$this->createMock(ContactService::class),
			$this->createMock(DeckCardService::class),
			$logger,
			$container
		);
	}//end controller()

	/**
	 * An optional service the container cannot build is absent, not an error.
	 *
	 * @return void
	 */
	public function testAnUnbuildableLeafServiceIsAbsent(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with('Some\\Leaf')->willThrowException(new RuntimeException('not installed'));

		$service = (new ReflectionMethod(RelationsController::class, 'leafService'))
			->invoke($this->controller(container: $container, logger: $this->createMock(LoggerInterface::class)), 'Some\\Leaf');

		$this->assertNull($service);
	}//end testAnUnbuildableLeafServiceIsAbsent()

	/**
	 * Without a VTODO calendar the tasks relation is empty, any other relation is a logged failure.
	 *
	 * @return void
	 */
	public function testAMissingTaskCalendarIsEmptyOnlyForTasks(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('lookup failed'),
			$this->callback(static fn (array $context): bool => $context['type'] === 'events' && $context['uuid'] === 'obj-1')
		);
		$controller = $this->controller(container: $this->createMock(ContainerInterface::class), logger: $logger);
		$outcome = new ReflectionMethod(RelationsController::class, 'noVtodoOutcome');
		$failure = new NoVtodoCalendarException('alice');

		$tasks = $outcome->invoke($controller, new RelationTypeLookup(key: 'tasks', objectUuid: 'obj-1'), $failure);
		$this->assertSame(['relation' => ['results' => [], 'total' => 0]], $tasks);
		$this->assertSame(
			['error' => ['message' => $failure->getMessage(), 'exception' => NoVtodoCalendarException::class]],
			$outcome->invoke($controller, new RelationTypeLookup(key: 'events', objectUuid: 'obj-1'), $failure)
		);
	}//end testAMissingTaskCalendarIsEmptyOnlyForTasks()

	/**
	 * A relation type without results adds nothing to the timeline.
	 *
	 * @return void
	 */
	public function testATypeWithoutResultsAddsNothingToTheTimeline(): void {
		$timeline = (new RelationTimeline())->build(
			['notes' => ['error' => 'down'], 'emails' => ['results' => [['id' => 1, 'date' => '2026-01-02']]]]
		);

		$this->assertCount(1, $timeline);
		$this->assertSame(1, $timeline[0]['id']);
	}//end testATypeWithoutResultsAddsNothingToTheTimeline()
}//end class
