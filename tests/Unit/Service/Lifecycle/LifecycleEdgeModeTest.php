<?php

/**
 * Tests for LifecycleEdgeMode: an edges-mode annotation and the verdicts on
 * its moves.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeMode;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeQuestion;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeResolver;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeVerdicts;
use OCA\OpenRegister\Service\Lifecycle\TransitionInputs;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[\PHPUnit\Framework\Attributes\CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeMode::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleDefinitionLookup::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeList::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeShape::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionInputs::class)]
final class LifecycleEdgeModeTest extends TestCase {
	private function session(): IUserSession {
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}

	public function testAnAnnotationWithoutEdgesPassesThrough(): void {
		$mode = new LifecycleEdgeMode(resolver: null, verdicts: null, userSession: $this->session(), inputs: new TransitionInputs());
		$annotation = ['field' => 'status', 'transitions' => ['close' => ['from' => 'open', 'to' => 'closed']]];

		self::assertSame(expected: $annotation, actual: $mode->annotationFor(annotation: $annotation, object: new ObjectEntity()));
		self::assertNull(actual: $mode->annotationFor(annotation: null, object: new ObjectEntity()));
	}

	public function testWithoutAResolverEdgesOfferNoTransitions(): void {
		$mode = new LifecycleEdgeMode(resolver: null, verdicts: null, userSession: $this->session(), inputs: new TransitionInputs());

		$annotation = $mode->annotationFor(
			annotation: ['field' => 'status', 'edges' => ['schema' => 'edge'], 'transitions' => ['close' => []]],
			object: new ObjectEntity()
		);

		self::assertSame(expected: [], actual: $annotation['transitions']);
		self::assertSame(expected: ['schema' => 'edge'], actual: $annotation['edges']);
	}

	public function testWithoutEdgesOrVerdictsTheActionsAreUnmarked(): void {
		$available = [['action' => 'close', 'to' => 'closed']];
		$verdicts = $this->createMock(type: LifecycleEdgeVerdicts::class);
		$verdicts->expects($this->never())->method('mark');

		$withVerdicts = new LifecycleEdgeMode(resolver: null, verdicts: $verdicts, userSession: $this->session(), inputs: new TransitionInputs());
		self::assertSame(expected: $available, actual: $withVerdicts->withVerdicts(annotation: ['transitions' => []], listing: ['available' => $available, 'object' => []]));

		$withoutVerdicts = new LifecycleEdgeMode(resolver: null, verdicts: null, userSession: $this->session(), inputs: new TransitionInputs());
		self::assertSame(expected: $available, actual: $withoutVerdicts->withVerdicts(annotation: ['edges' => []], listing: ['available' => $available, 'object' => []]));
	}

	public function testTheVerdictsAreAskedForTheReaderWithEachEdgesDeclaredInputs(): void {
		$available = [['action' => 'close', 'to' => 'closed']];
		$marked = [['action' => 'close', 'to' => 'closed', 'blocked' => true]];
		$asked = null;
		$verdicts = $this->createMock(type: LifecycleEdgeVerdicts::class);
		$verdicts->expects($this->once())->method('mark')
			->willReturnCallback(static function (array $items, LifecycleEdgeQuestion $question) use (&$asked, $marked): array {
				$asked = $question;
				return $marked;
			});

		$mode = new LifecycleEdgeMode(resolver: null, verdicts: $verdicts, userSession: $this->session(), inputs: new TransitionInputs());
		$result = $mode->withVerdicts(
			annotation: ['edges' => ['schema' => 'edge'], 'transitions' => ['close' => ['inputs' => [['field' => 'reason', 'required' => true], ['field' => 'note']]]]],
			listing: ['available' => $available, 'object' => ['status' => 'open']]
		);

		self::assertSame(expected: $marked, actual: $result);
		self::assertSame(expected: 'anna', actual: $asked->userId);
		self::assertSame(expected: ['status' => 'open'], actual: $asked->object);
		self::assertSame(expected: ['reason', 'note'], actual: $asked->forAction(action: 'close')->declaredInputs());
	}

	/**
	 * With a resolver, the edges of the object's one definition replace the annotation's transitions.
	 *
	 * @return void
	 */
	public function testWithAResolverTheDefinitionsEdgesAreTheTransitions(): void {
		$template = new ObjectEntity();
		$template->setUuid('tpl-1');
		$template->setRegister('5');
		$template->setObject(['caseType' => 'ct-1', 'transitions' => json_encode([['id' => 'start', 'fromStatus' => 'a', 'toStatus' => 'b']])]);

		$store = $this->createMock(type: ObjectOperationsInterface::class);
		$store->method('findAll')->willReturn([$template]);
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($store);
		$resolver = new LifecycleEdgeResolver(container: $container, logger: $this->createMock(type: LoggerInterface::class));

		$case = new ObjectEntity();
		$case->setRegister('5');
		$case->setObject(['caseType' => 'ct-1', 'status' => 'a']);
		$edges = [
			'schema' => 'workflowTemplate',
			'match' => ['caseType' => 'caseType'],
			'list' => 'transitions',
			'keys' => ['from' => 'fromStatus', 'to' => 'toStatus'],
		];

		$mode = new LifecycleEdgeMode(resolver: $resolver, verdicts: null, userSession: $this->session(), inputs: new TransitionInputs());
		$annotation = $mode->annotationFor(annotation: ['field' => 'status', 'edges' => $edges, 'transitions' => ['close' => []]], object: $case);

		self::assertSame(expected: ['start'], actual: array_keys(array: $annotation['transitions']));
		self::assertSame(expected: 'status', actual: $annotation['field']);
	}//end testWithAResolverTheDefinitionsEdgesAreTheTransitions()
}
