<?php

/**
 * Rights revoked while a run is suspended take effect when it resumes.
 *
 * A suspended run resumes by dispatching its next step through the same
 * RegistryStepDispatcher. These tests drive that dispatcher twice for one run
 * (before the suspension and after the resume) over a REAL FlowRunAsScope, and
 * change the acting user's rights in between. The object service double
 * answers a write with the rights its current subject holds AT THAT MOMENT,
 * the way the permission gate reads the session subject that runAs() set.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunAsScope;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\RegistryStepDispatcher;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The live rights of each user on the schema, and the subject runAs() set.
 */
class ResumeRightsGate {

	/**
	 * Whether each uid may write to the schema now.
	 *
	 * @var array<string, bool>
	 */
	public array $mayWrite = [];

	/**
	 * The uid the object service currently acts as, or null outside runAs().
	 *
	 * @var string|null
	 */
	public ?string $subject = null;

	/**
	 * Write one object, as the permission gate would: with the subject's rights now.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the current subject may not write.
	 */
	public function write(): void {
		if ($this->subject === null || ($this->mayWrite[$this->subject] ?? false) === false) {
			throw new RuntimeException('Permission denied: ' . (string)$this->subject . ' may not write to this schema');
		}
	}//end write()
}//end class

/**
 * A contributed write node (any class outside OCA\OpenRegister\, so the dispatcher scopes it) that writes one object per call.
 */
class ResumeRightsWriteNode implements IFlowNode {

	/**
	 * How many writes went through.
	 *
	 * @var integer
	 */
	public int $written = 0;

	public function __construct(
		private readonly ResumeRightsGate $gate,
	) {
	}//end __construct()

	public function getId(): string {
		return 'leaf.write';
	}//end getId()

	public function getDisplayName(): string {
		return 'Write';
	}//end getDisplayName()

	public function getDescription(): string {
		return 'Writes one object.';
	}//end getDescription()

	public function getIcon(): string {
		return 'icon-edit';
	}//end getIcon()

	public function isAvailableForScope(int $scope): bool {
		return true;
	}//end isAvailableForScope()

	public function validateConfig(array $config): void {
	}//end validateConfig()

	public function execute(FlowNodeCall $call): array {
		$this->gate->write();
		$this->written++;

		return $call->items;
	}//end execute()
}//end class

class FlowRunAsResumeRightsTest extends TestCase {

	/**
	 * The live rights and the current subject.
	 *
	 * @var ResumeRightsGate
	 */
	private ResumeRightsGate $gate;

	/**
	 * The write node the run's steps dispatch to.
	 *
	 * @var ResumeRightsWriteNode
	 */
	private ResumeRightsWriteNode $node;

	/**
	 * The dispatcher, over a real acting-identity scope.
	 *
	 * @var RegistryStepDispatcher
	 */
	private RegistryStepDispatcher $dispatcher;

	/**
	 * How often the acting identity was looked up.
	 *
	 * @var integer
	 */
	private int $lookups = 0;

	protected function setUp(): void {
		parent::setUp();

		$this->gate = new ResumeRightsGate();
		$this->gate->mayWrite = ['carol' => true];
		$this->node = new ResumeRightsWriteNode($this->gate);

		$manager = $this->createMock(IUserManager::class);
		$manager->method('get')->willReturnCallback(
			function (string $uid): ?IUser {
				$this->lookups++;
				if ($uid !== 'carol') {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$user->method('isEnabled')->willReturn(true);

				return $user;
			}
		);

		$gate = $this->gate;
		$objects = $this->createMock(ObjectService::class);
		$objects->method('runAs')->willReturnCallback(
			static function (IUser $user, callable $operation) use ($gate): mixed {
				$previous = $gate->subject;
				$gate->subject = $user->getUID();
				try {
					return $operation();
				} finally {
					$gate->subject = $previous;
				}
			}
		);

		$registry = $this->createMock(FlowNodeRegistry::class);
		$registry->method('get')->willReturn($this->node);

		$this->dispatcher = new RegistryStepDispatcher(
			registry: $registry,
			scope: new FlowRunAsScope(userManager: $manager, objectService: $objects)
		);

	}//end setUp()

	/**
	 * Dispatch the run's write step, as the first pass or the resumed walk does.
	 *
	 * @param string $stepId The step id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function writeStep(string $stepId): array {
		return $this->dispatcher->dispatch(
			['id' => $stepId, 'type' => 'leaf.write'],
			[['json' => ['n' => 1]]],
			[FlowRunService::RUN_AS_CONTEXT_KEY => 'carol']
		);
	}//end writeStep()

	/**
	 * @spec openspec/specs/flow-engine/spec.md#scenario-rights-revoked-during-a-suspension-take-effect-on-resume
	 *
	 * @return void
	 */
	public function testAWriteAfterResumeIsRefusedOnceTheRightIsRevoked(): void {
		// Before the suspension carol may write, and the write goes through.
		$this->writeStep('before-wait');
		$this->assertSame(1, $this->node->written);

		// The run is suspended; meanwhile carol's write permission is removed.
		$this->gate->mayWrite['carol'] = false;

		try {
			$this->writeStep('after-wait');
			$this->fail('The write after the resume should have been refused.');
		} catch (RuntimeException $refused) {
			$this->assertStringContainsString('carol', $refused->getMessage());
		}

		$this->assertSame(1, $this->node->written, 'no write went through after the resume');
		$this->assertNull($this->gate->subject, 'the acting identity does not outlive the step');

	}//end testAWriteAfterResumeIsRefusedOnceTheRightIsRevoked()

	/**
	 * The identity is resolved again for the resumed step, not carried over from the first pass.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-resumed-run-must-re-resolve-its-acting-identity-before-it-continues
	 *
	 * @return void
	 */
	public function testTheResumedStepResolvesTheIdentityAgain(): void {
		$this->writeStep('before-wait');
		$afterFirst = $this->lookups;

		$this->writeStep('after-wait');

		$this->assertGreaterThan(0, $afterFirst);
		$this->assertGreaterThan($afterFirst, $this->lookups, 'the resumed step looked the identity up again');
		$this->assertSame(2, $this->node->written);

	}//end testTheResumedStepResolvesTheIdentityAgain()
}//end class
