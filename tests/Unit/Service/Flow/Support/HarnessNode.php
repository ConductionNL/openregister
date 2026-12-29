<?php

/**
 * A configurable flow node for engine harness tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Support;

use Closure;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowReadOnly;
use OCA\OpenRegister\Service\Flow\IFlowWriteSimulation;

/**
 * A node whose behaviour is a closure over one item's record.
 *
 * Read-only, so a dry run performs it, and write-simulating, so a test can
 * stand it in for a writer too: the closure returns the record the item
 * leaves the step with.
 */
final class HarnessNode implements IFlowNode, IFlowReadOnly, IFlowWriteSimulation {

	/**
	 * Constructor.
	 *
	 * @param string  $id     The step type.
	 * @param Closure $record Maps one item's record (and the step config) to the record it leaves with.
	 */
	public function __construct(
		private readonly string $id,
		private readonly Closure $record,
	) {
	}//end __construct()

	/**
	 * The step type.
	 *
	 * @return string The type.
	 */
	public function getId(): string {
		return $this->id;
	}//end getId()

	/**
	 * The display name.
	 *
	 * @return string The name.
	 */
	public function getDisplayName(): string {
		return $this->id;
	}//end getDisplayName()

	/**
	 * The description.
	 *
	 * @return string The description.
	 */
	public function getDescription(): string {
		return 'Harness node ' . $this->id;
	}//end getDescription()

	/**
	 * The icon.
	 *
	 * @return string The icon.
	 */
	public function getIcon(): string {
		return 'harness.svg';
	}//end getIcon()

	/**
	 * Available everywhere.
	 *
	 * @param int $scope The scope.
	 *
	 * @return bool Always true.
	 */
	public function isAvailableForScope(int $scope): bool {
		return true;
	}//end isAvailableForScope()

	/**
	 * Accepts any config.
	 *
	 * @param array $config The config.
	 *
	 * @return void
	 */
	public function validateConfig(array $config): void {
	}//end validateConfig()

	/**
	 * Apply the closure to every item.
	 *
	 * @param FlowNodeCall $call The call.
	 *
	 * @return array The items.
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		foreach ($items as $index => $item) {
			$items[$index]['json'] = ($this->record)((array)($item['json'] ?? []), $call->config);
		}

		return $items;
	}//end execute()

	/**
	 * A dry run does what a real run does.
	 *
	 * @param FlowNodeCall $call The call.
	 *
	 * @return array The items.
	 */
	public function simulate(FlowNodeCall $call): array {
		return $this->execute(call: $call);
	}//end simulate()
}//end class
