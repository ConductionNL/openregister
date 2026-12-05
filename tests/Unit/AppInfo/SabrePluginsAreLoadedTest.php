<?php

/**
 * The app's sabre plugins are loaded by Nextcloud's DAV server.
 *
 * The PluginManager of apps/dav skips every enabled app whose info.xml
 * `<types>` does not name `dav`, before it reads that app's `<sabre>` block.
 * OpenRegister declared `TaskVtodoWriteBackPlugin` under `<sabre><plugins>`
 * but no `<types>` at all, so the plugin was never registered: a projected
 * task VTODO could be deleted from a calendar (204, not the documented 403),
 * and every write-back was caught only after commit by the safety-net
 * listener. Measured live on Nextcloud 34.0.6 on 28 Nov 2026; with
 * `<types><dav/></types>` the delete answers 403 with the plugin's sentence.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\AppInfo
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-an-unauthorized-write-back-is-undone-and-explained
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

/**
 * Pins that declaring a Sabre plugin also declares the type that loads it.
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-an-unauthorized-write-back-is-undone-and-explained
 */
class SabrePluginsAreLoadedTest extends TestCase {

	/**
	 * Read the app's info.xml.
	 *
	 * @return SimpleXMLElement The parsed document.
	 */
	private function infoXml(): SimpleXMLElement {
		$path = dirname(__DIR__, 3) . '/appinfo/info.xml';
		// Parse the bytes: with Nextcloud booted the entity loader refuses file paths and simplexml_load_file() answers false.
		$xml = simplexml_load_string(data: (string) file_get_contents(filename: $path));
		self::assertInstanceOf(expected: SimpleXMLElement::class, actual: $xml, message: 'appinfo/info.xml parses');

		return $xml;
	}//end infoXml()

	/**
	 * The nodes an XPath expression selects, or none.
	 *
	 * @param string $expression The XPath expression.
	 *
	 * @return array<int, SimpleXMLElement> The selected nodes.
	 */
	private function nodes(string $expression): array {
		$found = $this->infoXml()->xpath(expression: $expression);
		if (is_array($found) === false) {
			return [];
		}

		return $found;
	}//end nodes()

	/**
	 * Every declared Sabre plugin needs the `dav` type, or apps/dav never loads it.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-an-unauthorized-write-back-is-undone-and-explained
	 *
	 * @return void
	 */
	public function testDeclaredSabrePluginsAreOfALoadedType(): void {
		self::assertNotEmpty(
			actual: $this->nodes(expression: '/info/sabre/plugins/plugin'),
			message: 'the app declares its task write-back plugin'
		);

		$types = array_map(
			static fn (SimpleXMLElement $type): string => $type->getName(),
			$this->nodes(expression: '/info/types/*')
		);
		self::assertContains(
			needle: 'dav',
			haystack: $types,
			message: 'apps/dav PluginManager loads <sabre> plugins only for apps whose <types> name dav'
		);
	}//end testDeclaredSabrePluginsAreOfALoadedType()

	/**
	 * The plugin the info.xml names is the in-band write-back hook, and it exists.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-an-unauthorized-write-back-is-undone-and-explained
	 *
	 * @return void
	 */
	public function testTheNamedPluginIsTheWriteBackHook(): void {
		$names = array_map(
			static fn (SimpleXMLElement $plugin): string => trim((string) $plugin),
			$this->nodes(expression: '/info/sabre/plugins/plugin')
		);

		self::assertContains(needle: 'OCA\\OpenRegister\\Dav\\TaskVtodoWriteBackPlugin', haystack: $names);
		self::assertFileExists(filename: dirname(__DIR__, 3) . '/lib/Dav/TaskVtodoWriteBackPlugin.php');
	}//end testTheNamedPluginIsTheWriteBackHook()
}//end class
