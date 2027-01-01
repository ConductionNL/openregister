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
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeMode
 * @uses   \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleDefinitionLookup
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeList
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeResolver
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeShape
 * @uses   \OCA\OpenRegister\Service\Lifecycle\TransitionInputs
 */
final class LifecycleEdgeModeTest extends TestCase {
	private function session(): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}

	public function testAnAnnotationWithoutEdgesPassesThrough(): void {
		$mode = new LifecycleEdgeMode(resolver: null, verdicts: null, userSession: $this->session(), inputs: new TransitionInputs());
		$annotation = ['field' => 'status', 'transitions' => ['close' => ['from' => 'open', 'to' => 'closed']]];

		self::assertSame($annotation, $mode->annotationFor(annotation: $annotation, object: new ObjectEntity()));
		self::assertNull($mode->annotationFor(annotation: null, object: new ObjectEntity()));
	}

	public function testWithoutAResolverEdgesOfferNoTransitions(): void {
		$mode = new LifecycleEdgeMode(resolver: null, verdicts: null, userSession: $this->session(), inputs: new TransitionInputs());

		$annotation = $mode->annotationFor(
			annotation: ['field' => 'status', 'edges' => ['schema' => 'edge'], 'transitions' => ['close' => []]],
			object: new ObjectEntity()
		);

		self::assertSame([], $annotation['transitions']);
		self::assertSame(['schema' => 'edge'], $annotation['edges']);
	}

	public function testWithoutEdgesOrVerdictsTheActionsAreUnmarked(): void {
		$available = [['action' => 'close', 'to' => 'closed']];
		$verdicts = $this->createMock(LifecycleEdgeVerdicts::class);
		$verdicts->expects($this->never())->method('mark');

		$withVerdicts = new LifecycleEdgeMode(resolver: null, verdicts: $verdicts, userSession: $this->session(), inputs: new TransitionInputs());
		self::assertSame($available, $withVerdicts->withVerdicts(annotation: ['transitions' => []], available: $available, object: []));

		$withoutVerdicts = new LifecycleEdgeMode(resolver: null, verdicts: null, userSession: $this->session(), inputs: new TransitionInputs());
		self::assertSame($available, $withoutVerdicts->withVerdicts(annotation: ['edges' => []], available: $available, object: []));
	}

	public function testTheVerdictsAreAskedForTheReaderWithEachEdgesDeclaredInputs(): void {
		$available = [['action' => 'close', 'to' => 'closed']];
		$marked = [['action' => 'close', 'to' => 'closed', 'blocked' => true]];
		$asked = null;
		$verdicts = $this->createMock(LifecycleEdgeVerdicts::class);
		$verdicts->expects($this->once())->method('mark')
			->willReturnCallback(static function (array $items, LifecycleEdgeQuestion $question) use (&$asked, $marked): array {
				$asked = $question;
				return $marked;
			});

		$mode = new LifecycleEdgeMode(resolver: null, verdicts: $verdicts, userSession: $this->session(), inputs: new TransitionInputs());
		$result = $mode->withVerdicts(
			annotation: ['edges' => ['schema' => 'edge'], 'transitions' => ['close' => ['inputs' => [['field' => 'reason', 'required' => true], ['field' => 'note']]]]],
			available: $available,
			object: ['status' => 'open']
		);

		self::assertSame($marked, $result);
		self::assertSame('anna', $asked->userId);
		self::assertSame(['status' => 'open'], $asked->object);
		self::assertSame(['reason', 'note'], $asked->forAction(action: 'close')->declaredInputs());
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

		$store = $this->createMock(ObjectOperationsInterface::class);
		$store->method('findAll')->willReturn([$template]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($store);
		$resolver = new LifecycleEdgeResolver(container: $container, logger: $this->createMock(LoggerInterface::class));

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

		self::assertSame(['start'], array_keys($annotation['transitions']));
		self::assertSame('status', $annotation['field']);
	}//end testWithAResolverTheDefinitionsEdgesAreTheTransitions()
}
