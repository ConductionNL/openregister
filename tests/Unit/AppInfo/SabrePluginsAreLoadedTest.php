<?php

declare(strict_types=1);

/**
 * The app's <sabre> plugins are loaded by Nextcloud's DAV server.
 *
 * apps/dav's PluginManager::populate() skips every enabled app whose
 * info.xml `<types>` does not name `dav`, before it reads that app's
 * `<sabre>` block. OpenRegister declared `TaskVtodoWriteBackPlugin` under
 * `<sabre><plugins>` but no `<types>` at all, so the plugin was never
 * registered: a projected task VTODO could be deleted from a calendar
 * (204, not the documented 403), and every write-back was caught only
 * after commit by the safety-net listener. Measured live on Nextcloud
 * 34.0.6 on 28 Nov 2026; with `<types><dav/></types>` the delete answers
 * 403 with the plugin's sentence.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\AppInfo
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/flow-task-inbox-projections/specs/flow-task-projections/spec.md#requirement-an-unauthorized-write-back-is-undone-and-explained
 */

namespace OCA\OpenRegister\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

/**
 * Pins that declaring a Sabre plugin also declares the type that loads it.
 *
 * @spec openspec/changes/flow-task-inbox-projections/specs/flow-task-projections/spec.md#requirement-an-unauthorized-write-back-is-undone-and-explained
 */
class SabrePluginsAreLoadedTest extends TestCase {

	/**
	 * Read the app's info.xml.
	 *
	 * @return SimpleXMLElement The parsed document.
	 */
	private function infoXml(): SimpleXMLElement {
		$path = dirname(__DIR__, 3) . '/appinfo/info.xml';
		$xml  = simplexml_load_file($path);
		self::assertInstanceOf(SimpleXMLElement::class, $xml, 'appinfo/info.xml parses');

		return $xml;
	}//end infoXml()

	/**
	 * Every declared Sabre plugin needs the `dav` type, or apps/dav never loads it.
	 *
	 * @spec openspec/changes/flow-task-inbox-projections/specs/flow-task-projections/spec.md#requirement-an-unauthorized-write-back-is-undone-and-explained
	 *
	 * @return void
	 */
	public function testDeclaredSabrePluginsAreOfALoadedType(): void {
		$xml     = $this->infoXml();
		$plugins = $xml->xpath('/info/sabre/plugins/plugin');
		self::assertNotEmpty($plugins, 'the app declares its task write-back plugin');

		$types = array_map(
			static fn (SimpleXMLElement $type): string => $type->getName(),
			$xml->xpath('/info/types/*') ?: []
		);
		self::assertContains(
			'dav',
			$types,
			'apps/dav PluginManager loads <sabre> plugins only for apps whose <types> name dav'
		);
	}//end testDeclaredSabrePluginsAreOfALoadedType()

	/**
	 * The plugin the info.xml names is the in-band write-back hook, and it exists.
	 *
	 * @spec openspec/changes/flow-task-inbox-projections/specs/flow-task-projections/spec.md#requirement-an-unauthorized-write-back-is-undone-and-explained
	 *
	 * @return void
	 */
	public function testTheNamedPluginIsTheWriteBackHook(): void {
		$names = array_map(
			static fn (SimpleXMLElement $plugin): string => trim((string)$plugin),
			$this->infoXml()->xpath('/info/sabre/plugins/plugin') ?: []
		);

		self::assertContains('OCA\\OpenRegister\\Dav\\TaskVtodoWriteBackPlugin', $names);
		self::assertFileExists(dirname(__DIR__, 3) . '/lib/Dav/TaskVtodoWriteBackPlugin.php');
	}//end testTheNamedPluginIsTheWriteBackHook()
}//end class
