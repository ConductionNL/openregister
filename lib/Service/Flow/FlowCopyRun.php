<?php

/**
 * OpenRegister FlowCopyRun
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * One run of the flow copy: whether it writes, and which flows already have their object.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
 */
final class FlowCopyRun {
	/**
	 * The uuids that have a flow object, as keys.
	 *
	 * @var array<string, true>
	 */
	private array $copied = [];

	/**
	 * Constructor.
	 *
	 * @param bool         $apply  Whether the run writes.
	 * @param list<string> $copied The uuids that already have a flow object.
	 *
	 * @return void
	 */
	public function __construct(public readonly bool $apply, array $copied = []) {
		foreach ($copied as $uuid) {
			$this->copied[$uuid] = true;
		}
	}//end __construct()

	/**
	 * Whether the flow with this uuid already has its object.
	 *
	 * @param string $uuid The flow's uuid.
	 *
	 * @return bool True when it has.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
	 */
	public function has(string $uuid): bool {
		return isset($this->copied[$uuid]);
	}//end has()

	/**
	 * Note that the flow with this uuid now has its object.
	 *
	 * @param string $uuid The flow's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
	 */
	public function add(string $uuid): void {
		$this->copied[$uuid] = true;
	}//end add()
}//end class
