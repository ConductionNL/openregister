<?php

/**
 * Tests for FlowReferences: a flow named by uuid or slug, resolved in an organisation.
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
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-flow-reference-may-be-a-slug
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowReferences;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * Slug and uuid references to flows: sub-flow calls, ignoreWritesFrom, and any other caller.
 */
class FlowReferencesTest extends TestCase {

	private const CALLER = '11111111-1111-4111-8111-111111111111';
	private const UPSERT = '22222222-2222-4222-8222-222222222222';
	private const OTHER_APP = '33333333-3333-4333-8333-333333333333';
	private const OTHER_ORG = '44444444-4444-4444-8444-444444444444';

	/**
	 * The flows on the instance.
	 *
	 * @var array<string, Flow>
	 */
	private array $flows = [];

	/**
	 * A flow on the instance.
	 *
	 * @param string $uuid The uuid.
	 * @param string $slug The slug.
	 * @param string $app  The app.
	 * @param string $org  The organisation.
	 *
	 * @return void
	 */
	private function add(string $uuid, string $slug, string $app='integriq', string $org='org-1'): void {
		$flow = new Flow();
		$flow->setUuid($uuid);
		$flow->setSlug($slug);
		$flow->setApp($app);
		$flow->setOrganisation($org);
		$this->flows[$uuid] = $flow;
	}//end add()

	/**
	 * The resolver over the in-memory instance.
	 *
	 * @return FlowReferences
	 */
	private function references(): FlowReferences {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->method('findByUuid')->willReturnCallback(function (string $uuid): Flow {
			if (isset($this->flows[$uuid]) === false) {
				throw new DoesNotExistException('none');
			}

			return $this->flows[$uuid];
		});
		$mapper->method('findAllFlows')->willReturnCallback(function (FlowSelection $selection): array {
			return array_values(array_filter(
				$this->flows,
				static fn (Flow $flow): bool => $flow->getOrganisation() === $selection->organisation && $flow->getSlug() === $selection->slug
			));
		});

		return new FlowReferences(mapper: $mapper);
	}//end references()

	/**
	 * Set up the instance: a caller and the flow it calls in org-1, the same slug in org-2.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->add(uuid: self::CALLER, slug: 'jira-sync');
		$this->add(uuid: self::UPSERT, slug: 'jira-issue-upsert');
		$this->add(uuid: self::OTHER_ORG, slug: 'jira-issue-upsert', org: 'org-2');
	}//end setUp()

	/**
	 * A uuid is answered as it is; a slug is found in the caller's organisation only.
	 *
	 * @return void
	 */
	public function testASlugResolvesInTheCallersOrganisation(): void {
		$references = $this->references();

		$this->assertSame(self::UPSERT, $references->resolveFrom(reference: 'jira-issue-upsert', fromFlowId: self::CALLER));
		$this->assertSame(self::UPSERT, $references->resolveFrom(reference: 'Jira Issue Upsert', fromFlowId: self::CALLER));
		$this->assertSame(self::OTHER_ORG, $references->resolve(reference: 'jira-issue-upsert', organisation: 'org-2'));
		$this->assertSame(self::UPSERT, $references->resolve(reference: strtoupper(self::UPSERT), organisation: null));
		$this->assertNull($references->resolve(reference: 'jira-issue-upsert', organisation: null), 'a slug needs an organisation');
		$this->assertNull($references->resolveFrom(reference: 'unknown', fromFlowId: self::CALLER));
		$this->assertNull($references->resolveFrom(reference: '', fromFlowId: self::CALLER));
	}//end testASlugResolvesInTheCallersOrganisation()

	/**
	 * Two apps holding the slug: the caller's app wins; without a preference it is ambiguous.
	 *
	 * @return void
	 */
	public function testTheCallersAppWinsAnAmbiguousSlug(): void {
		$this->add(uuid: self::OTHER_APP, slug: 'jira-issue-upsert', app: 'humaniq');
		$references = $this->references();

		$this->assertSame(self::UPSERT, $references->resolveFrom(reference: 'jira-issue-upsert', fromFlowId: self::CALLER));
		$this->assertSame(self::OTHER_APP, $references->resolve(reference: 'jira-issue-upsert', organisation: 'org-1', preferApp: 'humaniq'));
		$this->assertNull($references->resolve(reference: 'jira-issue-upsert', organisation: 'org-1'));
	}//end testTheCallersAppWinsAnAmbiguousSlug()

	/**
	 * ignoreWritesFrom may list slugs and uuids; either names the writing flow.
	 *
	 * @return void
	 */
	public function testRefersToMatchesSlugsAndUuids(): void {
		$references = $this->references();

		$this->assertTrue($references->refersTo(flowUuid: self::UPSERT, references: ['jira-issue-upsert'], fromFlowId: self::CALLER));
		$this->assertTrue($references->refersTo(flowUuid: self::UPSERT, references: [self::UPSERT], fromFlowId: self::CALLER));
		$this->assertFalse($references->refersTo(flowUuid: self::OTHER_ORG, references: ['jira-issue-upsert'], fromFlowId: self::CALLER));
		$this->assertFalse($references->refersTo(flowUuid: '', references: ['jira-issue-upsert'], fromFlowId: self::CALLER));
	}//end testRefersToMatchesSlugsAndUuids()

	/**
	 * An export writes sub-flow and ignoreWritesFrom uuids as slugs; other organisations' uuids and other keys stay.
	 *
	 * @return void
	 */
	public function testAsSlugsRewritesFlowReferencesOnly(): void {
		$nodes = [
			['id' => 'call', 'type' => 'openregister.sub-flow', 'config' => ['flowId' => self::UPSERT]],
			['id' => 'call2', 'type' => 'openregister.sub-flow', 'config' => ['flow' => self::OTHER_ORG]],
			['id' => 'trigger', 'type' => 'openregister.trigger-object', 'config' => ['ignoreWritesFrom' => [self::UPSERT, 'already-a-slug'], 'schema' => self::UPSERT]],
			['id' => 'other', 'type' => 'integriq.mapping', 'config' => ['mapping' => self::UPSERT]],
		];

		$out = $this->references()->asSlugs(nodes: $nodes, from: $this->flows[self::CALLER]);

		$this->assertSame('jira-issue-upsert', $out[0]['config']['flowId']);
		$this->assertSame(self::OTHER_ORG, $out[1]['config']['flow']);
		$this->assertSame(['jira-issue-upsert', 'already-a-slug'], $out[2]['config']['ignoreWritesFrom']);
		$this->assertSame(self::UPSERT, $out[2]['config']['schema']);
		$this->assertSame(self::UPSERT, $out[3]['config']['mapping']);
	}//end testAsSlugsRewritesFlowReferencesOnly()
}//end class
