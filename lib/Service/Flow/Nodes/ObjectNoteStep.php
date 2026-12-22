<?php

/**
 * OpenRegister ObjectNoteStep
 *
 * One firing of an object-note step: its call, the run identity, the posting that remembers
 * the notes already there, the objects already checked and the item being written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use LogicException;
use OCP\IUser;
use RuntimeException;

/**
 * The state of one object-note firing.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
 */
final class ObjectNoteStep {

	/**
	 * The position of the item being written.
	 *
	 * @var string
	 */
	public string $index = '0';

	/**
	 * The objects whose rights were checked in this firing.
	 *
	 * @var array<string, true>
	 */
	private array $checked = [];

	/**
	 * Remembers the notes already there and posts the missing ones; set once, before the first item.
	 *
	 * @var ObjectNotePosting|null
	 */
	private ?ObjectNotePosting $posting = null;

	/**
	 * Puts the notes the firing wrote on their objects' timelines; set once, before the first item.
	 *
	 * @var ObjectNoteRecorder|null
	 */
	private ?ObjectNoteRecorder $recorder = null;

	/**
	 * Constructor.
	 *
	 * @param FlowNodeCall $call  The input items, the step configuration and the run context.
	 * @param IUser        $actor The run identity.
	 */
	public function __construct(
		public readonly FlowNodeCall $call,
		public readonly IUser $actor,
	) {
	}//end __construct()

	/**
	 * This firing, posting through the given posting.
	 *
	 * @param ObjectNotePosting $posting Remembers the notes already there and posts the missing ones.
	 *
	 * @return self This firing.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function withPosting(ObjectNotePosting $posting): self {
		$this->posting = $posting;

		return $this;
	}//end withPosting()

	/**
	 * The posting of this firing.
	 *
	 * @return ObjectNotePosting The posting.
	 *
	 * @throws LogicException When the step set none, which is a programming error.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function posting(): ObjectNotePosting {
		if ($this->posting === null) {
			throw new LogicException('An object-note firing posts only after withPosting().');
		}

		return $this->posting;
	}//end posting()

	/**
	 * This firing, recording its notes through the given recorder.
	 *
	 * @param ObjectNoteRecorder $recorder Puts the notes the firing wrote on their objects' timelines.
	 *
	 * @return self This firing.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function withRecorder(ObjectNoteRecorder $recorder): self {
		$this->recorder = $recorder;

		return $this;
	}//end withRecorder()

	/**
	 * The recorder of this firing.
	 *
	 * @return ObjectNoteRecorder The recorder.
	 *
	 * @throws LogicException When the step set none, which is a programming error.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function recorder(): ObjectNoteRecorder {
		if ($this->recorder === null) {
			throw new LogicException('An object-note firing records only after withRecorder().');
		}

		return $this->recorder;
	}//end recorder()

	/**
	 * This firing, at the item with this position.
	 *
	 * @param string $index The item's position.
	 *
	 * @return self This firing.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function at(string $index): self {
		$this->index = $index;

		return $this;
	}//end at()

	/**
	 * Whether the object was checked before in this firing; it counts as checked from now on.
	 *
	 * @param string $uuid The object.
	 *
	 * @return bool True when it was checked before.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function checked(string $uuid): bool {
		$seen = isset($this->checked[$uuid]);
		$this->checked[$uuid] = true;

		return $seen;
	}//end checked()

	/**
	 * The outcome of an item whose note could not be written; with `failFast` the run fails.
	 *
	 * @param RuntimeException $failure Why it could not.
	 *
	 * @return array{outcome: string, noteId: null, reason: string} The failed outcome.
	 *
	 * @throws RuntimeException With `failFast`.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md
	 */
	public function failed(RuntimeException $failure): array {
		if (($this->call->config['failFast'] ?? false) === true) {
			throw $failure;
		}

		return ['outcome' => 'failed', 'noteId' => null, 'reason' => $failure->getMessage()];
	}//end failed()
}//end class
