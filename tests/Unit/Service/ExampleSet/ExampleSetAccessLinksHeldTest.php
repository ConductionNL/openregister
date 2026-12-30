<?php

/**
 * ExampleSetAccessLinks: reverting and following a recorded link that is gone,
 * changed or cannot be read, and minting one without a label.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\Core\HeldAccessLinksInterface;
use OCA\OpenRegister\Service\Sharing\HeldAccessLinks;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\AccessLinkMapperInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetActingAs;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRow;
use OCA\OpenRegister\Service\Sharing\AccessLinkMintGuard;
use OCA\OpenRegister\Service\Sharing\AccessLinkService;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCA\OpenRegister\Service\Sharing\DeclaredObjectLinkMint;
use OCA\OpenRegister\Kernel\Contracts\Core\DeclaredObjectLinkMintInterface;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ExampleSetAccessLinks::class)]
#[UsesClass(AccessLink::class)]
#[UsesClass(ExampleSetRow::class)]
#[UsesClass(LinkMintRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkTerms::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sharing\DeclaredObjectLinkMint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sharing\HeldAccessLinks::class)]
final class ExampleSetAccessLinksHeldTest extends TestCase {

	private AccessLinkMapperInterface&MockObject $mapper;

	private ExampleSetActingAs&MockObject $actingAs;

	private AccessLinkService&MockObject $service;

	private AccessLinkMintGuard&MockObject $guard;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mapper   = $this->createMock(AccessLinkMapperInterface::class);
		$this->actingAs = $this->createMock(ExampleSetActingAs::class);
		$this->service  = $this->createMock(AccessLinkService::class);
		$this->guard    = $this->createMock(AccessLinkMintGuard::class);
	}//end setUp()

	/**
	 * The writer over a container serving the doubles.
	 *
	 * @return ExampleSetAccessLinks The writer.
	 */
	private function links(): ExampleSetAccessLinks {
		$served = [
			AccessLinkMapperInterface::class => $this->mapper,
			ExampleSetActingAs::class        => $this->actingAs,
			AccessLinkServiceInterface::class         => $this->service,
			HeldAccessLinksInterface::class => new HeldAccessLinks(mapper: $this->mapper, links: $this->service),
			DeclaredObjectLinkMintInterface::class => new DeclaredObjectLinkMint(guard: $this->guard, links: $this->service),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $served[$id]);

		return new ExampleSetAccessLinks(container: $container);
	}//end links()

	/**
	 * A stored link.
	 *
	 * @param string $uuid Its uuid.
	 *
	 * @return AccessLink The link.
	 */
	private function link(string $uuid): AccessLink {
		$link = new AccessLink();
		$link->setId(4);
		$link->setUuid($uuid);

		return $link;
	}//end link()

	/**
	 * A recorded link that is now another link counts as removed and is not deleted.
	 *
	 * @return void
	 */
	public function testRevertingALinkWhoseIdNowHoldsAnotherLinkDeletesNothing(): void {
		$this->actingAs->method('refusal')->willReturn('');
		$this->mapper->expects($this->once())->method('findById')->with(4)->willReturn($this->link(uuid: 'someone-else'));
		$this->mapper->expects($this->never())->method('delete');

		$this->assertSame('removed', $this->links()->revert(['id' => 4, 'uuid' => 'mine']));
	}//end testRevertingALinkWhoseIdNowHoldsAnotherLinkDeletesNothing()

	/**
	 * A delete that throws leaves the revert failed.
	 *
	 * @return void
	 */
	public function testRevertingALinkWhoseDeleteThrowsFails(): void {
		$link = $this->link(uuid: 'mine');
		$this->actingAs->method('refusal')->willReturn('');
		$this->mapper->method('findById')->willReturn($link);
		$this->mapper->expects($this->once())->method('delete')->with($link)->willThrowException(new RuntimeException('locked'));

		$this->assertSame('failed', $this->links()->revert(['id' => 4, 'uuid' => 'mine']));
	}//end testRevertingALinkWhoseDeleteThrowsFails()

	/**
	 * A recorded link that cannot be read is no placeholder, and counts as lost.
	 *
	 * @return void
	 */
	public function testAnUnreadableRecordedLinkGivesNoPlaceholderAndIsLost(): void {
		$this->mapper->method('findById')->willThrowException(new RuntimeException('db down'));
		$this->service->expects($this->never())->method('linkUrl');

		$links    = $this->links();
		$fragment = ['app' => 'pipelinq', 'accessLinks' => [['key' => 'buren']]];
		$record   = ['accessLinks' => ['pipelinq/buren' => ['id' => 4, 'uuid' => 'mine']]];

		$this->assertSame([], $links->placeholders(fragment: $fragment, record: $record));
		$this->assertTrue($links->lost(['id' => 4, 'uuid' => 'mine']));
	}//end testAnUnreadableRecordedLinkGivesNoPlaceholderAndIsLost()

	/**
	 * A row without a label mints a link with no label, as the row's creator.
	 *
	 * @return void
	 */
	public function testARowWithoutLabelMintsAnUnlabelledLink(): void {
		$this->actingAs->expects($this->once())->method('run')
			->with('anna', $this->isType('callable'))
			->willReturnCallback(static fn (string $uid, callable $operation): mixed => $operation());
		$this->guard->method('mayMint')->willReturn(true);
		$this->service->expects($this->once())->method('mint')->with(
			$this->callback(
				static fn (LinkMintRequest $request): bool => $request->minter === 'anna'
					&& $request->subjectId === 'o-1'
					&& $request->terms->label === null
					&& $request->terms->capabilities === ['read']
			)
		)->willReturn(['id' => 9, 'uuid' => 'link-9']);

		$made = $this->links()->write(
			new ExampleSetRow(app: 'pipelinq', key: 'buren', data: ['object' => 'o-1', 'createdBy' => 'anna', 'expiresAt' => '+7 days', 'capabilities' => ['read']])
		);

		$this->assertSame(['error' => '', 'entry' => ['id' => 9, 'uuid' => 'link-9', 'object' => 'o-1']], $made);
	}//end testARowWithoutLabelMintsAnUnlabelledLink()
}//end class
