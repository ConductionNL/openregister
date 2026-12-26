<?php

/**
 * Whether a sliced step whose process died resumes from its last finished slice.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\Nodes\IterationSliceConfig;

/**
 * The claim reaper's decision for an abandoned claim at a sliced repeat step.
 *
 * The step's resume slot keeps the pass index and cursor committed when its
 * last slice parked. A step that declares `replaySafe` may run the slice that
 * died again from there; the slot counts how often the slice starting at that
 * pass died, and the third crash fails the run instead of looping.
 *
 * @spec openspec/specs/flow-iteration/spec.md
 */
final class CrashedSliceResume {

	/**
	 * The crash that fails the run instead of resuming it.
	 */
	public const MAX_CRASHES = 3;

	/**
	 * The resume slot key of the crash count.
	 */
	public const CRASHES_KEY = 'crashes';

	/**
	 * The step's resume slot as the run committed it.
	 *
	 * @var array<string, mixed>
	 */
	private readonly array $slot;

	/**
	 * Read the step's slot from the run's context.
	 *
	 * @param array<string, mixed> $step    The abandoned step's configuration.
	 * @param array<string, mixed> $context The run's stored context.
	 * @param string               $node    The step's id, which keys its resume slot.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-2
	 */
	public function __construct(
		private readonly array $step,
		private readonly array $context,
		private readonly string $node,
	) {
		$slots = self::arrayOf(value: ($context[FlowRun::RESUME_STATE_KEY] ?? []));
		$this->slot = self::arrayOf(value: ($slots[$node] ?? []));
	}//end __construct()

	/**
	 * Whether the step is replay-safe, sliced, and finished at least one slice.
	 *
	 * @return bool True when the crash may be recovered.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-2
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) IterationSliceConfig::replaySafe is a pure check over the step's configuration.
	 */
	public function applies(): bool {
		$config = $this->step;
		if (is_array($this->step['config'] ?? null) === true) {
			$config = $this->step['config'];
		}

		return IterationSliceConfig::replaySafe(config: $config) === true && $this->finishedSlices() >= 1;
	}//end applies()

	/**
	 * Whether the run resumes: it applies and this is not the slice's third crash.
	 *
	 * @return bool True when the stream is parked again instead of failed.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-2
	 */
	public function resumes(): bool {
		return $this->applies() === true && $this->crashes() < self::MAX_CRASHES;
	}//end resumes()

	/**
	 * The slice that died, counting from 1.
	 *
	 * @return int The slice number.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-2
	 */
	public function slice(): int {
		return ($this->finishedSlices() + 1);
	}//end slice()

	/**
	 * How often the slice that starts at the committed pass has died, this crash included.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-2
	 */
	public function crashes(): int {
		$recorded = self::arrayOf(value: ($this->slot[self::CRASHES_KEY] ?? []));
		if ((int)($recorded['index'] ?? -1) !== $this->index()) {
			return 1;
		}

		return ((int)($recorded['count'] ?? 0) + 1);
	}//end crashes()

	/**
	 * The run's context with this crash counted in the step's slot.
	 *
	 * @return array<string, mixed> The context to store.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-2
	 */
	public function contextWithCrash(): array {
		$context = $this->context;
		$slot    = $this->slot;
		$slot[self::CRASHES_KEY] = ['index' => $this->index(), 'count' => $this->crashes()];
		$context[FlowRun::RESUME_STATE_KEY][$this->node] = $slot;

		return $context;
	}//end contextWithCrash()

	/**
	 * The error the stream and the run are failed with after the last allowed crash.
	 *
	 * @return string The reason.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-2
	 */
	public function error(): string {
		return sprintf(
			'Abandoned slice: slice %d of step "%s" (from pass %d) died %d times in its worker process, '
			. 'so it is not run again. Retry the run once the cause, often memory, is fixed.',
			$this->slice(),
			$this->node,
			$this->index(),
			$this->crashes()
		);
	}//end error()

	/**
	 * The pass index the step resumes at.
	 *
	 * @return int The index.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-2
	 */
	private function index(): int {
		return (int)($this->slot['index'] ?? 0);
	}//end index()

	/**
	 * How many slices the step finished before the crash.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-2
	 */
	private function finishedSlices(): int {
		$progress = self::arrayOf(value: ($this->slot[FlowRun::PROGRESS_KEY] ?? []));

		return (int)($progress['slices'] ?? 0);
	}//end finishedSlices()

	/**
	 * A stored value as an array, or [] when it is not one.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return array<string, mixed> The array.
	 *
	 * @spec openspec/changes/archive/2026-12-26-flow-resume-crashed-slice/tasks.md#task-2
	 */
	private static function arrayOf(mixed $value): array {
		return (array_filter([$value], 'is_array')[0] ?? []);
	}//end arrayOf()
}//end class
