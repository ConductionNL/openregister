<?php

/**
 * FlowNodeConfigCheck: what a node says about one step's config before a flow is saved,
 * split into findings that block the save and warnings.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\FlowNodeConfigCheck;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowPreflightStep;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidator;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigAdvice;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeRuntime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use UnexpectedValueException;

#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPreflightStep::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeConfigCheck::class)]
class FlowNodeConfigCheckTest extends TestCase {

	/**
	 * A step of type `mail.send` with the given config.
	 *
	 * @param mixed $config The step config.
	 *
	 * @return FlowPreflightStep
	 */
	private static function step(mixed $config): FlowPreflightStep {
		return new FlowPreflightStep(entry: ['config' => $config], type: 'mail.send', stepId: 'notify');
	}//end step()

	/**
	 * The reasons of a list of findings, in order.
	 *
	 * @param list<array<string, mixed>> $findings The findings.
	 *
	 * @return list<string>
	 */
	private static function reasons(array $findings): array {
		return array_column($findings, 'reason');
	}//end reasons()

	/**
	 * A plain node that accepts its config has no findings.
	 *
	 * @return void
	 */
	public function testANodeThatAcceptsItsConfigHasNoFindings(): void {
		$node = $this->createMock(IFlowNode::class);
		$node->expects($this->once())->method('validateConfig')->with(['to' => 'a@example.nl']);

		$findings = (new FlowNodeConfigCheck(new NullLogger()))->findings($node, self::step(['to' => 'a@example.nl']));

		$this->assertSame(['blocking' => [], 'warnings' => []], $findings);
	}//end testANodeThatAcceptsItsConfigHasNoFindings()

	/**
	 * A config that is not an object, or one the node refuses, blocks the save with the reason.
	 *
	 * @return void
	 */
	public function testARejectedConfigBlocksTheSave(): void {
		$node = $this->createMock(IFlowNode::class);
		$node->method('validateConfig')->willReturnCallback(static function (array $config): void {
			if (isset($config['to']) === false) {
				throw new InvalidArgumentException('`to` is required.');
			}

			throw new UnexpectedValueException('`to` is not an address.');
		});
		$check = new FlowNodeConfigCheck(new NullLogger());

		$notAnObject = $check->findings($node, self::step('to=a'));
		$missing = $check->findings($node, self::step(['subject' => 'Hoi']));
		$wrong = $check->findings($node, self::step(['to' => 'nobody']));

		$this->assertSame(
			[
				'type' => 'mail.send',
				'app' => 'mail',
				'step' => 'notify',
				'reason' => FlowNodePreflight::REASON_CONFIG_REJECTED,
				'detail' => 'Step config must be an object.',
			],
			$notAnObject['blocking'][0]
		);
		$this->assertSame('`to` is required.', $missing['blocking'][0]['detail']);
		$this->assertSame('`to` is not an address.', $wrong['blocking'][0]['detail']);
	}//end testARejectedConfigBlocksTheSave()

	/**
	 * A node that fails for its own reasons does not block the save, and the failure is logged.
	 *
	 * @return void
	 */
	public function testANodeFailingForItsOwnReasonsDoesNotBlock(): void {
		$node = $this->createMock(IFlowNode::class);
		$node->method('validateConfig')->willThrowException(new RuntimeException('database gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('failed for its own reasons, not blocking: database gone'));

		$this->assertSame(['blocking' => [], 'warnings' => []], (new FlowNodeConfigCheck($logger))->findings($node, self::step(['to' => 'a'])));
	}//end testANodeFailingForItsOwnReasonsDoesNotBlock()

	/**
	 * A runtime that does not answer blocks with only that reason; its config is not judged.
	 *
	 * @return void
	 */
	public function testAnUnavailableRuntimeBlocksWithoutJudgingTheConfig(): void {
		$node = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeRuntime::class]);
		$node->method('unavailableReason')->willReturn('The mail server does not answer.');
		$node->expects($this->never())->method('validateConfig');

		$findings = (new FlowNodeConfigCheck(new NullLogger()))->findings($node, self::step('not an object'));

		$this->assertSame([FlowNodePreflight::REASON_RUNTIME_UNAVAILABLE], self::reasons($findings['blocking']));
		$this->assertSame('The mail server does not answer.', $findings['blocking'][0]['detail']);
		$this->assertSame([], $findings['warnings']);
	}//end testAnUnavailableRuntimeBlocksWithoutJudgingTheConfig()

	/**
	 * A runtime that answers, or cannot be asked, leaves the config check as usual.
	 *
	 * @return void
	 */
	public function testARuntimeThatAnswersOrCannotBeAskedLeavesTheConfigCheck(): void {
		$answering = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeRuntime::class]);
		$answering->method('unavailableReason')->willReturn(null);
		$failing = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeRuntime::class]);
		$failing->method('unavailableReason')->willThrowException(new RuntimeException('no socket'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('whether its runtime answers: no socket'));
		$check = new FlowNodeConfigCheck($logger);

		$this->assertSame([FlowNodePreflight::REASON_CONFIG_REJECTED], self::reasons($check->findings($answering, self::step('x'))['blocking']));
		$this->assertSame([FlowNodePreflight::REASON_CONFIG_REJECTED], self::reasons($check->findings($failing, self::step('x'))['blocking']));
	}//end testARuntimeThatAnswersOrCannotBeAskedLeavesTheConfigCheck()

	/**
	 * A node's advice on an accepted config becomes warnings; advice that fails is skipped and logged.
	 *
	 * @return void
	 */
	public function testAdviceOnAnAcceptedConfigBecomesWarnings(): void {
		$advising = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeConfigAdvice::class]);
		$advising->method('configAdvice')->willReturn(['cc' => 'A copy goes to every recipient.', 'bcc' => 'Use bcc for many recipients.']);
		$failing = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeConfigAdvice::class]);
		$failing->method('configAdvice')->willThrowException(new RuntimeException('advice broke'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('configAdvice() failed, skipping its advice: advice broke'));
		$check = new FlowNodeConfigCheck($logger);

		$advised = $check->findings($advising, self::step(['to' => 'a']));

		$this->assertSame([], $advised['blocking']);
		$this->assertSame([FlowNodePreflight::REASON_CONFIG_ADVICE, FlowNodePreflight::REASON_CONFIG_ADVICE], self::reasons($advised['warnings']));
		$this->assertSame(['A copy goes to every recipient.', 'Use bcc for many recipients.'], array_column($advised['warnings'], 'detail'));
		$this->assertSame(['blocking' => [], 'warnings' => []], $check->findings($failing, self::step(['to' => 'a'])));
	}//end testAdviceOnAnAcceptedConfigBecomesWarnings()

	/**
	 * A node that declares its keys has unknown keys blocked; `runAs` brings the delegation stamp with it.
	 *
	 * @return void
	 */
	public function testUnknownKeysBlockAndRunAsAllowsItsDelegationStamp(): void {
		$node = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeConfigKeys::class]);
		$node->method('configKeys')->willReturn(['to', 'runAs']);
		$check = new FlowNodeConfigCheck(new NullLogger());

		$stamped = $check->findings(
			$node,
			self::step(['to' => 'a', 'runAs' => 'anna', FlowTriggerValidator::CONFIG_DECLARED_BY => 'anna', '$note' => 'x'])
		);
		$stray = $check->findings($node, self::step(['to' => 'a', 'tooo' => 'b', 'onError' => 'continue']));

		$this->assertSame(['blocking' => [], 'warnings' => []], $stamped);
		$this->assertSame(
			[FlowNodePreflight::REASON_CONFIG_ONERROR_MISPLACED, FlowNodePreflight::REASON_CONFIG_UNKNOWN_KEY],
			self::reasons($stray['blocking'])
		);
		$this->assertSame('tooo', $stray['blocking'][1]['detail']);
		$this->assertSame('to, runAs, '.FlowTriggerValidator::CONFIG_DECLARED_BY, $stray['blocking'][1]['reads']);
	}//end testUnknownKeysBlockAndRunAsAllowsItsDelegationStamp()

	/**
	 * Without `runAs` the delegation stamp is an unknown key; keys that cannot be read skip the dialect check.
	 *
	 * @return void
	 */
	public function testTheStampNeedsRunAsAndUnreadableKeysSkipTheDialectCheck(): void {
		$plain = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeConfigKeys::class]);
		$plain->method('configKeys')->willReturn(['to']);
		$broken = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeConfigKeys::class]);
		$broken->method('configKeys')->willThrowException(new RuntimeException('keys broke'));
		$check = new FlowNodeConfigCheck(new NullLogger());
		$config = ['to' => 'a', FlowTriggerValidator::CONFIG_DECLARED_BY => 'anna'];

		$unstamped = $check->findings($plain, self::step($config));

		$this->assertSame([FlowTriggerValidator::CONFIG_DECLARED_BY], array_column($unstamped['blocking'], 'detail'));
		$this->assertSame(['blocking' => [], 'warnings' => []], $check->findings($broken, self::step($config)));
		$this->assertSame(['blocking' => [], 'warnings' => []], $check->findings($plain, self::step([])));
	}//end testTheStampNeedsRunAsAndUnreadableKeysSkipTheDialectCheck()

	/**
	 * An unavailable runtime still reports the config's unknown keys beside it.
	 *
	 * @return void
	 */
	public function testAnUnavailableRuntimeStillReportsUnknownKeys(): void {
		$node = $this->createMockForIntersectionOfInterfaces([IFlowNode::class, IFlowNodeRuntime::class, IFlowNodeConfigKeys::class]);
		$node->method('unavailableReason')->willReturn('Down.');
		$node->method('configKeys')->willReturn(['to']);

		$findings = (new FlowNodeConfigCheck(new NullLogger()))->findings($node, self::step(['to' => 'a', 'from' => 'b']));

		$this->assertSame(
			[FlowNodePreflight::REASON_RUNTIME_UNAVAILABLE, FlowNodePreflight::REASON_CONFIG_UNKNOWN_KEY],
			self::reasons($findings['blocking'])
		);
	}//end testAnUnavailableRuntimeStillReportsUnknownKeys()
}//end class
