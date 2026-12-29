<?php

/**
 * The config vocabulary FlowStateNode reads from flow-state-config-keys.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Support\NameList;
use PHPUnit\Framework\TestCase;

/**
 * @spec exclude refactor: the vocabulary moved out of FlowStateNode unchanged, no capability of its own
 */
final class FlowStateConfigKeysFileTest extends TestCase {
	private const FILE = __DIR__ . '/../../../../../lib/Service/Flow/Nodes/flow-state-config-keys.json';

	public function testTheFileHoldsTheVocabularyTheNodeUsedToDeclare(): void {
		$this->assertSame(
			['operation', 'key', 'as', 'default', 'value', 'from', 'record', 'slots', 'capacity', 'leaseSeconds', 'holder', 'slot'],
			NameList::read(file: self::FILE)
		);
	}

	public function testEveryConfigKeyTheNodeReadsIsInTheVocabulary(): void {
		$source = (string)file_get_contents(__DIR__ . '/../../../../../lib/Service/Flow/Nodes/FlowStateNode.php');
		preg_match_all("/\\\$config\\['([A-Za-z]+)'\\]/", $source, $found);

		$this->assertNotEmpty($found[1]);
		$this->assertSame([], array_values(array_diff(array_unique($found[1]), NameList::read(file: self::FILE))));
	}
}
