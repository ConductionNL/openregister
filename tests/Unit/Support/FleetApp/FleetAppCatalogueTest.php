<?php

/**
 * Direct test of the fleet app catalogue: which app ids a renamed app may still run under, and their PHP namespaces.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Support\FleetApp
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support\FleetApp;

use OCA\OpenRegister\Support\FleetApp\FleetAppCatalogue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins FleetAppCatalogue's candidates and namespaces.
 */
class FleetAppCatalogueTest extends TestCase {

	/**
	 * Renamed apps and the ids they are looked for under, new name first.
	 *
	 * @return array<string, array{string, array<int, string>}>
	 */
	public static function renamed(): array {
		return [
			'integriq' => ['integriq', ['integriq', 'openconnector']],
			'filinq' => ['filinq', ['filinq', 'docudesk']],
			'thematiq' => ['thematiq', ['thematiq', 'nldesign']],
			'stackiq' => ['stackiq', ['stackiq', 'softwarecatalog']],
			'larpinq' => ['larpinq', ['larpinq', 'larpingapp']],
			'dossiq' => ['dossiq', ['dossiq', 'procest']],
			'learniq' => ['learniq', ['learniq', 'scholiq']],
			'decidiq' => ['decidiq', ['decidiq', 'decidesk']],
			'buildiq' => ['buildiq', ['buildiq', 'openbuild']],
			'keepiq' => ['keepiq', ['keepiq', 'doriath']],
		];
	}//end renamed()

	/**
	 * A renamed app is looked for under its new id first, then its old one.
	 *
	 * @param string             $canonical The canonical app id.
	 * @param array<int, string> $ids       The candidate ids.
	 *
	 * @return void
	 */
	#[DataProvider('renamed')]
	public function testCandidates(string $canonical, array $ids): void {
		$this->assertSame($ids, FleetAppCatalogue::candidates($canonical));
		$this->assertSame($canonical, FleetAppCatalogue::candidates($canonical)[0]);
	}//end testCandidates()

	/**
	 * An app that was never renamed is only its own id; ids are case-sensitive.
	 *
	 * @return void
	 */
	public function testUnrenamedApps(): void {
		$this->assertSame(['pipelinq'], FleetAppCatalogue::candidates('pipelinq'));
		$this->assertSame(['openconnector'], FleetAppCatalogue::candidates('openconnector'));
		$this->assertSame(['Integriq'], FleetAppCatalogue::candidates('Integriq'));
	}//end testUnrenamedApps()

	/**
	 * Only integriq and keepiq carry a PHP namespace per id.
	 *
	 * @return void
	 */
	public function testNamespaces(): void {
		$this->assertTrue(FleetAppCatalogue::hasNamespaces('integriq'));
		$this->assertTrue(FleetAppCatalogue::hasNamespaces('keepiq'));
		$this->assertFalse(FleetAppCatalogue::hasNamespaces('dossiq'));

		$this->assertSame(['integriq', 'openconnector'], FleetAppCatalogue::namespacedIds('integriq'));
		$this->assertSame(['keepiq', 'doriath'], FleetAppCatalogue::namespacedIds('keepiq'));
		$this->assertSame([], FleetAppCatalogue::namespacedIds('dossiq'));

		$this->assertSame('OCA\\Integriq\\', FleetAppCatalogue::namespaceForId('integriq', 'integriq'));
		$this->assertSame('OCA\\OpenConnector\\', FleetAppCatalogue::namespaceForId('integriq', 'openconnector'));
		$this->assertSame('OCA\\Doriath\\', FleetAppCatalogue::namespaceForId('keepiq', 'doriath'));
		$this->assertNull(FleetAppCatalogue::namespaceForId('integriq', 'doriath'));
		$this->assertNull(FleetAppCatalogue::namespaceForId('dossiq', 'dossiq'));
	}//end testNamespaces()
}//end class
