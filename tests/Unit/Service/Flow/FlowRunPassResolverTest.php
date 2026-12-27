<?php

/**
 * A run's pass resolves its flow and subject, or answers with the reason the run must fail.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use OCA\OpenRegister\Service\Flow\FlowRunPassResolver;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * @covers \OCA\OpenRegister\Service\Flow\FlowRunPassResolver
 * @uses   \OCA\OpenRegister\Service\Flow\FlowRunPass
 * @uses   \OCA\OpenRegister\Db\FlowRun
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class FlowRunPassResolverTest extends TestCase {

	private FlowLocator&MockObject $locator;

	protected function setUp(): void {
		parent::setUp();
		$this->locator = $this->createMock(FlowLocator::class);
	}

	private function resolver(): FlowRunPassResolver {
		return new FlowRunPassResolver($this->locator);
	}

	private static function flowRun(?string $subject, string $trigger = 'object.created', ?array $context = null): FlowRun {
		$run = new FlowRun();
		$run->setFlowId('flow-1');
		$run->setSubjectUuid($subject);
		$run->setSubjectRegister('reg-a');
		$run->setSubjectSchema('schema-b');
		$run->setTrigger($trigger);
		$run->setContext($context);

		return $run;
	}

	public function testAMissingFlowFailsTheRunWithAReason(): void {
		$this->locator->method('resolveFlow')->with('flow-1')->willReturn(null);
		$this->locator->expects($this->never())->method('resolveObject');

		$this->assertSame(
			'No app provides flow "flow-1" (deleted, or its app removed?).',
			$this->resolver()->resolvedPass(self::flowRun('obj-1'))
		);
	}

	public function testARunWithoutASubjectGetsAnEmptyOne(): void {
		$this->locator->method('resolveFlow')->willReturn(['nodes' => []]);
		$this->locator->expects($this->never())->method('resolveObject');

		$pass = $this->resolver()->resolvedPass(self::flowRun('  '));

		$this->assertInstanceOf(FlowRunPass::class, $pass);
		$this->assertSame(['nodes' => []], $pass->flow);
		$this->assertEquals(new stdClass(), $pass->subject);
	}

	public function testTheSubjectIsLookedUpByRegisterSchemaAndUuid(): void {
		$subject = new stdClass();
		$subject->title = 'Case';
		$this->locator->method('resolveFlow')->willReturn(['nodes' => []]);
		$this->locator->expects($this->once())->method('resolveObject')
			->with($this->callback(static fn (ObjectRef $ref): bool => $ref->register === 'reg-a' && $ref->schema === 'schema-b' && $ref->id === 'obj-1'))
			->willReturn($subject);

		$pass = $this->resolver()->resolvedPass(self::flowRun('obj-1'));

		$this->assertInstanceOf(FlowRunPass::class, $pass);
		$this->assertSame($subject, $pass->subject);
	}

	public function testASubjectThatNoLongerExistsFailsTheRun(): void {
		$this->locator->method('resolveFlow')->willReturn(['nodes' => []]);
		$this->locator->method('resolveObject')->willReturn(null);

		$this->assertSame('Subject "obj-1" no longer exists.', $this->resolver()->resolvedPass(self::flowRun('obj-1')));
	}

	public function testADeletedSubjectWithASnapshotGetsAnEmptyOneInsteadOfFailing(): void {
		$this->locator->method('resolveFlow')->willReturn(['nodes' => []]);
		$this->locator->method('resolveObject')->willReturn(null);

		$pass = $this->resolver()->resolvedPass(self::flowRun('obj-1', 'object.deleted', ['payload' => ['id' => 'obj-1']]));

		$this->assertInstanceOf(FlowRunPass::class, $pass);
		$this->assertEquals(new stdClass(), $pass->subject);
	}

	public function testARunWithNoSubjectWalksThePayload(): void {
		$pass = new FlowRunPass(run: self::flowRun(''), flow: [], subject: new stdClass());

		$this->assertTrue($this->resolver()->walksPayload($pass));
	}

	public function testARealSubjectDoesNotWalkThePayload(): void {
		$subject = new stdClass();
		$subject->title = 'Case';
		$pass = new FlowRunPass(run: self::flowRun('obj-1'), flow: [], subject: $subject);

		$this->assertFalse($this->resolver()->walksPayload($pass));
	}

	public function testADeletedSubjectSnapshotWithAnEmptySubjectWalksThePayload(): void {
		$run = self::flowRun('obj-1', 'object.deleted', ['payload' => []]);

		$this->assertTrue($this->resolver()->walksPayload(new FlowRunPass(run: $run, flow: [], subject: new stdClass())));
	}

	public function testAnEmptySubjectWithoutASnapshotDoesNotWalkThePayload(): void {
		$run = self::flowRun('obj-1', 'object.created', ['payload' => []]);

		$this->assertFalse($this->resolver()->walksPayload(new FlowRunPass(run: $run, flow: [], subject: new stdClass())));
	}
}
