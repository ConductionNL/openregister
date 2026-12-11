<?php

/**
 * TextBlockWithdrawTest
 *
 * Direct tests of TextBlockService::withdrawBlock(): a block is found under
 * the slug it was declared with, whatever case or spacing the caller used,
 * deleted, and a missing block is reported as nothing withdrawn.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

use OCA\OpenRegister\Notifications\Db\TextBlock;
use OCA\OpenRegister\Notifications\Db\TextBlockMapper;
use OCA\OpenRegister\Notifications\Service\PrincipalDirectory;
use OCA\OpenRegister\Notifications\Service\Timeline\TextBlockService;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Blocks withdrawn by {@see TextBlockService::withdrawBlock()}.
 */
class TextBlockWithdrawTest extends TestCase {

	/**
	 * The stored blocks, by their stored (lower-case, trimmed) slug.
	 *
	 * @var array<string, TextBlock>
	 */
	private array $stored = [];

	/**
	 * The blocks the mapper was asked to delete.
	 *
	 * @var list<TextBlock>
	 */
	private array $deleted = [];

	/**
	 * Slugs the mapper was asked for.
	 *
	 * @var list<string>
	 */
	private array $looked = [];

	/**
	 * A service over a mapper that matches slugs exactly, as the database does.
	 *
	 * @return TextBlockService
	 */
	private function service(): TextBlockService {
		/** @var TextBlockMapper&MockObject $blocks */
		$blocks = $this->createMock(TextBlockMapper::class);
		$blocks->method('findBySlug')->willReturnCallback(
			function (string $slug): ?TextBlock {
				$this->looked[] = $slug;
				return ($this->stored[$slug] ?? null);
			}
		);
		$blocks->method('delete')->willReturnCallback(
			function (TextBlock $block): TextBlock {
				$this->deleted[] = $block;
				return $block;
			}
		);

		return new TextBlockService(
			blocks: $blocks,
			principals: new PrincipalDirectory(
				$this->createMock(IUserManager::class),
				$this->createMock(IGroupManager::class),
				$this->createMock(IUserSession::class)
			)
		);
	}//end service()

	/**
	 * Store a block under its slug.
	 *
	 * @param string $slug The stored slug.
	 *
	 * @return TextBlock
	 */
	private function store(string $slug): TextBlock {
		$block = new TextBlock();
		$block->setSlug($slug);
		$block->setBody('Uw aanvraag is ontvangen.');
		$this->stored[$slug] = $block;

		return $block;
	}//end store()

	/**
	 * An administered block is deleted and reported as withdrawn.
	 *
	 * @return void
	 */
	public function testAnAdministeredBlockIsWithdrawn(): void {
		$block = $this->store('ontvangstbevestiging');

		$this->assertTrue($this->service()->withdrawBlock(slug: 'ontvangstbevestiging'));
		$this->assertSame([$block], $this->deleted);
	}//end testAnAdministeredBlockIsWithdrawn()

	/**
	 * A block nobody administered is reported as nothing withdrawn, and nothing is deleted.
	 *
	 * @return void
	 */
	public function testAMissingBlockIsNotWithdrawn(): void {
		$this->store('ontvangstbevestiging');

		$this->assertFalse($this->service()->withdrawBlock(slug: 'afwijzing'));
		$this->assertSame([], $this->deleted);
	}//end testAMissingBlockIsNotWithdrawn()

	/**
	 * The slug the block was declared with withdraws it: declaring lower-cases and trims it,
	 * so withdrawing does the same before the exact lookup.
	 *
	 * @return void
	 */
	public function testTheDeclaredSpellingWithdrawsTheBlock(): void {
		$block = $this->store('afwijzing');

		$this->assertTrue($this->service()->withdrawBlock(slug: '  Afwijzing '));
		$this->assertSame(['afwijzing'], $this->looked);
		$this->assertSame([$block], $this->deleted);
	}//end testTheDeclaredSpellingWithdrawsTheBlock()
}//end class
