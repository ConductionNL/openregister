<?php

/**
 * Unit test for the GitLab file reader split out of GitLabHandlerInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\GitHub\GitHubFilesInterface;
use OCA\OpenRegister\Service\Config\ConfigurationGitSources;
use OCA\OpenRegister\Service\Configuration\GitLabFileReaderInterface;
use OCA\OpenRegister\Service\Configuration\GitLabHandler;
use OCA\OpenRegister\Service\Configuration\GitLabHandlerInterface;
use OCA\OpenRegister\Service\ContractBindings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The configuration sync depends only on the two GitLab reads it uses.
 */
#[CoversClass(ConfigurationGitSources::class)]
final class GitLabFileReaderInterfaceTest extends TestCase {

	public function testTheReaderDeclaresOnlyTheProjectLookupAndTheFileRead(): void {
		$methods = array_map(
			static fn ($method): string => $method->getName(),
			(new ReflectionClass(GitLabFileReaderInterface::class))->getMethods()
		);
		sort($methods);

		$this->assertSame(['getFileContent', 'getProjectByPath'], $methods);
	}

	public function testTheWideInterfaceStillOffersBothReads(): void {
		$this->assertTrue(is_subclass_of(GitLabHandlerInterface::class, GitLabFileReaderInterface::class));
		$this->assertTrue(is_subclass_of(GitLabHandler::class, GitLabFileReaderInterface::class));
	}

	public function testBothInterfacesAreBoundToTheHandler(): void {
		$bindings = (new ReflectionClass(ContractBindings::class))->getConstant('BINDINGS');

		$this->assertSame(GitLabHandler::class, $bindings[GitLabFileReaderInterface::class]);
		$this->assertSame(GitLabHandler::class, $bindings[GitLabHandlerInterface::class]);
	}

	public function testTheGitSourcesAcceptAReaderThatIsNotTheWholeHandler(): void {
		$reader  = $this->createMock(GitLabFileReaderInterface::class);
		$sources = new ConfigurationGitSources($this->createMock(GitHubFilesInterface::class), $reader);

		$this->assertSame($reader, $sources->gitlab);
	}
}//end class
