<?php

/**
 * The credential-broker Repair step on an install that already holds credentials.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Repair
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Repair\AbstractRegisterImportStep;
use OCA\OpenRegister\Repair\ImportCredentialBrokerRegister;
use OCA\OpenRegister\Repair\RegisterDescriptorImport;
use OCA\OpenRegister\Service\ConfigurationService;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An upgrade adds the approval schema and hands the importer nothing that can
 * address a credential the install already holds.
 */
#[CoversClass(ImportCredentialBrokerRegister::class)]
#[CoversClass(AbstractRegisterImportStep::class)]
#[UsesClass(RegisterDescriptorImport::class)]
#[UsesClass(\OCA\OpenRegister\Repair\DescriptorVersion::class)]
final class ImportCredentialBrokerRegisterUpgradeTest extends TestCase {

	/**
	 * Run the step and return the import it handed to the configuration service.
	 *
	 * @return AppImport The import.
	 */
	private function importOfOneRun(): AppImport {
		$seen = null;
		$configurationService = $this->createMock(originalClassName: ConfigurationService::class);
		$configurationService->expects($this->once())
			->method('importApp')
			->willReturnCallback(
				static function (AppImport $import) use (&$seen): array {
					$seen = $import;
					return [];
				}
			);

		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getAppPath')->willReturn((string)realpath(__DIR__ . '/../../..'));

		$step = new ImportCredentialBrokerRegister(
			import: new RegisterDescriptorImport(
				configurationService: $configurationService,
				appManager: $appManager,
				logger: $this->createMock(originalClassName: LoggerInterface::class)
			)
		);
		$step->run($this->createMock(originalClassName: IOutput::class));

		$this->assertInstanceOf(expected: AppImport::class, actual: $seen);

		return $seen;
	}//end importOfOneRun()

	/**
	 * Scenario "An existing install upgrades without touching credentials": the
	 * step adds the approval schema to the register, does not force the import,
	 * and every object it ships is an example row, so no slug can match a
	 * credential or provider approval an administrator created. A stored seed at
	 * an unchanged version is then left alone by the importer
	 * (ImportHandlerSeedObjectUpgradeTest).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-declared-credential-providers/spec.md
	 */
	public function testAnUpgradeAddsTheSchemaAndShipsOnlyExampleRows(): void {
		$import = $this->importOfOneRun();

		$this->assertFalse(condition: $import->force, message: 'an upgrade never forces the import over stored rows');
		$this->assertContains(needle: 'credentialproviderapproval', haystack: $import->data['components']['registers']['credential-broker']['schemas']);
		$this->assertArrayHasKey(key: 'credentialproviderapproval', array: $import->data['components']['schemas']);

		$objects = $import->data['components']['objects'];
		$this->assertNotEmpty(actual: $objects);
		foreach ($objects as $object) {
			$this->assertMatchesRegularExpression(
				pattern: '/(^|-)example-/',
				string: (string)$object['@self']['slug'],
				message: 'only example rows are shipped, so no installed credential is addressed'
			);
		}
	}//end testAnUpgradeAddsTheSchemaAndShipsOnlyExampleRows()
}//end class
