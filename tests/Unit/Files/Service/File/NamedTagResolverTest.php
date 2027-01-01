<?php

/**
 * NamedTagResolver tests.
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
use OCA\OpenRegister\Files\Service\File\FileOwnershipHandlerInterface;
use OCA\OpenRegister\Files\Service\File\NamedTagResolver;
use OCA\OpenRegister\Files\Service\File\TagCaller;
use OCP\IUser;
use OCP\IUserSession;
use OCP\SystemTag\ISystemTag;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\TagAlreadyExistsException;
use OCP\SystemTag\TagNotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A tag is found by its exact name or created; a raced creation is found
 * again, and a new internal tag is created hidden.
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\NamedTagResolver::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\TagCaller::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\TagColour::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\InternalTagHider::class)]
class NamedTagResolverTest extends TestCase {

	/**
	 * A tag stub.
	 *
	 * @param string $name  The tag name.
	 * @param string $color The colour, empty for none.
	 *
	 * @return ISystemTag The stub.
	 */
	private function tag(string $name, string $color = ''): ISystemTag {
		$tag = $this->createMock(ISystemTag::class);
		$tag->method('getId')->willReturn('3');
		$tag->method('getName')->willReturn($name);
		$tag->method('getColor')->willReturn($color);

		return $tag;
	}//end tag()

	/**
	 * A resolver over this manager, for a signed-in caller.
	 *
	 * @param ISystemTagManager $manager The tag manager.
	 *
	 * @return NamedTagResolver The resolver.
	 */
	private function resolver(ISystemTagManager $manager): NamedTagResolver {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$caller = new TagCaller(
			userSession: $session,
			systemTagManager: $manager,
			fileAccount: $this->createMock(FileOwnershipHandlerInterface::class)
		);

		return new NamedTagResolver(systemTagManager: $manager, logger: $this->createMock(LoggerInterface::class), caller: $caller);
	}//end resolver()

	/**
	 * A manager whose exact lookup answers from these tags, keyed by name and flag pair.
	 *
	 * @param array<string, ISystemTag> $known Tags keyed `name|visible|assignable` (1 or 0).
	 * @param array<int, string>        $asked Receives every lookup made, in order.
	 *
	 * @return ISystemTagManager&\PHPUnit\Framework\MockObject\MockObject The manager.
	 */
	private function manager(array &$known, array &$asked = []): ISystemTagManager {
		$manager = $this->createMock(ISystemTagManager::class);
		$manager->expects($this->never())->method('getAllTags');
		$manager->method('getTag')->willReturnCallback(
			static function (string $tagName, bool $userVisible, bool $userAssignable) use (&$known, &$asked): ISystemTag {
				$key = $tagName . '|' . (int)$userVisible . '|' . (int)$userAssignable;
				$asked[] = $key;
				return $known[$key] ?? throw new TagNotFoundException('none');
			}
		);

		return $manager;
	}//end manager()

	/**
	 * Only the tag with exactly the name is found; nothing is created.
	 *
	 * @return void
	 */
	public function testTheTagWithTheExactNameIsFound(): void {
		$wanted = $this->tag(name: 'invoice');
		$known = ['invoice|1|1' => $wanted, 'invoices|1|1' => $this->tag(name: 'invoices')];
		$manager = $this->manager(known: $known);
		$manager->expects($this->never())->method('createTag');

		$this->assertSame($wanted, $this->resolver(manager: $manager)->findOrCreate(tagName: 'invoice'));
	}//end testTheTagWithTheExactNameIsFound()

	/**
	 * A missing user tag is created visible and assignable, and a missing internal tag hidden.
	 *
	 * @return void
	 */
	public function testAMissingTagIsCreatedHiddenOnlyWhenInternal(): void {
		$created = [];
		$known = [];
		$manager = $this->manager(known: $known);
		$manager->method('createTag')->willReturnCallback(
			function (string $tagName, bool $userVisible, bool $userAssignable) use (&$created): ISystemTag {
				$created[$tagName] = [$userVisible, $userAssignable];
				return $this->tag(name: $tagName);
			}
		);

		$resolver = $this->resolver(manager: $manager);
		$resolver->findOrCreate(tagName: 'invoice');
		$resolver->findOrCreate(tagName: 'object:abc');

		$this->assertSame(['invoice' => [true, true], 'object:abc' => [false, false]], $created);
	}//end testAMissingTagIsCreatedHiddenOnlyWhenInternal()

	/**
	 * A tag created meanwhile by someone else is looked up again.
	 *
	 * @return void
	 */
	public function testATagThatAlreadyExistsIsFoundAgain(): void {
		$raced = $this->tag(name: 'invoice');
		$known = [];
		$manager = $this->manager(known: $known);
		$manager->method('createTag')->willReturnCallback(
			static function () use (&$known, $raced): ISystemTag {
				$known['invoice|1|1'] = $raced;
				throw new TagAlreadyExistsException('exists');
			}
		);

		$this->assertSame($raced, $this->resolver(manager: $manager)->findOrCreate(tagName: 'invoice'));
	}//end testATagThatAlreadyExistsIsFoundAgain()

	/**
	 * A tag that exists by Nextcloud's word but cannot be found is an error.
	 *
	 * @return void
	 */
	public function testATagThatExistsButCannotBeFoundFails(): void {
		$known = [];
		$manager = $this->manager(known: $known);
		$manager->method('createTag')->willThrowException(new TagAlreadyExistsException('exists'));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Tag exists but could not be found: invoice');
		$this->resolver(manager: $manager)->findOrCreate(tagName: 'invoice');
	}//end testATagThatExistsButCannotBeFoundFails()

	/**
	 * A tag without a colour gets the requested one; a coloured tag keeps its own.
	 *
	 * @return void
	 */
	public function testOnlyAnUncolouredTagIsColoured(): void {
		$known = ['a|1|1' => $this->tag(name: 'a'), 'b|1|1' => $this->tag(name: 'b', color: '00ff00')];
		$manager = $this->manager(known: $known);
		$manager->expects($this->once())->method('updateTag')->with('3', 'a', $this->anything(), $this->anything(), 'ff0000');

		$resolver = $this->resolver(manager: $manager);
		$resolver->findOrCreate(tagName: 'a', color: 'ff0000');
		$resolver->findOrCreate(tagName: 'b', color: 'ff0000');
	}//end testOnlyAnUncolouredTagIsColoured()

	/**
	 * An object tag is looked up hidden first, then under every other flag pair, and an
	 * exposed one is still found, so no duplicate is created next to it.
	 *
	 * @return void
	 */
	public function testAnObjectTagIsLookedUpHiddenFirstAndFoundUnderAnyFlags(): void {
		$asked = [];
		$known = [];
		$manager = $this->manager(known: $known, asked: $asked);
		$manager->method('createTag')->willReturnCallback(fn (string $tagName): ISystemTag => $this->tag(name: $tagName));
		$this->resolver(manager: $manager)->findOrCreate(tagName: 'object:new');
		$this->assertSame(['object:new|0|0', 'object:new|1|1', 'object:new|1|0', 'object:new|0|1'], $asked);

		$exposed = $this->tag(name: 'object:old');
		$known = ['object:old|1|0' => $exposed];
		$found = $this->manager(known: $known);
		$found->expects($this->never())->method('createTag');
		$this->assertSame('object:old', $this->resolver(manager: $found)->findOrCreate(tagName: 'object:old')->getName());
	}//end testAnObjectTagIsLookedUpHiddenFirstAndFoundUnderAnyFlags()
}//end class
