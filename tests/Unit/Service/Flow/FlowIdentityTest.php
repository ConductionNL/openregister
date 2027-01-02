<?php

/**
 * Tests for FlowIdentity: the uuid a create may name and the slug unique per app.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowColumns;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowIdentity;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * Uuid and slug rules of a flow's identity.
 */
class FlowIdentityTest extends TestCase {

	private const UUID = '0f8fad5b-d9cb-469f-a165-70867728950e';

	/**
	 * A flow in organisation `org-1`, app `integriq`.
	 *
	 * @param string      $uuid The uuid.
	 * @param string|null $slug The slug.
	 * @param string      $name The name.
	 *
	 * @return Flow
	 */
	private static function flow(string $uuid, ?string $slug, string $name='Sync issues'): Flow {
		$flow = new Flow();
		$flow->setUuid($uuid);
		$flow->setApp('integriq');
		$flow->setOrganisation('org-1');
		$flow->setSlug($slug);
		$flow->setName($name);

		return $flow;
	}//end flow()

	/**
	 * A mapper whose slug lookup answers the flows holding each slug.
	 *
	 * @param array<string, list<Flow>> $holders Flows by slug.
	 *
	 * @return FlowMapperInterface
	 */
	private function mapperWithSlugs(array $holders): FlowMapperInterface {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->method('findAllFlows')->willReturnCallback(
			function (FlowSelection $selection) use ($holders): array {
				$this->assertSame('org-1', $selection->organisation);
				$this->assertSame('integriq', $selection->app);
				return ($holders[(string)$selection->slug] ?? []);
			}
		);

		return $mapper;
	}//end mapperWithSlugs()

	/**
	 * Slugify keeps lowercase letters, digits and single dashes.
	 *
	 * @return void
	 */
	public function testSlugifyNormalises(): void {
		$this->assertSame('jira-issues-tasks', FlowIdentity::slugify(text: '  Jira issues → tasks!! '));
		$this->assertSame('', FlowIdentity::slugify(text: '***'));
		$this->assertSame(FlowIdentity::SLUG_MAX_LENGTH, strlen(FlowIdentity::slugify(text: str_repeat('a', 300))));
	}//end testSlugifyNormalises()

	/**
	 * A create may name a free uuid; it is lowercased.
	 *
	 * @return void
	 */
	public function testRequestedUuidIsAcceptedWhenFree(): void {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->method('findByUuid')->willThrowException(new DoesNotExistException('none'));

		$identity = new FlowIdentity(mapper: $mapper);
		$this->assertSame(self::UUID, $identity->requestedUuid(data: ['uuid' => strtoupper(self::UUID)]));
		$this->assertNull($identity->requestedUuid(data: ['name' => 'x']));
	}//end testRequestedUuidIsAcceptedWhenFree()

	/**
	 * A uuid another flow holds, in any organisation, is refused.
	 *
	 * @return void
	 */
	public function testRequestedUuidHeldByAnyFlowIsRefused(): void {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->method('findByUuid')->willReturn(self::flow(uuid: self::UUID, slug: 'x'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('already exists');
		(new FlowIdentity(mapper: $mapper))->requestedUuid(data: ['uuid' => self::UUID]);
	}//end testRequestedUuidHeldByAnyFlowIsRefused()

	/**
	 * A malformed uuid is refused before any lookup.
	 *
	 * @return void
	 */
	public function testMalformedUuidIsRefused(): void {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->expects($this->never())->method('findByUuid');

		$this->expectException(InvalidArgumentException::class);
		(new FlowIdentity(mapper: $mapper))->requestedUuid(data: ['uuid' => 'not-a-uuid']);
	}//end testMalformedUuidIsRefused()

	/**
	 * A requested slug another flow of the same app and organisation holds is refused.
	 *
	 * @return void
	 */
	public function testRequestedSlugHeldByAnotherFlowIsRefused(): void {
		$identity = new FlowIdentity(mapper: $this->mapperWithSlugs(['sync-issues' => [self::flow(uuid: 'other', slug: 'sync-issues')]]));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('already has slug "sync-issues"');
		$identity->settleSlug(flow: self::flow(uuid: 'mine', slug: 'Sync Issues'), requested: true);
	}//end testRequestedSlugHeldByAnotherFlowIsRefused()

	/**
	 * A requested slug the flow itself holds is fine, and is normalised.
	 *
	 * @return void
	 */
	public function testRequestedSlugHeldBySelfIsKept(): void {
		$flow = self::flow(uuid: 'mine', slug: 'Sync Issues');
		$identity = new FlowIdentity(mapper: $this->mapperWithSlugs(['sync-issues' => [self::flow(uuid: 'mine', slug: 'sync-issues')]]));

		$identity->settleSlug(flow: $flow, requested: true);

		$this->assertSame('sync-issues', $flow->getSlug());
	}//end testRequestedSlugHeldBySelfIsKept()

	/**
	 * A requested slug with no letter or digit is refused.
	 *
	 * @return void
	 */
	public function testEmptyRequestedSlugIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		(new FlowIdentity(mapper: $this->mapperWithSlugs([])))->settleSlug(flow: self::flow(uuid: 'mine', slug: '--'), requested: true);
	}//end testEmptyRequestedSlugIsRefused()

	/**
	 * Without a requested slug, a flow gets one from its name, numbered when taken.
	 *
	 * @return void
	 */
	public function testDerivedSlugIsNumberedWhenTaken(): void {
		$flow = self::flow(uuid: 'mine', slug: null);
		$identity = new FlowIdentity(
			mapper: $this->mapperWithSlugs([
				'sync-issues' => [self::flow(uuid: 'a', slug: 'sync-issues')],
				'sync-issues-2' => [self::flow(uuid: 'b', slug: 'sync-issues-2')],
			])
		);

		$identity->settleSlug(flow: $flow, requested: false);

		$this->assertSame('sync-issues-3', $flow->getSlug());
	}//end testDerivedSlugIsNumberedWhenTaken()

	/**
	 * A flow that has a slug keeps it when the save sends none.
	 *
	 * @return void
	 */
	public function testExistingSlugIsKept(): void {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->expects($this->never())->method('findAllFlows');
		$flow = self::flow(uuid: 'mine', slug: 'kept-slug', name: 'Renamed');

		(new FlowIdentity(mapper: $mapper))->settleSlug(flow: $flow, requested: false);

		$this->assertSame('kept-slug', $flow->getSlug());
	}//end testExistingSlugIsKept()

	/**
	 * The slug lookup finds the flow of an organisation and app by slug.
	 *
	 * @return void
	 */
	public function testFindBySlug(): void {
		$holder = self::flow(uuid: 'a', slug: 'sync-issues');
		$identity = new FlowIdentity(mapper: $this->mapperWithSlugs(['sync-issues' => [$holder]]));

		$this->assertSame($holder, $identity->findBySlug(selection: new FlowSelection(columns: new FlowColumns(app: 'integriq', organisation: 'org-1', slug: 'Sync issues'))));
		$this->assertNull($identity->findBySlug(selection: new FlowSelection(columns: new FlowColumns(app: 'integriq', organisation: 'org-1', slug: 'other'))));
	}//end testFindBySlug()
}//end class
