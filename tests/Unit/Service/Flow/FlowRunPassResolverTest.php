<?php

/**
 * Unit tests for FlowRunPassResolver: a queued flow run resolved to its flow and subject, or to the reason it fails.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use OCA\OpenRegister\Service\Flow\FlowRunPassResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Each branch of resolvedPass() and walksPayload().
 */
#[CoversClass(FlowRunPassResolver::class)]
#[UsesClass(FlowRun::class)]
#[UsesClass(FlowRunPass::class)]
#[UsesClass(ObjectRef::class)]
class FlowRunPassResolverTest extends TestCase {

	private const FLOW = ['id' => 'flow-1', 'nodes' => []];

	/**
	 * The locator the resolver reads flows and subjects from.
	 *
	 * @var FlowLocator&MockObject
	 */
	private FlowLocator&MockObject $locator;

	/**
	 * A fresh locator double per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->locator = $this->createMock(FlowLocator::class);
	}//end setUp()

	/**
	 * A flow no app provides fails the run, naming the flow, before any subject is read.
	 *
	 * @return void
	 */
	public function testAFlowNoAppProvidesFailsTheRun(): void {
		$this->locator->method('resolveFlow')->with('flow-1')->willReturn(null);
		$this->locator->expects(self::never())->method('resolveObject');

		$result = $this->resolver()->resolvedPass(run: $this->flowRun(subjectUuid: 'obj-1'));

		self::assertSame('No app provides flow "flow-1" (deleted, or its app removed?).', $result);
	}//end testAFlowNoAppProvidesFailsTheRun()

	/**
	 * A run without a subject gets an empty subject and no object lookup.
	 *
	 * @return void
	 */
	public function testARunWithoutASubjectGetsAnEmptySubject(): void {
		$this->locator->method('resolveFlow')->willReturn(self::FLOW);
		$this->locator->expects(self::never())->method('resolveObject');

		$pass = $this->resolver()->resolvedPass(run: $this->flowRun(subjectUuid: '  '));

		self::assertInstanceOf(FlowRunPass::class, $pass);
		self::assertSame(self::FLOW, $pass->flow);
		self::assertEquals(new stdClass(), $pass->subject);
	}//end testARunWithoutASubjectGetsAnEmptySubject()

	/**
	 * A run's subject is looked up by its register, schema and uuid, and carried in the pass.
	 *
	 * @return void
	 */
	public function testTheSubjectIsResolvedByItsReference(): void {
		$subject = (object) ['title' => 'Case'];
		$this->locator->method('resolveFlow')->willReturn(self::FLOW);
		$this->locator->expects(self::once())->method('resolveObject')
			->with(
				self::callback(
					static fn (ObjectRef $ref): bool => $ref->register === '4' && $ref->schema === '9' && $ref->id === 'obj-1'
				)
			)
			->willReturn($subject);

		$run  = $this->flowRun(subjectUuid: 'obj-1');
		$pass = $this->resolver()->resolvedPass(run: $run);

		self::assertInstanceOf(FlowRunPass::class, $pass);
		self::assertSame($run, $pass->run);
		self::assertSame($subject, $pass->subject);
	}//end testTheSubjectIsResolvedByItsReference()

	/**
	 * A subject that no longer exists fails the run, naming the uuid.
	 *
	 * @return void
	 */
	public function testAMissingSubjectFailsTheRun(): void {
		$this->locator->method('resolveFlow')->willReturn(self::FLOW);
		$this->locator->method('resolveObject')->willReturn(null);

		$result = $this->resolver()->resolvedPass(run: $this->flowRun(subjectUuid: 'obj-1', trigger: 'object.updated'));

		self::assertSame('Subject "obj-1" no longer exists.', $result);
	}//end testAMissingSubjectFailsTheRun()

	/**
	 * A deleted subject with a payload snapshot walks an empty subject instead of failing.
	 *
	 * @return void
	 */
	public function testADeletedSubjectWithASnapshotWalksThePayload(): void {
		$this->locator->method('resolveFlow')->willReturn(self::FLOW);
		$this->locator->method('resolveObject')->willReturn(null);

		$run  = $this->flowRun(subjectUuid: 'obj-1', trigger: 'object.deleted', context: ['payload' => ['title' => 'Gone']]);
		$pass = $this->resolver()->resolvedPass(run: $run);

		self::assertInstanceOf(FlowRunPass::class, $pass);
		self::assertEquals(new stdClass(), $pass->subject);
		self::assertTrue($this->resolver()->walksPayload(pass: $pass));
	}//end testADeletedSubjectWithASnapshotWalksThePayload()

	/**
	 * walksPayload(): always without a subject; with one, only for an empty subject of a deleted-object snapshot.
	 *
	 * @return void
	 */
	public function testWalksPayloadOnlyWithoutASubjectOrForAnEmptySnapshotSubject(): void {
		$resolver = $this->resolver();
		$deleted  = $this->flowRun(subjectUuid: 'obj-1', trigger: 'object.deleted', context: ['payload' => []]);

		self::assertTrue($resolver->walksPayload(pass: new FlowRunPass(run: $this->flowRun(subjectUuid: null), flow: self::FLOW, subject: (object) ['a' => 1])));
		self::assertFalse($resolver->walksPayload(pass: new FlowRunPass(run: $this->flowRun(subjectUuid: 'obj-1'), flow: self::FLOW, subject: new stdClass())));
		self::assertFalse($resolver->walksPayload(pass: new FlowRunPass(run: $deleted, flow: self::FLOW, subject: (object) ['title' => 'Still here'])));
		self::assertFalse($resolver->walksPayload(pass: new FlowRunPass(run: $deleted, flow: self::FLOW, subject: new \ArrayObject())));
		self::assertTrue($resolver->walksPayload(pass: new FlowRunPass(run: $deleted, flow: self::FLOW, subject: new stdClass())));
	}//end testWalksPayloadOnlyWithoutASubjectOrForAnEmptySnapshotSubject()

	/**
	 * The resolver under test.
	 *
	 * @return FlowRunPassResolver The resolver.
	 */
	private function resolver(): FlowRunPassResolver {
		return new FlowRunPassResolver(resolvers: $this->locator);
	}//end resolver()

	/**
	 * A queued run of flow-1 on register 4, schema 9.
	 *
	 * @param string|null              $subjectUuid The subject's uuid, if any.
	 * @param string                   $trigger     The event that started the run.
	 * @param array<string, mixed>|null $context    The run's context.
	 *
	 * @return FlowRun The run.
	 */
	private function flowRun(?string $subjectUuid, string $trigger='object.created', ?array $context=null): FlowRun {
		$run = new FlowRun();
		$run->setFlowId('flow-1');
		$run->setSubjectUuid($subjectUuid);
		$run->setSubjectRegister('4');
		$run->setSubjectSchema('9');
		$run->setTrigger($trigger);
		$run->setContext($context);
		return $run;
	}//end flowRun()

}//end class
