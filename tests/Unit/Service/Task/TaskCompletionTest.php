<?php

/**
 * Unit test for TaskCompletion.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Service\Task\TaskAnswer;
use OCA\OpenRegister\Service\Task\TaskAnswerPayload;
use OCA\OpenRegister\Service\Task\TaskCompletion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskAnswerPayload::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskCompletion::class)]
class TaskCompletionTest extends TestCase {

	public function testTheAnswerIsCopiedOntoTheCompletion(): void {
		$answer = new TaskAnswer(
			outcome: 'approved',
			resultText: 'Looks good',
			comment: 'Checked the attachments',
			payload: new TaskAnswerPayload(responses: ['q1' => 'yes'], evidence: [['file' => 12]])
		);

		$completion = new TaskCompletion(verb: 'complete', uuid: 'task-1', answer: $answer, actor: 'alice');

		$this->assertSame(expected: 'complete', actual: $completion->verb);
		$this->assertSame(expected: 'task-1', actual: $completion->uuid);
		$this->assertSame(expected: 'alice', actual: $completion->actor);
		$this->assertSame(expected: 'approved', actual: $completion->outcome);
		$this->assertSame(expected: 'Looks good', actual: $completion->resultText);
		$this->assertSame(expected: 'Checked the attachments', actual: $completion->comment);
		$this->assertSame(expected: ['q1' => 'yes'], actual: $completion->responses);
		$this->assertSame(expected: [['file' => 12]], actual: $completion->evidence);
	}

	public function testABareAnswerLeavesTheOptionalFieldsEmpty(): void {
		$completion = new TaskCompletion(verb: 'reject', uuid: 'task-2', answer: new TaskAnswer(outcome: 'rejected'), actor: null);

		$this->assertSame(expected: 'rejected', actual: $completion->outcome);
		$this->assertNull(actual: $completion->actor);
		$this->assertNull(actual: $completion->resultText);
		$this->assertNull(actual: $completion->comment);
		$this->assertNull(actual: $completion->responses);
		$this->assertNull(actual: $completion->evidence);
	}
}//end class
