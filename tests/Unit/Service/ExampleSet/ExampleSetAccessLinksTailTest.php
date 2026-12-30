<?php

/**
 * ExampleSetAccessLinksTailTest: a recorded link whose id now holds a different link.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\Core\HeldAccessLinksInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCA\OpenRegister\Service\Sharing\HeldAccessLinks;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\AccessLinkMapperInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * ExampleSetAccessLinks::lost() matches a link by id AND uuid.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ExampleSetAccessLinks::class)]
#[UsesClass(\OCA\OpenRegister\Db\AccessLink::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sharing\HeldAccessLinks::class)]
class ExampleSetAccessLinksTailTest extends TestCase {

	/**
	 * The set's link under that id, or a different link that reused the id.
	 *
	 * @param string $uuid The uuid the stored link carries.
	 *
	 * @return ExampleSetAccessLinks
	 */
	private function links(string $uuid): ExampleSetAccessLinks {
		$link = new AccessLink();
		$link->setUuid($uuid);
		$mapper = $this->createMock(AccessLinkMapperInterface::class);
		$mapper->method('findById')->with(12)->willReturn($link);
		$container = $this->createMock(ContainerInterface::class);
		$held      = new HeldAccessLinks(mapper: $mapper, links: $this->createMock(originalClassName: AccessLinkServiceInterface::class));
		$container->method('get')->with(HeldAccessLinksInterface::class)->willReturn($held);

		return new ExampleSetAccessLinks(container: $container);
	}//end links()

	/**
	 * A link under the recorded id but with another uuid is not the set's link, so the set's link is lost.
	 *
	 * @return void
	 */
	public function testAnotherLinkUnderTheRecordedIdMeansTheLinkIsLost(): void {
		$this->assertTrue($this->links(uuid: 'someone-elses')->lost(entry: ['id' => 12, 'uuid' => 'link-uuid']));
		$this->assertFalse($this->links(uuid: 'link-uuid')->lost(entry: ['id' => 12, 'uuid' => 'link-uuid']));
	}//end testAnotherLinkUnderTheRecordedIdMeansTheLinkIsLost()
}//end class
