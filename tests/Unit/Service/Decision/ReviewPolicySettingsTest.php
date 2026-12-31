<?php

/**
 * ReviewPolicyResolver::normalise() checks and normalises an instance review default as the settings save did.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Decision;

use InvalidArgumentException;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ReviewPolicySettingsInterface;
use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use OCA\OpenRegister\Service\Decision\ReviewPolicyResolver;
use OCA\OpenRegister\Service\File\ManagedFileOwnerLookup;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Decision\ReviewPolicyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\ReviewPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\ReviewAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners::class)]
final class ReviewPolicySettingsTest extends TestCase {

	/**
	 * The port under test.
	 *
	 * @var ReviewPolicySettingsInterface
	 */
	private ReviewPolicySettingsInterface $settings;

	/**
	 * Build the resolver over mocks; normalise() reads none of them.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = new ReviewPolicyResolver(
			schemaMapper: $this->createMock(SchemaMapperInterface::class),
			fileSettings: $this->createMock(FileSettingsReaderInterface::class),
			fileOwners: new ReviewPolicyFileOwners(rootFolder: $this->createMock(IRootFolder::class), owners: $this->createMock(ManagedFileOwnerLookup::class)),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * A sound declaration comes back in its stored form: supervisors trimmed and without repeats.
	 *
	 * @return void
	 */
	public function testASoundDeclarationIsNormalised(): void {
		$this->assertSame(
			['ownership' => 'decider', 'supervisors' => ['legal'], 'hideOthers' => true],
			$this->settings->normalise(declaration: ['ownership' => 'decider', 'supervisors' => [' legal', 'legal'], 'hideOthers' => true])
		);
	}//end testASoundDeclarationIsNormalised()

	/**
	 * An unsound declaration is refused with every validator message.
	 *
	 * @return void
	 */
	public function testAnUnsoundDeclarationIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Ownership "nobody" is not open or decider. hideOthers must be true or false.');

		$this->settings->normalise(declaration: ['ownership' => 'nobody', 'hideOthers' => 'yes']);
	}//end testAnUnsoundDeclarationIsRefused()
}//end class
