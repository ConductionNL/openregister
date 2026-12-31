<?php

/**
 * TopLevelConfigurationFold: folding top-level exportable and vocabularies into configuration.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\Schema
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema\TopLevelConfigurationFold;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\Schema\TopLevelConfigurationFold::class)]
class TopLevelConfigurationFoldTest extends TestCase {

	/**
	 * A top-level `exportable: true` lands in the stored configuration, keeping the rest.
	 *
	 * @return void
	 */
	public function testExportableFoldsIntoTheStoredConfiguration(): void {
		$folded = (new TopLevelConfigurationFold(stored: '{"objectNameField":"title"}'))->folded(object: ['title' => 'Boek', 'exportable' => true]);

		$this->assertSame(['title' => 'Boek', 'configuration' => ['objectNameField' => 'title', 'exportable' => true]], $folded);
	}//end testExportableFoldsIntoTheStoredConfiguration()

	/**
	 * An explicit `configuration.exportable` wins, and a top-level `false` is not written.
	 *
	 * @return void
	 */
	public function testExplicitExportableWinsAndFalseIsNotWritten(): void {
		$fold = new TopLevelConfigurationFold(stored: null);

		$this->assertSame(
			['configuration' => ['exportable' => false]],
			$fold->folded(object: ['exportable' => true, 'configuration' => ['exportable' => false]])
		);
		$this->assertSame(['title' => 'x'], $fold->folded(object: ['title' => 'x', 'exportable' => false]));
	}//end testExplicitExportableWinsAndFalseIsNotWritten()

	/**
	 * Top-level `linkRoles` and `partyKinds` move into configuration; a configuration entry wins.
	 *
	 * @return void
	 */
	public function testVocabulariesFoldAndConfigurationWins(): void {
		$folded = (new TopLevelConfigurationFold(stored: ['partyKinds' => ['person']]))->folded(
			object: ['linkRoles' => ['owner'], 'partyKinds' => ['organisation']]
		);

		$this->assertSame(['configuration' => ['partyKinds' => ['person'], 'linkRoles' => ['owner']]], $folded);
	}//end testVocabulariesFoldAndConfigurationWins()

	/**
	 * A body without any of the keys comes back unchanged.
	 *
	 * @return void
	 */
	public function testBodyWithoutTheKeysIsUnchanged(): void {
		$this->assertSame(['title' => 'x'], (new TopLevelConfigurationFold(stored: ['a' => 1]))->folded(object: ['title' => 'x']));
	}//end testBodyWithoutTheKeysIsUnchanged()
}//end class
