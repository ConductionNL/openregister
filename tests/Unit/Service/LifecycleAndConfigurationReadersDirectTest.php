<?php

/**
 * Lifecycle rule and configuration-deployment readers that only their callers reached, called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationKeyRegistry;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationLayer;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationProvenance;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationSnapshot;
use OCA\OpenRegister\Service\Handoff\HandoffKindContract;
use OCA\OpenRegister\Service\Lifecycle\StateFieldAudience;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolver;
use OCA\OpenRegister\Service\Lifecycle\TransitionPayload;
use OCA\OpenRegister\Service\Rules\ConditionDialect;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * StateFieldRuleResolver::annotationOf/fieldOf/blockFor, TransitionPayload::scope, ConfigurationLayer::isKnown,
 * ConfigurationSnapshot::hasProvenance/jsonSerialize, ConfigurationKeyRegistry::typeOf and HandoffKindContract::isForeign.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class LifecycleAndConfigurationReadersDirectTest extends TestCase {
	private function rules(): StateFieldRuleResolver {
		return new StateFieldRuleResolver(
			new StateFieldAudience($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)),
			new ConditionDialect($this->createMock(CalculationEvaluatorInterface::class))
		);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>|null, 1: array<string, mixed>|null}>
	 */
	public static function configurations(): array {
		$block = ['field' => 'status', 'states' => []];
		return [
			'no configuration'      => [null, null],
			'no lifecycle'          => [['other' => 1], null],
			'empty lifecycle'       => [['x-openregister-lifecycle' => []], null],
			'lifecycle not a list'  => [['x-openregister-lifecycle' => 'status'], null],
			'a lifecycle block'     => [['x-openregister-lifecycle' => $block], $block],
		];
	}

	/**
	 * @param array<string, mixed>|null $configuration
	 * @param array<string, mixed>|null $expected
	 */
	#[DataProvider('configurations')]
	public function testAnnotationOfReadsTheLifecycleBlock(?array $configuration, ?array $expected): void {
		$schema = new Schema();
		$schema->setConfiguration($configuration);

		$this->assertSame($expected, $this->rules()->annotationOf($schema));
	}

	public function testFieldOfPrefersFieldThenProperty(): void {
		$rules = $this->rules();

		$this->assertSame('status', $rules->fieldOf(['field' => 'status', 'property' => 'phase']));
		$this->assertSame('phase', $rules->fieldOf(['property' => 'phase']));
		$this->assertSame('', $rules->fieldOf([]));
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>|null}>
	 */
	public static function stateBlocks(): array {
		return [
			'no states'            => [[], null],
			'states not a list'    => [['states' => 'open'], null],
			'state not declared'   => [['states' => ['closed' => ['readOnly' => true]]], null],
			'empty block'          => [['states' => ['open' => []]], null],
			'block not a list'     => [['states' => ['open' => true]], null],
			'disabled block'       => [['states' => ['open' => ['enabled' => false, 'readOnly' => true]]], null],
			'enabled by default'   => [['states' => ['open' => ['readOnly' => true]]], ['readOnly' => true]],
			'explicitly enabled'   => [['states' => ['open' => ['enabled' => true]]], ['enabled' => true]],
			'enabled is not false' => [['states' => ['open' => ['enabled' => 0]]], ['enabled' => 0]],
		];
	}

	/**
	 * @param array<string, mixed>      $annotation
	 * @param array<string, mixed>|null $expected
	 */
	#[DataProvider('stateBlocks')]
	public function testBlockForAnswersAnEnabledStateBlock(array $annotation, ?array $expected): void {
		$this->assertSame($expected, $this->rules()->blockFor($annotation, 'open'));
	}

	public function testBlockForReadsTheStateAskedFor(): void {
		$annotation = ['states' => ['open' => ['readOnly' => true], 'closed' => ['hidden' => ['notes']]]];

		$this->assertSame(['hidden' => ['notes']], $this->rules()->blockFor($annotation, 'closed'));
		$this->assertNull($this->rules()->blockFor($annotation, 'Closed'));
	}

	public function testATransitionPayloadScopesToPreviousOrTheObject(): void {
		$payload = new TransitionPayload('submit', ['status' => 'submitted'], ['status' => 'draft']);

		$this->assertSame(['status' => 'draft'], $payload->scope('previous'));
		$this->assertSame(['status' => 'submitted'], $payload->scope('object'));
		$this->assertSame(['status' => 'submitted'], $payload->scope('anything else'));
	}

	public function testOnlyTheFourLayersAreKnown(): void {
		foreach (ConfigurationLayer::ORDER as $layer) {
			$this->assertTrue(ConfigurationLayer::isKnown($layer));
		}

		$this->assertSame(['instance', 'register', 'bundle', 'subject'], ConfigurationLayer::ORDER);
		$this->assertFalse(ConfigurationLayer::isKnown('Instance'));
		$this->assertFalse(ConfigurationLayer::isKnown('user'));
		$this->assertFalse(ConfigurationLayer::isKnown(''));
	}

	public function testASnapshotCarriesItsAddressValueAndProvenance(): void {
		$snapshot = new ConfigurationSnapshot(
			new ConfigurationAddress('register', 'zaken', 'retention'),
			['days' => 30],
			true,
			new ConfigurationProvenance('dep-1', 'anna')
		);

		$this->assertTrue($snapshot->hasProvenance());
		$this->assertSame(
			['layer' => 'register', 'layerRef' => 'zaken', 'key' => 'retention', 'value' => ['days' => 30], 'present' => true, 'deployment' => 'dep-1', 'updatedBy' => 'anna'],
			$snapshot->jsonSerialize()
		);
	}

	public function testASnapshotWithoutADeploymentHasNoProvenance(): void {
		$bare = new ConfigurationSnapshot(new ConfigurationAddress('instance', null, 'llm'), null, false);
		$byHand = new ConfigurationSnapshot(new ConfigurationAddress('instance', null, 'llm'), 1, true, new ConfigurationProvenance(null, 'anna'));

		$this->assertFalse($bare->hasProvenance());
		$this->assertFalse($byHand->hasProvenance());
		$this->assertSame(
			['layer' => 'instance', 'layerRef' => null, 'key' => 'llm', 'value' => null, 'present' => false, 'deployment' => null, 'updatedBy' => null],
			$bare->jsonSerialize()
		);
		$this->assertSame('anna', $byHand->jsonSerialize()['updatedBy']);
	}

	public function testTypeOfAnswersTheDeclaredTypeOrAny(): void {
		$registry = (new ReflectionClass(ConfigurationKeyRegistry::class))->newInstanceWithoutConstructor();

		$this->assertSame(ConfigurationKeyRegistry::TYPE_OBJECT, $registry->typeOf('rbac'));
		$this->assertSame(ConfigurationKeyRegistry::TYPE_STRING, $registry->typeOf('flow_run_retention_days'));
		$this->assertSame(ConfigurationKeyRegistry::TYPE_BOOLEAN, $registry->typeOf('flow_kill_switch'));
		$this->assertSame(ConfigurationKeyRegistry::TYPE_INTEGER, $registry->typeOf('party_query_cap'));
		$this->assertSame(ConfigurationKeyRegistry::TYPE_ANY, $registry->typeOf('something_undeclared'));
		$this->assertSame(ConfigurationKeyRegistry::TYPE_ANY, $registry->typeOf('RBAC'));
	}

	public function testAFieldIsForeignOnlyToAContractKindThatDoesNotDeclareIt(): void {
		$contract = new HandoffKindContract('urn:kind:permit', true, ['applicant', 'address'], ['applicant']);
		$open = new HandoffKindContract('urn:kind:free', false, ['applicant'], []);

		$this->assertFalse($contract->isForeign('applicant'));
		$this->assertFalse($contract->isForeign('address'));
		$this->assertTrue($contract->isForeign('salary'));
		$this->assertFalse($open->isForeign('salary'));
		$this->assertFalse($open->isForeign('applicant'));
	}
}
