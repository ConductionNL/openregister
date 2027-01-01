<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\DraftTarget;
use OCA\OpenRegister\Controller\Support\VersionsControllerServices;
use OCA\OpenRegister\Controller\Support\VersionsDraftActions;
use OCA\OpenRegister\Controller\Support\VersionsTarget;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\NewDraft;
use OCA\OpenRegister\Service\Object\DraftPromoter;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The draft actions of the versions endpoints: list, create, show, update and discard.
 */
final class VersionsDraftActionsTest extends TestCase {
	/**
	 * The request parameters the actions see.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	private DraftService&MockObject $drafts;

	private VersionsTarget $target;

	protected function setUp(): void {
		$this->drafts = $this->createMock(DraftService::class);
		$object       = new ObjectEntity();
		$object->setUuid('obj-1');
		$this->target = new VersionsTarget(object: $object, schema: new Schema(), caller: 'alice');
	}

	private function actions(): VersionsDraftActions {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => array_key_exists($key, $this->params) ? $this->params[$key] : $default
		);

		return new VersionsDraftActions(
			services: new VersionsControllerServices(
				drafts: $this->drafts,
				promoter: $this->createMock(DraftPromoter::class),
				links: $this->createMock(AccessLinkServiceInterface::class),
			),
			request: $request,
		);
	}

	private static function draft(string $key = 'd1', ?array $delta = ['title' => 'x', 'status' => 'y']): DraftVersion {
		$draft = new DraftVersion();
		$draft->setDraftKey($key);
		$draft->setName('Concept');
		$draft->setCreatedBy('alice');
		$draft->setBaseVersion('1.0.0');
		$draft->setDelta($delta);
		$draft->setCreated(new DateTime('2026-12-26T10:00:00+00:00'));
		return $draft;
	}

	public function testVisibleListsTheSummaryOfEachDraft(): void {
		$this->drafts->method('visibleDrafts')->willReturn([self::draft(key: 'a'), self::draft(key: 'b', delta: null)]);

		$data = $this->actions()->visible(target: $this->target)->getData();

		$this->assertSame(['a', 'b'], array_column($data['results'], 'key'));
		$this->assertSame(['title', 'status'], $data['results'][0]['changedFields']);
		$this->assertSame([], $data['results'][1]['changedFields']);
		$this->assertSame('2026-12-26T10:00:00+00:00', $data['results'][0]['created']);
		$this->assertNull($data['results'][0]['updated']);
		$this->assertSame('1.0.0', $data['results'][0]['baseVersion']);
	}

	public function testCreateIsRefusedWithoutTheRightToChange(): void {
		$this->drafts->method('mayCreate')->willReturn(false);
		$this->drafts->expects($this->never())->method('create');

		$this->assertSame(403, $this->actions()->create(target: $this->target)->getStatus());
	}

	public function testCreateSavesTheRequestedDraftForTheCaller(): void {
		$this->params = ['key' => 'k1', 'name' => 'Mijn concept', 'object' => ['title' => 'Nieuw']];
		$this->drafts->method('mayCreate')->willReturn(true);
		$this->drafts->expects($this->once())->method('create')
			->with($this->target->object, $this->callback(
				fn (NewDraft $new): bool => $new->key === 'k1' && $new->name === 'Mijn concept'
					&& $new->changes === ['title' => 'Nieuw'] && $new->actor === 'alice'
			))
			->willReturn(self::draft(key: 'k1'));

		$response = $this->actions()->create(target: $this->target);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame('k1', $response->getData()['key']);
	}

	public function testCreateAnswers422WhenTheDraftIsInvalid(): void {
		$this->drafts->method('mayCreate')->willReturn(true);
		$this->drafts->method('create')->willThrowException(new InvalidArgumentException('Key already in use'));

		$response = $this->actions()->create(target: $this->target);

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['error' => 'Key already in use'], $response->getData());
	}

	public function testShowAnswersTheMergedObjectWithItsVersionKey(): void {
		$this->drafts->method('merged')->willReturn(['title' => 'Concepttitel']);

		$data = $this->actions()->show(found: new DraftTarget(draft: self::draft(), target: $this->target), key: 'd1')->getData();

		$this->assertSame(['title' => 'Concepttitel', '@self' => ['id' => 'obj-1', '_version' => 'd1']], $data);
	}

	public function testUpdatePassesOnlyAnArrayOfChanges(): void {
		$this->params = ['object' => 'not-an-array'];
		$this->drafts->expects($this->once())->method('update')
			->with($this->anything(), $this->anything(), [])
			->willReturn(self::draft(key: 'd1'));

		$this->assertSame('d1', $this->actions()->update(found: new DraftTarget(draft: self::draft(), target: $this->target))->getData()['key']);
	}

	public function testDiscardAnswersNoContent(): void {
		$draft = self::draft();
		$this->drafts->expects($this->once())->method('discard')->with($draft, $this->anything());

		$response = $this->actions()->discard(found: new DraftTarget(draft: $draft, target: $this->target));

		$this->assertSame(204, $response->getStatus());
		$this->assertNull($response->getData());
	}
}
