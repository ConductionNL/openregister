<?php

/**
 * DraftFinder answers the draft-version operations of the Core drafts port by delegating, unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use LogicException;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\DraftFinder;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Kernel\Contracts\Value\NewDraft;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Same arguments in, same result or failure out; a hand-built finder refuses instead of guessing.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\DraftFinder::class)]
#[CoversTrait(\OCA\OpenRegister\Service\Object\DraftFinderLifecycle::class)]
#[UsesClass(\OCA\OpenRegister\Db\DraftVersion::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NewDraft::class)]
final class DraftFinderDraftVersionsTest extends TestCase {

	/**
	 * The draft service the finder delegates to.
	 *
	 * @var DraftService&MockObject
	 */
	private DraftService&MockObject $versions;

	/**
	 * The draft-version mapper the finder delegates to.
	 *
	 * @var DraftVersionMapper&MockObject
	 */
	private DraftVersionMapper&MockObject $rows;

	/**
	 * The finder under test.
	 *
	 * @var DraftFinder
	 */
	private DraftFinder $finder;

	protected function setUp(): void {
		$this->versions = $this->createMock(DraftService::class);
		$this->rows     = $this->createMock(DraftVersionMapper::class);
		$this->finder   = new DraftFinder(
			objects: $this->createMock(ObjectOperationsInterface::class),
			versions: $this->versions,
			versionRows: $this->rows
		);
	}

	public function testItIsTheDraftsPort(): void {
		$this->assertInstanceOf(ObjectDraftsInterface::class, $this->finder);
	}

	public function testDraftVersionsOfListsWhatTheMapperFindsForTheObject(): void {
		$found = [new DraftVersion(), new DraftVersion()];
		$this->rows->expects($this->once())->method('findForObject')->with('obj-1')->willReturn($found);

		$this->assertSame($found, $this->finder->draftVersionsOf(objectUuid: 'obj-1'));
	}

	public function testCreateDraftVersionCreatesThroughTheServiceWithTheSameArguments(): void {
		$object  = new ObjectEntity();
		$created = new DraftVersion();
		$this->versions->expects($this->once())->method('create')
			->with($this->identicalTo($object), new NewDraft(key: 'pending-1', name: 'chain', changes: ['title' => 'b'], actor: 'alice'))
			->willReturn($created);

		$result = $this->finder->createDraftVersion(object: $object, new: new NewDraft(key: 'pending-1', name: 'chain', changes: ['title' => 'b'], actor: 'alice'));

		$this->assertSame($created, $result);
	}

	public function testACreateRefusalReachesTheCallerUnchanged(): void {
		$this->versions->method('create')->willThrowException(new RuntimeException('duplicate key'));

		$this->expectExceptionMessage('duplicate key');
		$this->finder->createDraftVersion(object: new ObjectEntity(), new: new NewDraft(key: 'k', name: '', changes: [], actor: ''));
	}

	public function testMergedDraftVersionIsTheServicesMerge(): void {
		$object = new ObjectEntity();
		$draft  = new DraftVersion();
		$this->versions->expects($this->once())->method('merged')->with($this->identicalTo($object), $this->identicalTo($draft))->willReturn(['a' => 1]);

		$this->assertSame(['a' => 1], $this->finder->mergedDraftVersion(object: $object, draft: $draft));
	}

	public function testDeleteDraftVersionDeletesThroughTheMapper(): void {
		$draft = new DraftVersion();
		$this->rows->expects($this->once())->method('delete')->with($this->identicalTo($draft))->willReturn($draft);

		$this->finder->deleteDraftVersion(draft: $draft);
	}

	public function testAFinderBuiltWithoutTheServiceRefusesADraftVersionWrite(): void {
		$finder = new DraftFinder(objects: $this->createMock(ObjectOperationsInterface::class));

		$this->expectException(LogicException::class);
		$finder->createDraftVersion(object: new ObjectEntity(), new: new NewDraft(key: 'k', name: '', changes: [], actor: ''));
	}

	public function testAFinderBuiltWithoutTheMapperRefusesADraftVersionRead(): void {
		$finder = new DraftFinder(objects: $this->createMock(ObjectOperationsInterface::class), versions: $this->versions);

		$this->expectException(LogicException::class);
		$finder->draftVersionsOf(objectUuid: 'obj-1');
	}
}
