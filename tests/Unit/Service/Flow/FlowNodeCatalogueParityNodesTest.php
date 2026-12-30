<?php

/**
 * The node catalogue offers the rule-parity nodes to the authoring palette.
 *
 * The palette is what an author picks steps from, and a node that is
 * registered but missing from it cannot be placed in a flow from the editor.
 * These run the real nodes through the real registry, so a node whose palette
 * metadata throws (and is therefore dropped) fails here rather than in a
 * browser.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingRunnerInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailNode;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailReader;
use OCA\OpenRegister\Service\Flow\Nodes\AuditTrailServices;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendInputNode;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\MapNode;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeTaxonomyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTaxonomyVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\AuditTrailServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ExtendInputNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LogicNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\MapNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCauseLookup::class)]
class FlowNodeCatalogueParityNodesTest extends TestCase {

	/**
	 * A registry whose contribution event registers the real map, audit-trail and extend-references nodes.
	 *
	 * @return FlowNodeRegistry The registry.
	 */
	private function registry(): FlowNodeRegistry {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willReturnCallback(static fn (string $app, string $image): string => '/' . $app . '/img/' . $image);

		$nodes = [
			new MapNode($l10n, $urls, $this->createMock(MappingRunnerInterface::class), $this->createMock(MappingLookupInterface::class)),
			new AuditTrailNode(
				reader: new AuditTrailReader(services: new AuditTrailServices(objects: $this->createMock(ObjectOperationsInterface::class), userManager: $this->createMock(IUserManager::class)), presentation: new FlowNodePresentation(l10n: $l10n, urls: $urls)),
				presentation: new FlowNodePresentation(l10n: $l10n, urls: $urls)
			),
			new ExtendInputNode(
				objects: $this->createMock(ObjectOperationsInterface::class),
				userManager: $this->createMock(IUserManager::class),
				presentation: new FlowNodePresentation(l10n: $l10n, urls: $urls),
				lookups: new \OCA\OpenRegister\Service\WriteCauseLookup()
			),
		];

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (Event $event) use ($nodes): void {
				if ($event instanceof RegisterFlowNodesEvent) {
					foreach ($nodes as $node) {
						$event->registerNode($node);
					}
				}
			}
		);

		return new FlowNodeRegistry($dispatcher, $logger, $urls);
	}//end registry()

	/**
	 * The palette entry for one type, keyed by id.
	 *
	 * @param int $scope The workflow scope.
	 *
	 * @return array<string, array<string, mixed>> Entries by id.
	 */
	private function palette(int $scope): array {
		return array_column($this->registry()->palette(scope: $scope), null, 'id');
	}//end palette()

	public function testTheMapNodeIsOfferedInBothScopesWithItsConfigKey(): void {
		foreach ([IManager::SCOPE_ADMIN, IManager::SCOPE_USER] as $scope) {
			$palette = $this->palette(scope: $scope);
			$this->assertArrayHasKey('openregister.map', $palette, 'the authoring palette does not offer the map node');
			$this->assertSame('Map', $palette['openregister.map']['displayName']);
			$this->assertSame('step', $palette['openregister.map']['role']);
			$this->assertSame(['mapping'], $palette['openregister.map']['configKeys']);
			$this->assertSame('/core/img/actions/rename.svg', $palette['openregister.map']['icon']);
		}
	}

	/**
	 * The map node resolves from the one shared catalogue, whichever app owns the flow asking.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md#scenario-mapping-is-available-to-every-apps-flows
	 *
	 * @return void
	 */
	public function testTheMapNodeResolvesFromTheSharedCatalogueForEveryApp(): void {
		$registry = $this->registry();

		// The catalogue is not keyed by the owning app: one lookup by type serves a flow of any app.
		$this->assertInstanceOf(MapNode::class, $registry->get('openregister.map'));
		$this->assertSame($registry->get('openregister.map'), $registry->get('openregister.map'));
		$this->assertArrayHasKey('openregister.map', $registry->all());
	}//end testTheMapNodeResolvesFromTheSharedCatalogueForEveryApp()

	public function testTheAuditTrailNodeIsOfferedInBothScopesWithItsConfigKeys(): void {
		foreach ([IManager::SCOPE_ADMIN, IManager::SCOPE_USER] as $scope) {
			$palette = $this->palette(scope: $scope);
			$this->assertArrayHasKey('openregister.audit-trail', $palette, 'the authoring palette does not offer the audit-trail node');
			$this->assertSame('Read audit trail', $palette['openregister.audit-trail']['displayName']);
			$this->assertSame('step', $palette['openregister.audit-trail']['role']);
			$this->assertSame(['object', 'entry', 'output'], $palette['openregister.audit-trail']['configKeys']);
		}
	}

	public function testTheExtendReferencesNodeIsOfferedInBothScopesWithItsConfigKey(): void {
		foreach ([IManager::SCOPE_ADMIN, IManager::SCOPE_USER] as $scope) {
			$palette = $this->palette(scope: $scope);
			$this->assertArrayHasKey('openregister.extend-input', $palette, 'the authoring palette does not offer the extend-references node');
			$this->assertSame('Extend references', $palette['openregister.extend-input']['displayName']);
			$this->assertSame('step', $palette['openregister.extend-input']['role']);
			$this->assertSame(['properties'], $palette['openregister.extend-input']['configKeys']);
		}
	}
}
