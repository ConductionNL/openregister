<?php

/**
 * Tests for the ports of the tag step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\TagPorts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TagPorts::class)]
final class TagPortsTest extends TestCase {

	public function testThePortsHandBackTheObjectPathAndTheRightsCheckTheyWereGiven(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$rights  = $this->createMock(ObjectUpdateRightsInterface::class);

		$ports = new TagPorts(objects: $objects, rights: $rights);

		$this->assertSame($objects, $ports->objects);
		$this->assertSame($rights, $ports->rights);
	}
}//end class
