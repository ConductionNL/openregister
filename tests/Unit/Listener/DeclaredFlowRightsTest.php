<?php

/**
 * The node-rights check on a declared flow: the graph it reads, an unchanged graph passes unchecked, and a changed one goes to the rights guard when the container offers one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Listener\DeclaredFlowRights;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[CoversClass(\OCA\OpenRegister\Listener\DeclaredFlowRights::class)]
final class DeclaredFlowRightsTest extends TestCase {

	/**
	 * A flow with one node and one edge.
	 *
	 * @return Flow
	 */
	private function flow(): Flow {
		$flow = new Flow();
		$flow->setNodes([['id' => 'a', 'type' => 'openregister.http']]);
		$flow->setEdges([['from' => 'a', 'to' => 'b']]);

		return $flow;
	}//end flow()

	/**
	 * A container that answers the guard lookup with this value, or throws when it is an exception.
	 *
	 * @param mixed $answer The guard, another object, or an exception.
	 *
	 * @return ContainerInterface
	 */
	private function container(mixed $answer): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(FlowNodeRightsGuardInterface::class)->willReturnCallback(
			fn (): mixed => $answer instanceof \Throwable ? throw $answer : $answer
		);

		return $container;
	}//end container()

	/**
	 * The document is the flow's nodes and edges; no flow has none.
	 *
	 * @return void
	 */
	public function testDocumentOf(): void {
		$rights = new DeclaredFlowRights();

		$this->assertNull($rights->documentOf(flow: null));
		$this->assertSame(['nodes' => [['id' => 'a', 'type' => 'openregister.http']], 'edges' => [['from' => 'a', 'to' => 'b']]], $rights->documentOf(flow: $this->flow()));
	}//end testDocumentOf()

	/**
	 * An unchanged graph is not checked.
	 *
	 * @return void
	 */
	public function testUnchangedGraphIsNotChecked(): void {
		$guard = $this->createMock(FlowNodeRightsGuardInterface::class);
		$guard->expects($this->never())->method('assertCallerMayAuthor');
		$rights = new DeclaredFlowRights(container: $this->container(answer: $guard));

		$rights->assertMayAuthor(flow: $this->flow(), stored: ['nodes' => [['id' => 'a', 'type' => 'openregister.http']], 'edges' => [['from' => 'a', 'to' => 'b']]]);
	}//end testUnchangedGraphIsNotChecked()

	/**
	 * A new or changed graph is checked by the guard with the stored one, and the guard's refusal stands.
	 *
	 * @return void
	 */
	public function testChangedGraphGoesToTheGuard(): void {
		$document = ['nodes' => [['id' => 'a', 'type' => 'openregister.http']], 'edges' => [['from' => 'a', 'to' => 'b']]];
		$calls = [];
		$guard = $this->createMock(FlowNodeRightsGuardInterface::class);
		$guard->method('assertCallerMayAuthor')->willReturnCallback(
			function (array $document, ?array $stored) use (&$calls): void {
				$calls[] = [$document, $stored];
				if ($stored !== null) {
					throw new RuntimeException('not allowed: openregister.http');
				}
			}
		);
		$rights = new DeclaredFlowRights(container: $this->container(answer: $guard));

		$rights->assertMayAuthor(flow: $this->flow(), stored: null);
		try {
			$rights->assertMayAuthor(flow: $this->flow(), stored: ['nodes' => [], 'edges' => []]);
			$this->fail('The guard refusal was lost.');
		} catch (RuntimeException $e) {
			$this->assertSame('not allowed: openregister.http', $e->getMessage());
		}

		$this->assertSame([[$document, null], [$document, ['nodes' => [], 'edges' => []]]], $calls);
	}//end testChangedGraphGoesToTheGuard()

	/**
	 * Without a usable guard (no container, a failed lookup, or the wrong object) the command line passes.
	 *
	 * @return void
	 */
	public function testWithoutGuardTheCommandLinePasses(): void {
		$this->assertSame('cli', PHP_SAPI);

		foreach ([null, $this->container(answer: new RuntimeException('no service')), $this->container(answer: new \stdClass())] as $container) {
			(new DeclaredFlowRights(container: $container))->assertMayAuthor(flow: $this->flow(), stored: null);
		}

		$this->addToAssertionCount(3);
	}//end testWithoutGuardTheCommandLinePasses()
}//end class
