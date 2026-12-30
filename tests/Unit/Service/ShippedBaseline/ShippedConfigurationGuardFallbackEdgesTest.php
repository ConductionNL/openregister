<?php

/**
 * ShippedConfigurationGuard: three edges the scenario tests do not reach.
 *
 * When the guard cannot run and the instance's schema has no properties, the
 * shipped properties are taken as shipped while the instance's top-level
 * authorization is still kept (failing towards the shipped policy would be
 * failing open). A reset preview for a schema with no recorded baseline is not
 * applicable, says why, and hands back what the instance runs. And an act the
 * trail cannot record is logged as an error instead of undoing the act.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Service\ShippedBaseline\DescriptorParts;
use OCA\OpenRegister\Service\ShippedBaseline\DivergenceComparator;
use OCA\OpenRegister\Service\ShippedBaseline\GuardedDescriptorMerge;
use OCA\OpenRegister\Service\ShippedBaseline\PartReset;
use OCA\OpenRegister\Service\ShippedBaseline\ResetRequest;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgrade;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedBaselineStore;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedAuditTrail;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedConfigurationGuard;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedPartReset;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedDefinition;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\ShippedBaseline\ShippedConfigurationGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\AuthorizationBlocks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\DivergenceComparator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\GuardedDescriptorMerge::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\PartReset::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgrade::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgradeOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgradeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\ShippedDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\ResetRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\DescriptorParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\ShippedAuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\ShippedPartReset::class)]
class ShippedConfigurationGuardFallbackEdgesTest extends TestCase {

	/**
	 * The reset rules built alongside the last guard.
	 *
	 * @var ShippedPartReset|null
	 */
	private ?ShippedPartReset $lastResets = null;

	/**
	 * The audit trail built alongside the last guard.
	 *
	 * @var ShippedAuditTrail|null
	 */
	private ?ShippedAuditTrail $lastTrail = null;

	/**
	 * The reset rules over the same seams as guard().
	 */
	private function resetsOf(): ShippedPartReset {
		$this->guard();
		return $this->lastResets;
	}//end resetsOf()

	/**
	 * The audit trail over the same seams as guard().
	 */
	private function trailOf(): ShippedAuditTrail {
		$this->guard();
		return $this->lastTrail;
	}//end trailOf()

	private ShippedBaselineStore&MockObject $store;
	private AuditTrailMapper&MockObject $audit;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->store = $this->createMock(ShippedBaselineStore::class);
		$this->store->method('schemaSubject')->willReturnCallback(static fn (string $slug): string => ('schema:' . $slug));
		$this->audit = $this->createMock(AuditTrailMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function guard(): ShippedConfigurationGuard {
		$parts = new DescriptorParts();
		$comparator = new DivergenceComparator(parts: $parts);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$trail = new ShippedAuditTrail(audit: $this->audit, session: $session, logger: $this->logger);
		$this->lastTrail = $trail;
		$this->lastResets = new ShippedPartReset(baselines: $this->store, comparator: $comparator, trail: $trail);

		return new ShippedConfigurationGuard(
			baselines: $this->store,
			merge: new GuardedDescriptorMerge(parts: $parts, comparator: $comparator),
			trail: $trail,
			logger: $this->logger
		);
	}

	public function testAGuardThatCannotRunOverASchemaWithoutPropertiesKeepsOnlyTheInstanceAuthorization(): void {
		$this->store->method('read')->willThrowException(new RuntimeException('baseline store down'));
		$this->store->expects($this->never())->method('record');
		$this->audit->expects($this->never())->method('insertAuditTrails');

		$shippedProperties = ['naam' => ['type' => 'string', 'authorization' => ['read' => ['public']]]];
		$result = $this->guard()->guardUpgrade(
			upgrade: new SchemaUpgrade(
				slug: 'zaak',
				live: ['title' => 'Zaak', 'authorization' => ['read' => ['beheer']]],
				incoming: new ShippedDefinition(
					definition: ['title' => 'Zaak', 'authorization' => ['read' => ['public']], 'properties' => $shippedProperties],
					app: 'dossiq',
					appVersion: '1.3.0'
				)
			)
		);

		$this->assertFalse($result['guarded']);
		$this->assertSame(['read' => ['beheer']], $result['definition']['authorization']);
		$this->assertSame($shippedProperties, $result['definition']['properties']);
	}

	public function testAResetPreviewWithoutARecordedBaselineIsNotApplicableAndKeepsWhatRuns(): void {
		$this->store->method('read')->willReturn(null);
		$this->audit->expects($this->never())->method('insertAuditTrails');
		$live = ['title' => 'Zaak', 'authorization' => ['read' => ['beheer']]];

		$preview = $this->resetsOf()->previewPartReset(request: new ResetRequest(slug: 'zaak', live: $live, path: 'authorization'));

		$this->assertSame(
			[
				'applicable' => false,
				'reason' => 'no shipped baseline is recorded for this schema, so there is nothing to go back to',
				'from' => null,
				'to' => null,
				'definition' => $live,
			],
			$preview
		);
	}

	public function testAnAcceptanceTheTrailCannotRecordIsLoggedAndDoesNotThrow(): void {
		$this->audit->expects($this->once())->method('insertAuditTrails')
			->willThrowException(new RuntimeException('trail table locked'));
		$this->logger->expects($this->once())->method('error')->with(
			'[ShippedConfigurationGuard] the act happened but was not recorded: trail table locked'
		);

		$this->trailOf()->recordAcceptedConflict(
			slug: 'zaak',
			accepted: new PartReset(path: 'authorization', from: ['read' => ['beheer']], to: ['read' => ['public']])
		);
	}

	public function testAGuardThatCannotRunAnswersInFullAndLogsWhy(): void {
		$this->store->method('read')->willThrowException(new RuntimeException('baseline store down'));
		$this->logger->expects($this->once())->method('error')->with(
			'[ShippedConfigurationGuard] zaak: guard skipped, importing unguarded but keeping the instance authorization: baseline store down'
		);
		$incoming = ['title' => 'Zaak', 'properties' => ['naam' => ['type' => 'string']]];

		$result = $this->guard()->guardUpgrade(
			upgrade: new SchemaUpgrade(
				slug: 'zaak',
				live: ['title' => 'Zaak'],
				incoming: new ShippedDefinition(definition: $incoming, app: 'dossiq', appVersion: '1.3.0')
			)
		);

		$this->assertSame(
			['definition' => $incoming, 'baseline' => null, 'guarded' => false, 'applied' => [], 'preserved' => [], 'conflicts' => []],
			$result
		);
	}
}
