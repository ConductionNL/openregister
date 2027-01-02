<?php

/**
 * Tests for the value objects that keep the file controllers' bundles at four parameters.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Files\Controller\Support\FileAccessScopes;
use OCA\OpenRegister\Files\Controller\Support\FileSettingsControllerServices;
use OCA\OpenRegister\Files\Controller\Support\FileSettingsOptions;
use OCA\OpenRegister\Files\Controller\Support\FileSidebarCaller;
use OCA\OpenRegister\Files\Controller\Support\FileSidebarControllerServices;
use OCA\OpenRegister\Files\Controller\Support\FileTextDomain;
use OCA\OpenRegister\Files\Controller\Support\FileTextOptions;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Files\Service\FileSidebarService;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DocumentStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\RedactionProfileApplierInterface;
use OCA\OpenRegister\Service\File\MalwareScanState;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Each bundle carries its nested value object, with the defaults the flat parameters had.
 */
#[CoversClass(FileSettingsOptions::class)]
#[CoversClass(FileSettingsControllerServices::class)]
#[CoversClass(FileSidebarCaller::class)]
#[CoversClass(FileSidebarControllerServices::class)]
#[CoversClass(FileTextOptions::class)]
#[CoversClass(FileTextDomain::class)]
final class FileControllerOptionBundlesTest extends TestCase {

	/**
	 * File settings without options have no document store and no malware scan state.
	 *
	 * @return void
	 */
	public function testFileSettingsWithoutOptionsCarryNone(): void {
		$services = new FileSettingsControllerServices(
			container: $this->createStub(ContainerInterface::class),
			settingsService: $this->createStub(AppSettingsInterface::class),
			logger: new NullLogger()
		);

		$this->assertNull($services->options->documentStore);
		$this->assertNull($services->options->malwareScanState);
	}//end testFileSettingsWithoutOptionsCarryNone()

	/**
	 * File settings carry the document store and malware scan state they were given.
	 *
	 * @return void
	 */
	public function testFileSettingsCarryTheGivenOptions(): void {
		$store = $this->createStub(DocumentStoreInterface::class);
		$state = $this->createStub(MalwareScanState::class);

		$services = new FileSettingsControllerServices(
			container: $this->createStub(ContainerInterface::class),
			settingsService: $this->createStub(AppSettingsInterface::class),
			logger: new NullLogger(),
			options: new FileSettingsOptions(documentStore: $store, malwareScanState: $state)
		);

		$this->assertSame($store, $services->options->documentStore);
		$this->assertSame($state, $services->options->malwareScanState);
	}//end testFileSettingsCarryTheGivenOptions()

	/**
	 * The sidebar bundle carries the caller's session and root folder, unswapped.
	 *
	 * @return void
	 */
	public function testSidebarCarriesTheCaller(): void {
		$root    = $this->createStub(IRootFolder::class);
		$session = $this->createStub(IUserSession::class);

		$services = new FileSidebarControllerServices(
			fileSidebarService: $this->createStub(FileSidebarService::class),
			caller: new FileSidebarCaller(rootFolder: $root, userSession: $session),
			logger: new NullLogger()
		);

		$this->assertSame($root, $services->caller->rootFolder);
		$this->assertSame($session, $services->caller->userSession);
		$this->assertNull($services->mailThreads);
	}//end testSidebarCarriesTheCaller()

	/**
	 * The text domain without options has no profile and no scopes.
	 *
	 * @return void
	 */
	public function testTextDomainWithoutOptionsCarriesNone(): void {
		$domain = $this->textDomain(options: null);

		$this->assertNull($domain->options->profiles);
		$this->assertNull($domain->options->scopes->read);
		$this->assertNull($domain->options->scopes->change);
	}//end testTextDomainWithoutOptionsCarriesNone()

	/**
	 * The text domain carries the profile and scopes it was given.
	 *
	 * @return void
	 */
	public function testTextDomainCarriesTheGivenOptions(): void {
		$profiles = $this->createStub(RedactionProfileApplierInterface::class);
		$scopes   = new FileAccessScopes();

		$domain = $this->textDomain(options: new FileTextOptions(profiles: $profiles, scopes: $scopes));

		$this->assertSame($profiles, $domain->options->profiles);
		$this->assertSame($scopes, $domain->options->scopes);
	}//end testTextDomainCarriesTheGivenOptions()

	/**
	 * A text domain with stub services.
	 *
	 * @param FileTextOptions|null $options The options, or null for the default.
	 *
	 * @return FileTextDomain The domain.
	 */
	private function textDomain(?FileTextOptions $options): FileTextDomain {
		$extractor = $this->createStub(TextExtractionService::class);
		$files     = $this->createStub(FileServiceInterface::class);
		$manual    = $this->createStub(ManualEntityService::class);

		if ($options === null) {
			return new FileTextDomain(textExtractor: $extractor, fileService: $files, manualEntityService: $manual);
		}

		return new FileTextDomain(textExtractor: $extractor, fileService: $files, manualEntityService: $manual, options: $options);
	}//end textDomain()
}//end class
