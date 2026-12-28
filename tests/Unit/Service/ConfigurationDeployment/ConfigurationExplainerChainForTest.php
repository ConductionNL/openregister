<?php

/**
 * Direct tests for ConfigurationExplainer::chainFor: every layer's answer for one key.
 *
 * The chain is read lowest precedence first (instance, register, bundle,
 * subject), a layer the caller did not name is left out rather than read with
 * no reference, a bundle named by the caller wins over the subject's binding,
 * and without a named bundle the subject's bound bundle is read.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ConfigurationBinding;
use OCA\OpenRegister\Db\ConfigurationBindingMapperInterface;
use OCA\OpenRegister\Db\ConfigurationDeploymentMapperInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationExplainer;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationSnapshot;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationValueStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationExplainer::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationLayer::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationSnapshot::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationExplainer::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationBinding::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ConfigurationExplainerChainForTest extends TestCase {

	/**
	 * The subjects the binding mapper was asked about.
	 *
	 * @var list<string>
	 */
	private array $askedSubjects = [];

	/**
	 * An explainer over a store that answers every read as absent at its address.
	 *
	 * @param array<string, string>|null $boundBundles Subject => bound bundle; null for no binding mapper.
	 *
	 * @return ConfigurationExplainer
	 */
	private function explainer(?array $boundBundles=[]): ConfigurationExplainer {
		$store = $this->createMock(ConfigurationValueStore::class);
		$store->method('read')->willReturnCallback(
			static fn (string $layer, ?string $layerRef, string $configKey): ConfigurationSnapshot => ConfigurationSnapshot::absent(new ConfigurationAddress($layer, $layerRef, $configKey))
		);

		$bindings = null;
		if ($boundBundles !== null) {
			$bindings = $this->createMock(ConfigurationBindingMapperInterface::class);
			$bindings->method('findBySubject')->willReturnCallback(
				function (string $subject) use ($boundBundles): ?ConfigurationBinding {
					$this->askedSubjects[] = $subject;
					if (isset($boundBundles[$subject]) === false) {
						return null;
					}

					$binding = new ConfigurationBinding();
					$binding->setBundle($boundBundles[$subject]);
					return $binding;
				}
			);
		}

		return new ConfigurationExplainer($store, $this->createMock(ConfigurationDeploymentMapperInterface::class), $bindings);
	}//end explainer()

	/**
	 * The layers of a chain as layer => reference, in order.
	 *
	 * @param array<int, ConfigurationSnapshot> $chain The chain.
	 *
	 * @return list<array{0: string, 1: string|null, 2: string}>
	 */
	private function layers(array $chain): array {
		return array_map(static fn (ConfigurationSnapshot $s): array => [$s->layer, $s->layerRef, $s->configKey], $chain);
	}//end layers()

	/**
	 * With nothing named, only the instance is read.
	 *
	 * @return void
	 */
	public function testWithNothingNamedOnlyTheInstanceIsRead(): void {
		$this->assertSame([['instance', null, 'mail.from']], $this->layers($this->explainer()->chainFor('mail.from')));
	}//end testWithNothingNamedOnlyTheInstanceIsRead()

	/**
	 * Every named layer is read, lowest precedence first.
	 *
	 * @return void
	 */
	public function testEveryNamedLayerIsReadLowestFirst(): void {
		$chain = $this->explainer()->chainFor('mail.from', register: 'zaken', bundle: 'gemeente-basis', subject: 'schema:zaak');

		$this->assertSame(
			[
				['instance', null, 'mail.from'],
				['register', 'zaken', 'mail.from'],
				['bundle', 'gemeente-basis', 'mail.from'],
				['subject', 'schema:zaak', 'mail.from'],
			],
			$this->layers($chain)
		);
	}//end testEveryNamedLayerIsReadLowestFirst()

	/**
	 * A layer in the middle that is not named is left out, not read without a reference.
	 *
	 * @return void
	 */
	public function testAnUnnamedLayerIsLeftOut(): void {
		$chain = $this->explainer()->chainFor('mail.from', bundle: 'gemeente-basis');

		$this->assertSame([['instance', null, 'mail.from'], ['bundle', 'gemeente-basis', 'mail.from']], $this->layers($chain));
	}//end testAnUnnamedLayerIsLeftOut()

	/**
	 * Without a named bundle, the subject's bound bundle is read.
	 *
	 * @return void
	 */
	public function testTheSubjectsBoundBundleIsReadWhenNoneIsNamed(): void {
		$chain = $this->explainer(['schema:zaak' => 'zaak-standaard'])->chainFor('mail.from', subject: 'schema:zaak');

		$this->assertSame(
			[['instance', null, 'mail.from'], ['bundle', 'zaak-standaard', 'mail.from'], ['subject', 'schema:zaak', 'mail.from']],
			$this->layers($chain)
		);
		$this->assertSame(['schema:zaak'], $this->askedSubjects);
	}//end testTheSubjectsBoundBundleIsReadWhenNoneIsNamed()

	/**
	 * A bundle the caller names wins over the binding, which is then not asked.
	 *
	 * @return void
	 */
	public function testANamedBundleWinsOverTheBinding(): void {
		$chain = $this->explainer(['schema:zaak' => 'zaak-standaard'])->chainFor('mail.from', bundle: 'gemeente-basis', subject: 'schema:zaak');

		$this->assertSame('gemeente-basis', $chain[1]->layerRef);
		$this->assertSame([], $this->askedSubjects);
	}//end testANamedBundleWinsOverTheBinding()

	/**
	 * A subject without a binding, or no binding mapper at all, reads no bundle layer.
	 *
	 * @return void
	 */
	public function testNoBindingNoBundleLayer(): void {
		$unbound = $this->explainer(['schema:besluit' => 'x'])->chainFor('mail.from', subject: 'schema:zaak');
		$noMapper = $this->explainer(null)->chainFor('mail.from', subject: 'schema:zaak');

		$this->assertSame([['instance', null, 'mail.from'], ['subject', 'schema:zaak', 'mail.from']], $this->layers($unbound));
		$this->assertSame($this->layers($unbound), $this->layers($noMapper));
	}//end testNoBindingNoBundleLayer()
}//end class
