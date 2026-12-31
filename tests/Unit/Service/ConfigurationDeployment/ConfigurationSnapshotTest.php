<?php

declare(strict_types=1);

/**
 * A configuration snapshot: the value at one address, whether it is set, and which deployment set it.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment;

use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationProvenance;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationSnapshot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfigurationSnapshot::class)]
#[UsesClass(ConfigurationAddress::class)]
#[UsesClass(ConfigurationProvenance::class)]
final class ConfigurationSnapshotTest extends TestCase {

	private function address(): ConfigurationAddress {
		return new ConfigurationAddress(layer: 'organisation', layerRef: 'org-1', configKey: 'retention.days');
	}

	public function testASetValueCarriesItsAddressAndTheDeploymentThatSetIt(): void {
		$snapshot = new ConfigurationSnapshot(
			address: $this->address(),
			value: 30,
			present: true,
			provenance: new ConfigurationProvenance(deploymentUuid: 'dep-7', updatedBy: 'admin')
		);

		$this->assertSame(['organisation', 'org-1', 'retention.days'], [$snapshot->layer, $snapshot->layerRef, $snapshot->configKey]);
		$this->assertTrue($snapshot->hasProvenance());
		$this->assertSame(
			[
				'layer' => 'organisation',
				'layerRef' => 'org-1',
				'key' => 'retention.days',
				'value' => 30,
				'present' => true,
				'deployment' => 'dep-7',
				'updatedBy' => 'admin',
			],
			$snapshot->jsonSerialize()
		);
	}

	public function testAValueSetByHandHasNoProvenance(): void {
		$snapshot = new ConfigurationSnapshot(address: $this->address(), value: 'x', present: true);

		$this->assertFalse($snapshot->hasProvenance());
		$this->assertNull($snapshot->deploymentUuid);
		$this->assertNull($snapshot->updatedBy);
	}

	public function testAProvenanceWithoutADeploymentIsNoProvenance(): void {
		$snapshot = new ConfigurationSnapshot(
			address: $this->address(),
			value: 'x',
			present: true,
			provenance: new ConfigurationProvenance(deploymentUuid: null, updatedBy: 'alice')
		);

		$this->assertFalse($snapshot->hasProvenance());
		$this->assertSame('alice', $snapshot->updatedBy);
	}

	public function testAnAbsentKeyIsNotPresentAndHoldsNoValue(): void {
		$snapshot = ConfigurationSnapshot::absent(new ConfigurationAddress(layer: 'global', layerRef: null, configKey: 'theme'));

		$this->assertFalse($snapshot->present);
		$this->assertNull($snapshot->value);
		$this->assertFalse($snapshot->hasProvenance());
		$this->assertSame(
			['layer' => 'global', 'layerRef' => null, 'key' => 'theme', 'value' => null, 'present' => false, 'deployment' => null, 'updatedBy' => null],
			json_decode(json_encode($snapshot), true)
		);
	}

	public function testAFalsyValueThatIsSetStaysPresent(): void {
		$snapshot = new ConfigurationSnapshot(address: $this->address(), value: false, present: true);

		$this->assertTrue($snapshot->present);
		$this->assertFalse($snapshot->value);
	}
}
