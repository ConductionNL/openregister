<?php

/**
 * McpFactoriesAndRejectedSequenceEventDirectTest
 *
 * The last public methods pcov saw no test execute in lib/Mcp, lib/Command,
 * lib/BackgroundJob, lib/Kernel, lib/Event, lib/Exception and lib/Dto
 * (registrars and constructors aside): StreamYieldChannels::channel,
 * McpAnnotationValidators::validator and TaskSequenceRejectedEvent's getters.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Event\TaskSequenceRejectedEvent;
use OCA\OpenRegister\Mcp\Service\Chat\StreamYieldChannel;
use OCA\OpenRegister\Mcp\Service\Chat\StreamYieldChannels;
use OCA\OpenRegister\Mcp\Service\Mcp\McpAnnotationValidator;
use OCA\OpenRegister\Mcp\Service\Mcp\McpAnnotationValidators;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Two factories that hand out a fresh instance each call, and an event's getters.
 */
#[CoversClass(\OCA\OpenRegister\Mcp\Service\Chat\StreamYieldChannels::class)]
#[CoversClass(\OCA\OpenRegister\Mcp\Service\Mcp\McpAnnotationValidators::class)]
#[CoversClass(\OCA\OpenRegister\Event\TaskSequenceRejectedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskSequence::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractTaskSequenceEvent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class McpFactoriesAndRejectedSequenceEventDirectTest extends TestCase {

	/**
	 * Each stream channel is its own instance, so two chat streams never share yields.
	 *
	 * @return void
	 */
	public function testEveryStreamChannelIsAFreshYieldChannel(): void {
		$first = StreamYieldChannels::channel();
		$second = StreamYieldChannels::channel();

		$this->assertInstanceOf(StreamYieldChannel::class, $first);
		$this->assertNotSame($first, $second);
	}//end testEveryStreamChannelIsAFreshYieldChannel()

	/**
	 * Each annotation validator is its own instance.
	 *
	 * @return void
	 */
	public function testEveryAnnotationValidatorIsAFreshInstance(): void {
		$first = McpAnnotationValidators::validator();

		$this->assertInstanceOf(McpAnnotationValidator::class, $first);
		$this->assertNotSame($first, McpAnnotationValidators::validator());
	}//end testEveryAnnotationValidatorIsAFreshInstance()

	/**
	 * The rejected-sequence event answers the sequence and the task it was built with.
	 *
	 * @return void
	 */
	public function testTheRejectedSequenceEventAnswersItsSequenceAndTask(): void {
		$sequence = new TaskSequence();
		$task = new Task();

		$event = new TaskSequenceRejectedEvent(sequence: $sequence, task: $task);

		$this->assertSame($sequence, $event->getSequence());
		$this->assertSame($task, $event->getTask());
	}//end testTheRejectedSequenceEventAnswersItsSequenceAndTask()
}//end class
