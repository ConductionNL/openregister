<?php

/**
 * Tests for the metadata edit of a task.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Service\Task\TaskEdit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * An edit merges metadata keys into a task, removes keys set to null and refuses anything that is not a map.
 */
#[CoversClass(TaskEdit::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
class TaskEditMetadataTest extends TestCase {

	/**
	 * A task carrying the given metadata.
	 *
	 * @param array<string, mixed>|null $metadata The metadata.
	 *
	 * @return Task
	 */
	private function task(?array $metadata): Task {
		$task = new Task();
		$task->setTitle('Advice on the permit');
		$task->setMetadata($metadata);

		return $task;
	}//end task()

	/**
	 * Metadata keys are merged in, and the keys the edit does not name are kept.
	 *
	 * @return void
	 */
	public function testAnEditMergesMetadataKeysIntoTheTask(): void {
		$task = $this->task(['route' => 'consultation', 'legacyRef' => 'dossiq:consultation/cn-1']);

		$changed = (new TaskEdit())->apply($task, ['metadata' => ['processedAt' => '2026-12-29T10:00:00+00:00']]);

		$this->assertSame(['metadata'], $changed);
		$this->assertSame(
			['route' => 'consultation', 'legacyRef' => 'dossiq:consultation/cn-1', 'processedAt' => '2026-12-29T10:00:00+00:00'],
			$task->getMetadata()
		);
	}//end testAnEditMergesMetadataKeysIntoTheTask()

	/**
	 * A key set to null is removed and the others stay.
	 *
	 * @return void
	 */
	public function testAMetadataKeySetToNullIsRemoved(): void {
		$task = $this->task(['route' => 'consultation', 'extensionRequestedAt' => '2026-12-20']);

		(new TaskEdit())->apply($task, ['metadata' => ['extensionRequestedAt' => null]]);

		$this->assertSame(['route' => 'consultation'], $task->getMetadata());
	}//end testAMetadataKeySetToNullIsRemoved()

	/**
	 * Removing the last key leaves no metadata, and a task without metadata takes a first key.
	 *
	 * @return void
	 */
	public function testTheLastKeyRemovedLeavesNoMetadata(): void {
		$task = $this->task(['only' => 'one']);
		(new TaskEdit())->apply($task, ['metadata' => ['only' => null]]);
		$this->assertNull($task->getMetadata());

		(new TaskEdit())->apply($task, ['metadata' => ['first' => true]]);
		$this->assertSame(['first' => true], $task->getMetadata());
	}//end testTheLastKeyRemovedLeavesNoMetadata()

	/**
	 * An edit that sets the values the task already has changes nothing.
	 *
	 * @return void
	 */
	public function testAnUnchangedMetadataEditChangesNothing(): void {
		$task = $this->task(['route' => 'consultation']);

		$this->assertSame([], (new TaskEdit())->apply($task, ['metadata' => ['route' => 'consultation']]));
	}//end testAnUnchangedMetadataEditChangesNothing()

	/**
	 * Re-sending the first of several keys with its own value is no change, and no key moves.
	 *
	 * @return void
	 */
	public function testAnUnchangedKeyAmongOthersChangesNothing(): void {
		$task = $this->task(['route' => 'consultation', 'legacyRef' => 'dossiq:consultation/cn-1']);

		$this->assertSame([], (new TaskEdit())->apply($task, ['metadata' => ['route' => 'consultation']]));
		$this->assertSame(['route' => 'consultation', 'legacyRef' => 'dossiq:consultation/cn-1'], $task->getMetadata());
	}//end testAnUnchangedKeyAmongOthersChangesNothing()

	/**
	 * A changed key keeps its place among the others.
	 *
	 * @return void
	 */
	public function testAChangedKeyKeepsItsPlace(): void {
		$task = $this->task(['route' => 'consultation', 'legacyRef' => 'dossiq:consultation/cn-1']);

		$this->assertSame(['metadata'], (new TaskEdit())->apply($task, ['metadata' => ['route' => 'objection']]));
		$this->assertSame(['route' => 'objection', 'legacyRef' => 'dossiq:consultation/cn-1'], $task->getMetadata());
	}//end testAChangedKeyKeepsItsPlace()

	/**
	 * Metadata that is not a map of keys.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function notAMap(): array {
		return [
			'a string' => ['processed'],
			'a list'   => [['a', 'b']],
			'a number' => [3],
		];
	}//end notAMap()

	/**
	 * Metadata that is not a map is refused, and nothing is written.
	 *
	 * @param mixed $metadata The refused value.
	 *
	 * @return void
	 */
	#[DataProvider('notAMap')]
	public function testMetadataThatIsNotAMapIsRefused(mixed $metadata): void {
		$task = $this->task(['route' => 'consultation']);

		try {
			(new TaskEdit())->apply($task, ['title' => 'Changed', 'metadata' => $metadata]);
			$this->fail('Expected the refusal.');
		} catch (TaskValidationException $e) {
			$this->assertSame("Field 'metadata' must be a map of keys to values.", $e->getMessage());
		}

		$this->assertSame('Advice on the permit', $task->getTitle());
		$this->assertSame(['route' => 'consultation'], $task->getMetadata());
	}//end testMetadataThatIsNotAMapIsRefused()

	/**
	 * Every key the engine enforces is refused, set or removed, and nothing is written.
	 *
	 * @return void
	 */
	public function testTheEnginesOwnKeysAreRefused(): void {
		foreach (TaskEdit::ENGINE_METADATA_KEYS as $key) {
			foreach ([['approved'], null] as $value) {
				$task = $this->task(['route' => 'consultation', 'outcomes' => ['received']]);

				try {
					(new TaskEdit())->apply($task, ['title' => 'Changed', 'metadata' => ['processedAt' => 'now', $key => $value]]);
					$this->fail('Expected the refusal of ' . $key . '.');
				} catch (TaskValidationException $e) {
					$this->assertSame("Field 'metadata' may not change the engine's own keys; refused: " . $key . '.', $e->getMessage());
				}

				$this->assertSame('Advice on the permit', $task->getTitle());
				$this->assertSame(['route' => 'consultation', 'outcomes' => ['received']], $task->getMetadata());
			}
		}
	}//end testTheEnginesOwnKeysAreRefused()
}//end class
