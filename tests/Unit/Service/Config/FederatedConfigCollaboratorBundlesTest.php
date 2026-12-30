<?php

/**
 * The collaborator bundles FederatedConfigService takes: the runtime and the repository tools.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\BundleSigner;
use OCA\OpenRegister\Service\Config\FederatedConfigRepoTools;
use OCA\OpenRegister\Service\Config\FederatedConfigRuntime;
use OCA\OpenRegister\Service\Config\FederatedConfigService;
use OCA\OpenRegister\Service\Config\FederatedConfigTransport;
use OCA\OpenRegister\Service\Config\GitHubFileSelection;
use OCA\OpenRegister\Service\Config\GitHubRepoRead;
use OCA\OpenRegister\Service\Config\GitHubRepoReader;
use OCA\OpenRegister\Service\Config\ShareableConfigTypeRegistry;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The bundles carry their parts into the service unchanged.
 */
class FederatedConfigCollaboratorBundlesTest extends TestCase {

	/**
	 * An injected repository reader is the one fetchPackage() reads through, with the package bounds.
	 *
	 * @return void
	 */
	public function testAnInjectedRepoReaderServesFetchPackage(): void {
		$reader = $this->createMock(GitHubRepoReader::class);
		$reader->expects($this->once())->method('files')->with(
			$this->callback(static fn (GitHubRepoRead $read): bool => $read->owner === 'acme' && $read->name === 'skill'),
			$this->callback(
				static fn (GitHubFileSelection $selection): bool => $selection->paths === ['a.md']
					&& $selection->budget->maxBytes === FederatedConfigService::MAX_PACKAGE_BYTES
					&& $selection->budget->maxFiles === FederatedConfigService::MAX_PACKAGE_FILES
			)
		)->willReturn(['files' => ['a.md' => '# A'], 'truncated' => false, 'source' => 'archive']);

		$service = new FederatedConfigService(
			new FederatedConfigTransport(
				$this->createMock(CredentialBrokerService::class),
				$this->createMock(BundleSigner::class),
				$this->createMock(IClientService::class)
			),
			$this->createMock(ShareableConfigTypeRegistry::class),
			new FederatedConfigRuntime($this->createMock(IAppConfig::class), $this->createMock(LoggerInterface::class)),
			new FederatedConfigRepoTools(repoReader: $reader)
		);

		$this->assertSame(
			['files' => ['a.md' => '# A'], 'truncated' => false, 'source' => 'archive'],
			$service->fetchPackage(repo: 'acme/skill', paths: ['a.md'])
		);
	}//end testAnInjectedRepoReaderServesFetchPackage()

	/**
	 * The bundles default their optional parts to null.
	 *
	 * @return void
	 */
	public function testTheOptionalPartsDefaultToNull(): void {
		$runtime = new FederatedConfigRuntime($this->createMock(IAppConfig::class), $this->createMock(LoggerInterface::class));
		$tools   = new FederatedConfigRepoTools();

		$this->assertNull($runtime->userSession);
		$this->assertNull($tools->repoReader);
		$this->assertNull($tools->treeCommitter);
	}//end testTheOptionalPartsDefaultToNull()
}//end class
