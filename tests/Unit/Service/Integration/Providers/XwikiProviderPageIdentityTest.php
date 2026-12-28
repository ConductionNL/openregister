<?php

/**
 * XwikiProvider page identity unit tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouterInterface;
use OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting;
use OCA\OpenRegister\Service\Integration\Providers\XwikiProvider;
use OCP\App\IAppManager;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The identity of a source row: which key wins when a row spells a field more than one way.
 */
class XwikiProviderPageIdentityTest extends TestCase {

	/**
	 * The identity the provider reads from a row.
	 *
	 * @param array<string,mixed> $row One source row.
	 *
	 * @return array<string,string>
	 */
	private function identity(array $row): array {
		$provider = new XwikiProvider(
			routing: new ConnectorRouting(
				router: $this->createMock(originalClassName: ExternalIntegrationRouterInterface::class),
				appManager: $this->createMock(originalClassName: IAppManager::class),
				l10n: $this->createMock(originalClassName: IL10N::class)
			),
			xwikiLinkMapper: null
		);
		$method   = new ReflectionMethod($provider, 'pageIdentity');

		return $method->invoke($provider, $row);
	}//end identity()

	/**
	 * The first spelling a row holds wins, in the documented order.
	 *
	 * @return void
	 */
	public function testTheFirstSpellingWins(): void {
		$row = [
			'reference' => 'R', 'pageReference' => 'P', 'id' => 'I',
			'page'      => 'Pg', 'pageName' => 'PN', 'name' => 'N',
			'space'     => 'S', 'spaceName' => 'SN',
		];

		$this->assertSame(
			expected: ['id' => 'R', 'reference' => 'R', 'title' => 'Pg', 'space' => 'S', 'page' => 'Pg'],
			actual: $this->identity(row: $row)
		);
	}//end testTheFirstSpellingWins()

	/**
	 * Later spellings fill in when the earlier ones are missing or null.
	 *
	 * @return void
	 */
	public function testLaterSpellingsFillInForMissingOrNullOnes(): void {
		$row = ['reference' => null, 'id' => 'C.D', 'pageName' => 'D', 'spaceName' => 'C', 'title' => 'The title'];

		$this->assertSame(
			expected: ['id' => 'C.D', 'reference' => 'C.D', 'title' => 'The title', 'space' => 'C', 'page' => 'D'],
			actual: $this->identity(row: $row)
		);
	}//end testLaterSpellingsFillInForMissingOrNullOnes()

	/**
	 * An empty string is a value: it stops the fallback, and the title then falls back to the page or the reference.
	 *
	 * @return void
	 */
	public function testAnEmptyStringStopsTheFallback(): void {
		$row = ['reference' => '', 'id' => 'ignored', 'space' => '', 'spaceName' => 'ignored', 'page' => 'Pg', 'title' => ''];

		$this->assertSame(
			expected: ['id' => '', 'reference' => '', 'title' => 'Pg', 'space' => '', 'page' => 'Pg'],
			actual: $this->identity(row: $row)
		);
	}//end testAnEmptyStringStopsTheFallback()

	/**
	 * A row with nothing in it gives an empty identity.
	 *
	 * @return void
	 */
	public function testAnEmptyRowGivesAnEmptyIdentity(): void {
		$this->assertSame(
			expected: ['id' => '', 'reference' => '', 'title' => '', 'space' => '', 'page' => ''],
			actual: $this->identity(row: [])
		);
	}//end testAnEmptyRowGivesAnEmptyIdentity()
}//end class
