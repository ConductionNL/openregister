<?php

/**
 * NoteObjectRoute resolves the object a notes route names, register first, and answers 404 when it does not resolve.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Notifications\Controller\Support\NoteObjectRoute;
use OCA\OpenRegister\Notifications\Controller\Support\NotePath;
use OCA\OpenRegister\Notifications\Controller\Support\NoteStep;
use OCA\OpenRegister\Notifications\Controller\Support\NotesControllerServices;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NoteObjectRoute::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(NotesControllerServices::class)]
#[UsesClass(NotePath::class)]
#[UsesClass(NoteStep::class)]
class NoteObjectRouteTest extends TestCase {

	/**
	 * The calls the object service saw, in order.
	 *
	 * @var array<int, string>
	 */
	private array $calls = [];

	private function route(?ObjectEntity $object, ?Exception $failOnObject = null): NoteObjectRoute {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		foreach (['setRegister', 'setSchema', 'setObject'] as $setter) {
			$objects->method($setter)->willReturnCallback(
				function (mixed $value) use ($setter, $objects): ObjectOperationsInterface {
					$this->calls[] = $setter . ':' . $value;

					return $objects;
				}
			);
		}

		$objects->method('getObject')->willReturnCallback(
			function () use ($object, $failOnObject): ?ObjectEntity {
				if ($failOnObject !== null) {
					throw $failOnObject;
				}

				return $object;
			}
		);

		return new NoteObjectRoute(
			new NotesControllerServices(
				$this->createMock(NoteServiceInterface::class),
				$objects,
				$this->createMock(TimelineVisibilityService::class),
				$this->createMock(TimelineWriteService::class)
			)
		);
	}

	private function step(?array &$seen = null): NoteStep {
		return new NoteStep(
			static function (ObjectEntity $object) use (&$seen): JSONResponse {
				$seen = ['uuid' => $object->getUuid()];

				return new JSONResponse(['ok' => true]);
			},
			static fn (Exception $e): JSONResponse => new JSONResponse(['failure' => $e->getMessage()], 422)
		);
	}

	public function testTheRegisterIsSetBeforeTheSchemaAndTheObjectThenTheActionRuns(): void {
		$object = new ObjectEntity();
		$object->setUuid('uuid-1');
		$seen = null;

		$response = $this->route(object: $object)->run(new NotePath('dossiq', 'case', 'uuid-1'), $this->step($seen));

		$this->assertSame(['setRegister:dossiq', 'setSchema:case', 'setObject:uuid-1'], $this->calls);
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['uuid' => 'uuid-1'], $seen);
	}

	public function testAnObjectThatDoesNotResolveAnswers404WithoutRunningTheAction(): void {
		$seen = null;

		$response = $this->route(object: null)->run(new NotePath('r', 's', 'missing'), $this->step($seen));

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
		$this->assertNull($seen);
	}

	public function testADoesNotExistFromTheLookupAnswersTheSame404(): void {
		$response = $this->route(object: null, failOnObject: new DoesNotExistException('gone'))->run(new NotePath('r', 's', 'x'), $this->step());

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}

	public function testAnyOtherFailureIsHandedToTheStepsOwnAnswer(): void {
		$response = $this->route(object: null, failOnObject: new Exception('db down'))->run(new NotePath('r', 's', 'x'), $this->step());

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['failure' => 'db down'], $response->getData());
	}

	public function testTheJournalOfAMissingObjectAnswers404AndOtherFailuresAnswer500(): void {
		$missing = $this->route(object: null)->journal(new NotePath('r', 's', 'x'), 'pdf');
		$broken = $this->route(object: null, failOnObject: new Exception('db down'))->journal(new NotePath('r', 's', 'x'), 'pdf');

		$this->assertSame(404, $missing->getStatus());
		$this->assertSame(500, $broken->getStatus());
		$this->assertSame(['error' => 'db down'], $broken->getData());
	}
}
