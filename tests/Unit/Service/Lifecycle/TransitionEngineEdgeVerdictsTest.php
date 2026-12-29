<?php

/**
 * A lifecycle with an edges block lists its moves through the edge verdicts, with each move's declared input fields.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionProviderRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeQuestion;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeVerdicts;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionDispatch;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\Lifecycle\TransitionPlatform;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubjects;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class TransitionEngineEdgeVerdictsTest extends TestCase {

	private const CASE = '00000000-0000-0000-0000-0000000000bb';

	private function engine(array $annotation, ?LifecycleEdgeVerdicts $verdicts): TransitionEngine {

		$case = new ObjectEntity();
		$case->setUuid(self::CASE);
		$case->setSchema('case');
		$case->setRegister('1');
		$case->setObject(['status' => 'open']);

		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn($case);
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-lifecycle' => $annotation]);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);

		$permission = $this->createMock(PermissionHandler::class);
		$permission->method('hasPermission')->willReturn(true);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnArgument(2);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new TransitionEngine(new \OCA\OpenRegister\Service\Lifecycle\TransitionEngineServices(
			new TransitionSubjects(
				$objects,
				new SchemaCatalog($this->createMock(RegisterMapper::class), $schemas, $this->createMock(MagicMapperInterface::class))
			),
			new TransitionDispatch(
				$this->createMock(IEventDispatcher::class),
				new LifecycleWriteBoundary(new LifecycleActionContext()),
				$this->createMock(LifecycleActionProviderRegistry::class),
				new \OCA\OpenRegister\Service\Lifecycle\LifecycleEdges(null, $verdicts)
			),
			new TransitionPlatform($session, $appConfig, $this->createMock(LoggerInterface::class)),
			$permission
		));
	}//end engine()

	private static function transitions(): array {
		return [
			'close' => [
				'from' => ['open'],
				'to' => 'closed',
				'requires' => 'close-cases',
				'description' => 'Sluit de zaak af',
				'label' => ' Afsluiten ',
				'inputs' => [['field' => 'result', 'required' => true], ['field' => 'note'], ['required' => true], 'loose'],
			],
			'pause' => ['from' => ['open'], 'to' => 'paused'],
			'reopen' => ['from' => ['closed'], 'to' => 'open'],
			'broken' => 'not a transition',
		];
	}//end transitions()

	private static function annotation(bool $edges): array {
		$annotation = ['field' => 'status', 'transitions' => self::transitions()];
		if ($edges === true) {
			// An edges block that names no edge keeps the static map (the resolver is not asked), so the
			// listing below is the static one, passed through the verdicts as any edges-mode listing is.
			$annotation['edges'] = [];
		}

		return $annotation;
	}//end annotation()

	public function testEdgesModeListsTheMovesThroughTheVerdictsWithTheirDeclaredInputs(): void {
		$verdicts = $this->createMock(LifecycleEdgeVerdicts::class);
		$verdicts->expects($this->once())->method('mark')->willReturnCallback(
			static function (array $available, LifecycleEdgeQuestion $question): array {
				self::assertSame('open', $question->object['status']);
				self::assertSame('behandelaar', $question->userId);
				self::assertSame(['result', 'note'], $question->forAction(action: 'close')->declaredInputs());
				foreach (['pause', 'reopen', 'broken'] as $action) {
					self::assertSame([], $question->forAction(action: $action)->declaredInputs());
				}
				$available[0]['blocked'] = true;

				return $available;
			}
		);

		$actions = $this->engine(self::annotation(edges: true), $verdicts)->availableActions(self::CASE);

		self::assertSame(['close', 'pause'], array_column($actions, 'action'));
		self::assertTrue($actions[0]['blocked']);
		self::assertSame('close-cases', $actions[0]['requires']);
		self::assertSame('Sluit de zaak af', $actions[0]['description']);
		self::assertSame('Afsluiten', $actions[0]['label']);
		self::assertNull($actions[1]['requires']);
		self::assertNull($actions[1]['description']);
		self::assertArrayNotHasKey('label', $actions[1]);
	}//end testEdgesModeListsTheMovesThroughTheVerdictsWithTheirDeclaredInputs()

	public function testWithoutEdgesTheVerdictsAreNotAsked(): void {
		$verdicts = $this->createMock(LifecycleEdgeVerdicts::class);
		$verdicts->expects($this->never())->method('mark');

		$actions = $this->engine(self::annotation(edges: false), $verdicts)->availableActions(self::CASE);

		self::assertSame(['close', 'pause'], array_column($actions, 'action'));
	}//end testWithoutEdgesTheVerdictsAreNotAsked()

	public function testEdgesWithoutAVerdictServiceListTheMovesAsDeclared(): void {
		$actions = $this->engine(self::annotation(edges: true), null)->availableActions(self::CASE);

		self::assertSame(['close', 'pause'], array_column($actions, 'action'));
		self::assertArrayNotHasKey('blocked', $actions[0]);
	}//end testEdgesWithoutAVerdictServiceListTheMovesAsDeclared()
}//end class
