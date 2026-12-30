<?php

/**
 * InternalTagHider tests.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use Exception;
use OCA\OpenRegister\Files\Service\File\InternalTagHider;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An internal `object:` tag users can still see or assign is hidden; any
 * other tag is left alone, and a refused update is logged, not thrown.
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\InternalTagHider::class)]
class InternalTagHiderTest extends TestCase {

	/**
	 * A tag stub.
	 *
	 * @param string $name       The tag name.
	 * @param bool   $visible    Whether users see it.
	 * @param bool   $assignable Whether users can assign it.
	 *
	 * @return ISystemTag The stub.
	 */
	private function tag(string $name, bool $visible, bool $assignable): ISystemTag {
		$tag = $this->createMock(ISystemTag::class);
		$tag->method('getId')->willReturn('7');
		$tag->method('getName')->willReturn($name);
		$tag->method('isUserVisible')->willReturn($visible);
		$tag->method('isUserAssignable')->willReturn($assignable);
		$tag->method('getColor')->willReturn('ff0000');

		return $tag;
	}//end tag()

	/**
	 * A visible internal tag is stored invisible and not assignable, keeping its name and colour.
	 *
	 * @return void
	 */
	public function testAVisibleObjectTagIsHidden(): void {
		$manager = $this->createMock(ISystemTagManager::class);
		$manager->expects($this->once())->method('updateTag')->with('7', 'object:abc', false, false, 'ff0000');
		$tag = $this->tag(name: 'object:abc', visible: true, assignable: false);

		$hider = new InternalTagHider(systemTagManager: $manager, logger: $this->createMock(LoggerInterface::class));

		$this->assertSame($tag, $hider->hideIfExposed(tag: $tag));
	}//end testAVisibleObjectTagIsHidden()

	/**
	 * An assignable internal tag that users cannot see is hidden as well.
	 *
	 * @return void
	 */
	public function testAnAssignableObjectTagIsHidden(): void {
		$manager = $this->createMock(ISystemTagManager::class);
		$manager->expects($this->once())->method('updateTag');

		$hider = new InternalTagHider(systemTagManager: $manager, logger: $this->createMock(LoggerInterface::class));
		$hider->hideIfExposed(tag: $this->tag(name: 'object:abc', visible: false, assignable: true));
	}//end testAnAssignableObjectTagIsHidden()

	/**
	 * An internal tag that is already hidden, and a user's own tag, are not updated.
	 *
	 * @return void
	 */
	public function testAHiddenObjectTagAndAUserTagAreLeftAlone(): void {
		$manager = $this->createMock(ISystemTagManager::class);
		$manager->expects($this->never())->method('updateTag');

		$hider = new InternalTagHider(systemTagManager: $manager, logger: $this->createMock(LoggerInterface::class));
		$hider->hideIfExposed(tag: $this->tag(name: 'object:abc', visible: false, assignable: false));
		$hider->hideIfExposed(tag: $this->tag(name: 'invoice', visible: true, assignable: true));
	}//end testAHiddenObjectTagAndAUserTagAreLeftAlone()

	/**
	 * A refused update is logged as a warning and the tag is still returned.
	 *
	 * @return void
	 */
	public function testARefusedUpdateIsLoggedAndTheTagStillUsed(): void {
		$manager = $this->createMock(ISystemTagManager::class);
		$manager->method('updateTag')->willThrowException(new Exception('read only'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Could not hide the internal tag object:abc: read only')
		);
		$tag = $this->tag(name: 'object:abc', visible: true, assignable: true);

		$hider = new InternalTagHider(systemTagManager: $manager, logger: $logger);

		$this->assertSame($tag, $hider->hideIfExposed(tag: $tag));
	}//end testARefusedUpdateIsLoggedAndTheTagStillUsed()
}//end class
