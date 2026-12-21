<?php

/**
 * The translation provider strategy contract, over every shipped provider
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Translation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Translation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Translation\GlossaryService;
use OCA\OpenRegister\Service\Translation\IdentityTranslationProvider;
use OCA\OpenRegister\Service\Translation\LanguagePair;
use OCA\OpenRegister\Service\Translation\TaskProcessingTranslationProvider;
use OCA\OpenRegister\Service\Translation\TranslationProviderInterface;
use OCP\IUserSession;
use OCP\TaskProcessing\IManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Every provider answers a string or null, names itself with a stable slug,
 * and the identity provider echoes its input under the slug `identity`.
 */
class TranslationProviderContractTest extends TestCase {

	/**
	 * Every TranslationProviderInterface implementation shipped in lib/.
	 *
	 * @return array<string, array{0: TranslationProviderInterface}>
	 */
	private function providers(): array {
		$manager = $this->createMock(IManager::class);
		$manager->method('getAvailableTaskTypeIds')->willReturn([]);

		return [
			'identity'       => [new IdentityTranslationProvider()],
			'taskprocessing' => [
				new TaskProcessingTranslationProvider(
					$manager,
					$this->createMock(GlossaryService::class),
					$this->createMock(IUserSession::class),
					$this->createMock(LoggerInterface::class)
				),
			],
		];
	}//end providers()

	/**
	 * The contract: translate() answers ?string, getIdentifier() a stable slug
	 * (the attribution `provider:{identifier}`), identity echoes verbatim, and
	 * every implementation in lib/ is part of this test.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-provider-strategy-contract
	 *
	 * @return void
	 */
	public function testEveryProviderKeepsTheStrategyContract(): void {
		$returns = (new ReflectionMethod(TranslationProviderInterface::class, 'translate'))->getReturnType();
		$this->assertInstanceOf(ReflectionNamedType::class, $returns);
		$this->assertSame('string', $returns->getName());
		$this->assertTrue($returns->allowsNull(), 'null is the miss/error answer');

		$implementations = [];
		foreach (glob(dirname(__DIR__, 4) . '/lib/Service/Translation/*.php') as $file) {
			$class = 'OCA\\OpenRegister\\Service\\Translation\\' . basename($file, '.php');
			if (class_exists($class) === true && is_subclass_of($class, TranslationProviderInterface::class) === true) {
				$implementations[] = $class;
			}
		}

		$providers = $this->providers();
		sort($implementations);
		$covered = array_map(static fn (array $row): string => get_class($row[0]), array_values($providers));
		sort($covered);
		$this->assertSame($implementations, $covered, 'every shipped provider is held to the contract');

		foreach ($providers as $slug => [$provider]) {
			$this->assertSame($slug, $provider->getIdentifier());
			$this->assertSame($provider->getIdentifier(), $provider->getIdentifier(), 'stable');
			$this->assertMatchesRegularExpression('/^[a-z0-9_-]+$/', $provider->getIdentifier());
		}

		$this->assertSame('Bouwvergunning', $providers['identity'][0]->translate('Bouwvergunning', new LanguagePair('nl', 'en')));
		$this->assertNull($providers['taskprocessing'][0]->translate('Bouwvergunning', new LanguagePair('nl', 'en')), 'no task type: a miss is null');
	}//end testEveryProviderKeepsTheStrategyContract()
}//end class
