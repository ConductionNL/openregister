<?php

/**
 * ObjectWriteMappingLevel: a level's dotted paths and the level a nested map opens.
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteMappingLevel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteMappingLevel::class)]
class ObjectWriteMappingLevelTest extends TestCase {

	/**
	 * At the top level a key's path is the key itself.
	 *
	 * @return void
	 */
	public function testTheTopLevelPathIsTheKey(): void {
		$level = new ObjectWriteMappingLevel(fields: ['name' => '{{answers.name}}']);

		$this->assertSame('', $level->prefix);
		$this->assertSame('name', $level->pathOf(key: 'name'));
		$this->assertSame('3', $level->pathOf(key: 3));
	}//end testTheTopLevelPathIsTheKey()

	/**
	 * A nested map opens a level under its key's path, two levels deep as well.
	 *
	 * @return void
	 */
	public function testANestedLevelSitsUnderItsKeysPath(): void {
		$street = ['name' => '{{answers.street}}'];
		$level  = (new ObjectWriteMappingLevel(fields: ['address' => ['street' => $street]]))
			->under(key: 'address', fields: ['street' => $street]);

		$this->assertSame(['street' => $street], $level->fields);
		$this->assertSame('address.street', $level->pathOf(key: 'street'));
		$this->assertSame('address.street.name', $level->under(key: 'street', fields: $street)->pathOf(key: 'name'));
	}//end testANestedLevelSitsUnderItsKeysPath()
}//end class
