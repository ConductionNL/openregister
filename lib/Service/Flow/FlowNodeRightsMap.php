<?php

/**
 * The administrator's map of flow node type to right, in app config.
 *
 * Split out of FlowNodeRightsGuard, whose class complexity sat over the
 * configured threshold. Behaviour is unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCP\IAppConfig;

/**
 * Reads and stores the administrator's node-type-to-right map.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
 */
class FlowNodeRightsMap {

	/**
	 * The app config key holding the administrator's map.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'flow_node_rights';

	/**
	 * The app id the map is stored under.
	 *
	 * @var string
	 */
	private const APP_ID = 'openregister';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Holds the administrator's map.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The administrator's map of node type to right (null lifts a node's own right).
	 *
	 * A malformed stored map is read as empty, so the nodes' own declarations
	 * apply: the built-in rights cannot be lifted by a broken value.
	 *
	 * @return array<string, string|null>
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	public function read(): array {
		$decoded = json_decode($this->appConfig->getValueString(self::APP_ID, self::CONFIG_KEY, '{}'), true);
		if (is_array($decoded) === false) {
			return [];
		}

		$map = [];
		foreach ($decoded as $type => $right) {
			if (self::isMapEntry(type: $type, right: $right) === true) {
				$map[$type] = $right;
			}
		}

		return $map;
	}//end read()

	/**
	 * Whether a stored map entry is a non-empty node type with a non-empty right or null.
	 *
	 * @param mixed $type  The stored key.
	 * @param mixed $right The stored value.
	 *
	 * @return bool True when the entry is well-formed.
	 */
	private static function isMapEntry(mixed $type, mixed $right): bool {
		return is_string($type) === true && $type !== '' && self::isRightValue(right: $right) === true;
	}//end isMapEntry()

	/**
	 * Whether a stored right is a non-empty string or null (null lifts a node's own right).
	 *
	 * @param mixed $right The stored value.
	 *
	 * @return bool True when well-formed.
	 */
	private static function isRightValue(mixed $right): bool {
		return $right === null || (is_string($right) === true && $right !== '');
	}//end isRightValue()

	/**
	 * Store the administrator's map of node type to right.
	 *
	 * @param array<string, string|null> $map The map.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	public function write(array $map): void {
		$this->appConfig->setValueString(self::APP_ID, self::CONFIG_KEY, (string) json_encode((object) $map, JSON_UNESCAPED_SLASHES));
	}//end write()
}//end class
