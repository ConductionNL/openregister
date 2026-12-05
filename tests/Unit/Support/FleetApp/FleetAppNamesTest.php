<?php

/**
 * A fleet app's web path and class name under whichever id it is installed as.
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

use OCA\OpenRegister\Support\FleetApp\FleetAppClass;
use OCA\OpenRegister\Support\FleetApp\FleetAppNames;
use OCA\OpenRegister\Support\FleetApp\FleetAppPath;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for FleetAppNames.
 */
class FleetAppNamesTest extends TestCase {

	/**
	 * The path uses the id the app is installed under, newest first.
	 *
	 * @return void
	 */
	public function testThePathUsesTheInstalledId(): void {
		$this->assertSame(expected: '/apps/integriq', actual: $this->path(installed: ['integriq', 'openconnector'], canonical: 'integriq'));
		$this->assertSame(expected: '/apps/openconnector', actual: $this->path(installed: ['openconnector'], canonical: 'integriq'));
		$this->assertSame(expected: '/apps/pipelinq', actual: $this->path(installed: ['pipelinq'], canonical: 'pipelinq'));
	}//end testThePathUsesTheInstalledId()

	/**
	 * A suffix is joined with exactly one slash.
	 *
	 * @return void
	 */
	public function testASuffixIsJoinedWithOneSlash(): void {
		$this->assertSame(expected: '/apps/procest/cases/12', actual: $this->path(installed: ['procest'], canonical: 'dossiq', suffix: 'cases/12'));
		$this->assertSame(expected: '/apps/procest/cases/12', actual: $this->path(installed: ['procest'], canonical: 'dossiq', suffix: '//cases/12'));
	}//end testASuffixIsJoinedWithOneSlash()

	/**
	 * An app installed under none of its ids, or whose probe fails, has no path.
	 *
	 * @return void
	 */
	public function testAnAppThatIsNotInstalledHasNoPath(): void {
		$this->assertNull(actual: $this->path(installed: [], canonical: 'integriq'));

		$failing = $this->createMock(originalClassName: IAppManager::class);
		$failing->method('isInstalled')->willThrowException(new RuntimeException('app store unreachable'));
		$this->assertNull(actual: FleetAppNames::appPath(appManager: $failing, path: new FleetAppPath(canonical: 'integriq')));
	}//end testAnAppThatIsNotInstalledHasNoPath()

	/**
	 * The class name uses the namespace of the installed id.
	 *
	 * @return void
	 */
	public function testTheClassNameUsesTheInstalledNamespace(): void {
		$class = new FleetAppClass(canonical: 'integriq', relativeClass: 'Service\\SourceService');

		$this->assertSame(expected: 'OCA\\Integriq\\Service\\SourceService', actual: $this->className(installed: ['integriq'], class: $class));
		$this->assertSame(expected: 'OCA\\OpenConnector\\Service\\SourceService', actual: $this->className(installed: ['openconnector'], class: $class));
	}//end testTheClassNameUsesTheInstalledNamespace()

	/**
	 * When the app is not installed, the class name falls back to the newest id's namespace.
	 *
	 * @return void
	 */
	public function testANotInstalledAppFallsBackToTheNewestNamespace(): void {
		$class = new FleetAppClass(canonical: 'keepiq', relativeClass: 'Db\\Archive');

		$this->assertSame(expected: 'OCA\\Keepiq\\Db\\Archive', actual: $this->className(installed: [], class: $class));
	}//end testANotInstalledAppFallsBackToTheNewestNamespace()

	/**
	 * An app whose namespaces were never read has no class name, rather than a guess.
	 *
	 * @return void
	 */
	public function testAnAppWithoutReadNamespacesHasNoClassName(): void {
		$class = new FleetAppClass(canonical: 'dossiq', relativeClass: 'Service\\CaseService');

		$this->assertNull(actual: $this->className(installed: ['dossiq'], class: $class));
	}//end testAnAppWithoutReadNamespacesHasNoClassName()

	/**
	 * The path of an app with the given ids installed.
	 *
	 * @param list<string> $installed The installed app ids.
	 * @param string       $canonical The canonical app name.
	 * @param string       $suffix    The path inside the app.
	 *
	 * @return string|null
	 */
	private function path(array $installed, string $canonical, string $suffix=''): ?string {
		return FleetAppNames::appPath(appManager: $this->apps(installed: $installed), path: new FleetAppPath(canonical: $canonical, suffix: $suffix));
	}//end path()

	/**
	 * The class name with the given ids installed.
	 *
	 * @param list<string>  $installed The installed app ids.
	 * @param FleetAppClass $class     The class asked for.
	 *
	 * @return string|null
	 */
	private function className(array $installed, FleetAppClass $class): ?string {
		return FleetAppNames::className(appManager: $this->apps(installed: $installed), class: $class);
	}//end className()

	/**
	 * An app manager that reports the given ids as installed.
	 *
	 * @param list<string> $installed The installed app ids.
	 *
	 * @return IAppManager
	 */
	private function apps(array $installed): IAppManager {
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $id): bool => in_array($id, $installed, true));

		return $apps;
	}//end apps()
}//end class
