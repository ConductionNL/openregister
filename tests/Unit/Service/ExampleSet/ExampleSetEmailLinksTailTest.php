<?php

/**
 * ExampleSetEmailLinksTailTest: a seeded mail link whose seeds cannot be read, and an update that writes afresh.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-link-mail-to-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectLinkSeedsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * ExampleSetEmailLinks::lost() and the default ExampleSetEngineRows::update().
 */
#[CoversClass(ExampleSetEmailLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRow::class)]
#[CoversClass(ExampleSetEngineRows::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowObjects::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentInstall::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDateRefusals::class)]
class ExampleSetEmailLinksTailTest extends TestCase {

	/**
	 * A link whose seeds cannot be read counts as lost; one still seeded does not.
	 *
	 * @return void
	 */
	public function testALinkWhoseSeedsCannotBeReadIsLost(): void {
		$broken = $this->createMock(ContainerInterface::class);
		$broken->method('get')->willThrowException(new RuntimeException('no seeds'));
		$this->assertTrue((new ExampleSetEmailLinks(container: $broken))->lost(entry: ['id' => 4]));

		$seeds = $this->createMock(ObjectLinkSeedsInterface::class);
		$seeds->expects($this->once())->method('isSeeded')->with('email', '4')->willReturn(true);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectLinkSeedsInterface::class)->willReturn($seeds);
		$this->assertFalse((new ExampleSetEmailLinks(container: $container))->lost(entry: ['id' => 4]));
	}//end testALinkWhoseSeedsCannotBeReadIsLost()

	/**
	 * An update of a held link writes the row afresh, so a row naming no object is refused like a write.
	 *
	 * @return void
	 */
	public function testAnUpdateWritesTheRowAfresh(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('find');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		$result = (new ExampleSetEmailLinks(container: $container))->update(
			entry: ['id' => 4],
			row: new ExampleSetRow(app: 'procest', key: 'mail-1', data: ['object' => ' '])
		);

		$this->assertSame(['error' => 'no object " " to link the mail to', 'entry' => null], $result);
	}//end testAnUpdateWritesTheRowAfresh()
}//end class
