<?php

/**
 * Tests for matching an imported flow to one of the caller's flows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Service\Flow\FlowIdentity;
use OCA\OpenRegister\Service\Flow\FlowImportMatcher;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * An imported flow matches by uuid first, then by app and slug in the caller's organisation;
 * a new flow keeps a free exported uuid; app and slug default the way a create does.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-import-matches-a-flow-by-uuid-then-by-app-and-slug
 */
#[CoversClass(FlowImportMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
final class FlowImportMatcherTest extends TestCase {

	private const UUID = '0a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';

	/**
	 * The flow service.
	 *
	 * @var FlowService&MockObject
	 */
	private FlowService&MockObject $flows;

	/**
	 * The flow identity lookups.
	 *
	 * @var FlowIdentity&MockObject
	 */
	private FlowIdentity&MockObject $identity;

	/**
	 * The matcher under test.
	 *
	 * @var FlowImportMatcher
	 */
	private FlowImportMatcher $matcher;

	/**
	 * Build the matcher over mocked lookups, in organisation org-1.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->flows    = $this->createMock(FlowService::class);
		$this->identity = $this->createMock(FlowIdentity::class);
		$this->flows->method('activeOrganisation')->willReturn('org-1');
		$this->matcher = new FlowImportMatcher(flows: $this->flows, identity: $this->identity);
	}//end setUp()

	/**
	 * A flow with a uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return Flow The flow.
	 */
	private static function flow(string $uuid): Flow {
		$flow = new Flow();
		$flow->setUuid($uuid);

		return $flow;
	}//end flow()

	/**
	 * Let the caller see exactly these flows by uuid.
	 *
	 * @param array<string, Flow> $visible The visible flows by uuid.
	 *
	 * @return void
	 */
	private function seeing(array $visible): void {
		$this->flows->method('find')->willReturnCallback(
			static function (string $uuid) use ($visible): Flow {
				if (isset($visible[$uuid]) === false) {
					throw new DoesNotExistException('no flow ' . $uuid);
				}

				return $visible[$uuid];
			}
		);
	}//end seeing()

	/**
	 * A uuid of a flow the caller can see matches by uuid, without a slug lookup.
	 *
	 * @return void
	 */
	public function testAVisibleUuidMatchesByUuid(): void {
		$flow = self::flow(uuid: self::UUID);
		$this->seeing([self::UUID => $flow]);
		$this->identity->expects($this->never())->method('findBySlug');

		self::assertSame([$flow, 'uuid'], $this->matcher->match(['uuid' => ' ' . self::UUID . ' '], 'intake', 'myapp'));
	}//end testAVisibleUuidMatchesByUuid()

	/**
	 * A uuid the caller cannot see falls through to the slug, which matches the caller's flow holding it.
	 *
	 * @return void
	 */
	public function testAnInvisibleUuidFallsThroughToTheSlug(): void {
		$holder = self::flow(uuid: 'holder-uuid');
		$this->seeing(['holder-uuid' => $holder]);
		$this->identity->expects($this->once())->method('findBySlug')
			->with(new FlowSelection(app: 'myapp', organisation: 'org-1', slug: 'intake'))
			->willReturn($holder);

		self::assertSame([$holder, 'slug'], $this->matcher->match(['uuid' => self::UUID], 'intake', 'myapp'));
	}//end testAnInvisibleUuidFallsThroughToTheSlug()

	/**
	 * No slug holder, an empty slug, or no active organisation matches nothing.
	 *
	 * @return void
	 */
	public function testNoHolderEmptySlugOrNoOrganisationMatchesNothing(): void {
		$this->seeing([]);
		$this->identity->method('findBySlug')->willReturn(null);

		self::assertSame([null, ''], $this->matcher->match([], 'intake', 'myapp'));

		$flows = $this->createMock(FlowService::class);
		$flows->method('activeOrganisation')->willReturn(null);
		$identity = $this->createMock(FlowIdentity::class);
		$identity->expects($this->never())->method('findBySlug');
		self::assertSame([null, ''], (new FlowImportMatcher(flows: $flows, identity: $identity))->match([], 'intake', 'myapp'));
	}//end testNoHolderEmptySlugOrNoOrganisationMatchesNothing()

	/**
	 * An entry without uuid or slug is never looked up by slug and matches nothing.
	 *
	 * @return void
	 */
	public function testAnEmptySlugIsNeverLookedUp(): void {
		$this->identity->expects($this->never())->method('findBySlug');

		self::assertSame([null, ''], $this->matcher->match([], '', 'myapp'));
	}//end testAnEmptySlugIsNeverLookedUp()

	/**
	 * A slug held by a flow of the organisation that the caller cannot see is refused, naming the slug.
	 *
	 * @return void
	 */
	public function testASlugHeldByAnInvisibleFlowIsRefused(): void {
		$this->seeing([]);
		$this->identity->method('findBySlug')->willReturn(self::flow(uuid: 'hidden-uuid'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Flow slug "intake" is held by a flow in this organisation that you cannot see.');

		$this->matcher->match([], 'intake', 'myapp');
	}//end testASlugHeldByAnInvisibleFlowIsRefused()

	/**
	 * A free exported uuid is kept, lower-cased; a taken one, a non-uuid or none gets a new uuid (null).
	 *
	 * @return void
	 */
	public function testCreatableUuidKeepsOnlyAFreeExportedUuid(): void {
		$this->identity->method('uuidTaken')->willReturnCallback(static fn (string $uuid): bool => $uuid === 'ffffffff-ffff-4fff-8fff-ffffffffffff');

		self::assertSame(self::UUID, $this->matcher->creatableUuid(['uuid' => strtoupper(self::UUID)]));
		self::assertNull($this->matcher->creatableUuid(['uuid' => 'FFFFFFFF-FFFF-4FFF-8FFF-FFFFFFFFFFFF']));
		self::assertNull($this->matcher->creatableUuid(['uuid' => 'not-a-uuid']));
		self::assertNull($this->matcher->creatableUuid([]));
	}//end testCreatableUuidKeepsOnlyAFreeExportedUuid()

	/**
	 * The app defaults to openregister when it is absent or blank.
	 *
	 * @return void
	 */
	public function testAppOfDefaultsToOpenRegister(): void {
		self::assertSame('myapp', $this->matcher->appOf(['app' => ' myapp ']));
		self::assertSame('openregister', $this->matcher->appOf(['app' => '  ']));
		self::assertSame('openregister', $this->matcher->appOf([]));
	}//end testAppOfDefaultsToOpenRegister()

	/**
	 * The slug is the entry's own, slugified, or else one derived from its name.
	 *
	 * @return void
	 */
	public function testSlugOfUsesTheSlugOrElseTheName(): void {
		self::assertSame('case-intake', $this->matcher->slugOf(['slug' => 'Case Intake!', 'name' => 'Other']));
		self::assertSame('new-permit-flow', $this->matcher->slugOf(['slug' => '--', 'name' => 'New permit flow']));
		self::assertSame('', $this->matcher->slugOf([]));
	}//end testSlugOfUsesTheSlugOrElseTheName()
}//end class
