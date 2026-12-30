<?php

/**
 * ProviderSet tests: first registration wins, a selector that names nothing
 * registered falls closed to the default with a warning, and the ids and
 * providers come back in registration order.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Seam
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/dsar-identity-verify-seam/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Seam;

use OCA\OpenRegister\Service\Gdpr\Seam\ProviderFallback;
use OCA\OpenRegister\Service\Gdpr\Seam\ProviderSet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use stdClass;

/**
 * Tests ProviderSet.
 */
#[CoversClass(ProviderSet::class)]
#[UsesClass(ProviderFallback::class)]
class ProviderSetTest extends TestCase
{
	/**
	 * The logger that hears of duplicates and fail-closed resolutions.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The set under test.
	 *
	 * @var ProviderSet
	 */
	private ProviderSet $set;

	/**
	 * Build an empty set with a mocked logger.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->set    = new ProviderSet(logger: $this->logger, duplicateWarning: 'Provider "%s" is already registered');

	}//end setUp()

	/**
	 * A provider added under a new id is stored and found by that id.
	 *
	 * @return void
	 */
	public function testAddStoresAProviderUnderItsId(): void
	{
		$provider = new stdClass();

		$this->assertTrue(condition: $this->set->add(id: 'saml', provider: $provider));
		$this->assertSame(expected: $provider, actual: $this->set->get(id: 'saml'));
		$this->assertNull(actual: $this->set->get(id: 'other'));

	}//end testAddStoresAProviderUnderItsId()

	/**
	 * A second provider under the same id is refused with a warning naming the id, and the first one stays.
	 *
	 * @return void
	 */
	public function testAddRefusesADuplicateIdAndKeepsTheFirst(): void
	{
		$first  = new stdClass();
		$second = new stdClass();
		$this->logger->expects($this->once())->method('warning')->with('Provider "saml" is already registered');

		$this->set->add(id: 'saml', provider: $first);

		$this->assertFalse(condition: $this->set->add(id: 'saml', provider: $second));
		$this->assertSame(expected: $first, actual: $this->set->get(id: 'saml'));

	}//end testAddRefusesADuplicateIdAndKeepsTheFirst()

	/**
	 * A selector naming a registered provider resolves to it, without a warning.
	 *
	 * @return void
	 */
	public function testResolveReturnsTheRegisteredProvider(): void
	{
		$provider = new stdClass();
		$default  = new stdClass();
		$this->set->add(id: 'saml', provider: $provider);
		$this->logger->expects($this->never())->method('warning');

		$resolved = $this->set->resolve(selectorId: 'saml', fallback: new ProviderFallback(default: $default, defaultId: 'none', warning: 'Selector "%s" unknown, using "%s"'));

		$this->assertSame(expected: $provider, actual: $resolved);

	}//end testResolveReturnsTheRegisteredProvider()

	/**
	 * Selectors that name nothing registered fall closed to the default and log a warning.
	 *
	 * @return array<string, array{0: string|null, 1: string}>
	 */
	public static function unresolvedSelectors(): array
	{
		return [
			'unset'        => [null, 'Selector "(null)" unknown, using "none"'],
			'empty'        => ['', 'Selector "" unknown, using "none"'],
			'unregistered' => ['oidc', 'Selector "oidc" unknown, using "none"'],
		];

	}//end unresolvedSelectors()

	/**
	 * An unset, empty or unregistered selector answers the default and warns.
	 *
	 * @param string|null $selectorId The pack selector.
	 * @param string      $warning    The warning logged.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('unresolvedSelectors')]
	public function testResolveFailsClosedToTheDefault(?string $selectorId, string $warning): void
	{
		$default = new stdClass();
		$this->set->add(id: 'saml', provider: new stdClass());
		$this->logger->expects($this->once())->method('warning')->with($warning);

		$resolved = $this->set->resolve(selectorId: $selectorId, fallback: new ProviderFallback(default: $default, defaultId: 'none', warning: 'Selector "%s" unknown, using "%s"'));

		$this->assertSame(expected: $default, actual: $resolved);

	}//end testResolveFailsClosedToTheDefault()

	/**
	 * Providers and ids come back in registration order, and clear forgets them all.
	 *
	 * @return void
	 */
	public function testAllAndIdsKeepRegistrationOrderAndClearEmptiesTheSet(): void
	{
		$a = new stdClass();
		$b = new stdClass();
		$this->set->add(id: 'b', provider: $b);
		$this->set->add(id: 'a', provider: $a);

		$this->assertSame(expected: ['b', 'a'], actual: $this->set->ids());
		$this->assertSame(expected: [$b, $a], actual: $this->set->all());

		$this->set->clear();

		$this->assertSame(expected: [], actual: $this->set->ids());
		$this->assertSame(expected: [], actual: $this->set->all());
		$this->assertNull(actual: $this->set->get(id: 'a'));

	}//end testAllAndIdsKeepRegistrationOrderAndClearEmptiesTheSet()
}//end class
