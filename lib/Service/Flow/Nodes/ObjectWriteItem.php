<?php

/**
 * One item an object-write step writes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-object-write-node/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\CallerNotice;
use OCA\OpenRegister\Service\Flow\FlowItems;

/**
 * An input item's json, binary and position, with the payload built from it
 * and the stored object it matched.
 *
 * @spec openspec/specs/flow-object-write-node/spec.md
 */
final class ObjectWriteItem
{

	/**
	 * The item's json.
	 *
	 * @var array
	 */
	public readonly array $json;

	/**
	 * The item's binary.
	 *
	 * @var array
	 */
	public readonly array $binary;

	/**
	 * The payload built for the write.
	 *
	 * @var array
	 */
	public array $payload = [];

	/**
	 * The transient inputs an update carries to the lifecycle actions, resolved from the item; never stored.
	 *
	 * @var array<string, mixed>
	 */
	public array $inputs = [];

	/**
	 * The stored object the item matched, if any.
	 *
	 * @var ObjectEntity|null
	 */
	public ?ObjectEntity $matched = null;

	/**
	 * The uuid an upsert's insert creates the object under, or '' to let the save choose.
	 *
	 * @var string
	 */
	public string $insertUuid = '';

	/**
	 * What the write did or would do: created, updated or unchanged; '' until decided.
	 *
	 * @var string
	 */
	public string $outcome = '';

	/**
	 * Whether a keep rule held a stored value against the mapped one.
	 *
	 * @var boolean
	 */
	public bool $kept = false;

	/**
	 * The declared fields an update changes, capped; empty for any other outcome.
	 *
	 * @var list<string>
	 */
	public array $changed = [];

	/**
	 * Why the write failed, when it did.
	 *
	 * @var string|null
	 */
	public ?string $error = null;

	/**
	 * The uuid the write landed on, once it is written or deleted; '' before.
	 *
	 * @var string
	 */
	public string $writtenUuid = '';

	/**
	 * The record the write left, with its uuid, register and schema, once it is saved
	 * (the matched object's when it is unchanged); [] before.
	 *
	 * @var array<string, mixed>
	 */
	public array $written = [];

	/**
	 * The account the step's `owner` resolved to for this item, or null.
	 *
	 * @var string|null
	 */
	public ?string $owner = null;

	/**
	 * Whether the write moved (or, in a dry run, would move) an existing object to that owner.
	 *
	 * @var boolean
	 */
	public bool $ownerChanged = false;

	/**
	 * The uid the step's `owner` named that is no account ('' when it resolved to nothing), or null.
	 *
	 * @var string|null
	 */
	public ?string $ownerUnresolved = null;

	/**
	 * Whether the stored object's owner is the run identity, so its handover needs no notice to it.
	 *
	 * @var boolean
	 */
	public bool $ownerFromRunIdentity = false;

	/**
	 * Constructor.
	 *
	 * @param array $item  The flow item.
	 * @param int   $index The item's position in the input.
	 */
	public function __construct(array $item, public readonly int $index) {
		$this->json = (array)($item[FlowItems::JSON] ?? []);
		$this->binary = (array)($item[FlowItems::BINARY] ?? []);
	}//end __construct()


	/**
	 * The uuid of the object this item's write concerns: written, matched or to be inserted under; null when none is known.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-reports-an-outcome-per-item-and-per-step-req-fesr-012
	 */
	public function uuid(): string|null {
		$uuid = $this->writtenUuid;
		if ($uuid === '' && $this->matched !== null) {
			$uuid = (string)$this->matched->getUuid();
		}

		if ($uuid === '') {
			$uuid = $this->insertUuid;
		}

		if ($uuid === '') {
			return null;
		}

		return $uuid;
	}//end uuid()

	/**
	 * Whether the handover of this item's object tells the caller: not when the owner was the run identity.
	 *
	 * @return CallerNotice Skip when the stored object's owner is the run identity.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function callerNotice(): CallerNotice {
		if ($this->ownerFromRunIdentity === true) {
			return CallerNotice::Skip;
		}

		return CallerNotice::Send;
	}//end callerNotice()
}//end class
