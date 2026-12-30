<?php

declare(strict_types=1);

/**
 * Unit tests for FileAccessScopes: the object rules a caller's file access is checked against.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Files\Controller\Support\FileAccessScopes;
use OCA\OpenRegister\Files\Controller\Support\FileTextDomain;
use OCA\OpenRegister\Files\Service\File\FileChangeScope;
use OCA\OpenRegister\Files\Service\File\FileReadScope;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use OCA\OpenRegister\Service\File\ManagedFileOwnerLookup;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The scopes come back under their own names, and a domain built without them has none.
 */
#[CoversClass(FileAccessScopes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextDomain::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\FileChangeScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners::class)]
class FileAccessScopesTest extends TestCase {

	/**
	 * The read and change scopes are kept apart.
	 *
	 * @return void
	 */
	public function testEachScopeKeepsItsName(): void {
		$read   = $this->createMock(originalClassName: FileReadScope::class);
		$change = new FileChangeScope(
			fileOwners: new ReviewPolicyFileOwners(rootFolder: $this->createMock(originalClassName: IRootFolder::class), owners: $this->createMock(originalClassName: ManagedFileOwnerLookup::class)),
			objectFileAccess: $this->createMock(originalClassName: ObjectFileAccess::class)
		);

		$scopes = new FileAccessScopes(read: $read, change: $change);

		$this->assertSame(expected: $read, actual: $scopes->read);
		$this->assertSame(expected: $change, actual: $scopes->change);
		$this->assertNull(actual: (new FileAccessScopes(change: $change))->read);
	}//end testEachScopeKeepsItsName()

	/**
	 * A file text domain built without scopes checks neither rule.
	 *
	 * @return void
	 */
	public function testADomainWithoutScopesHasNone(): void {
		$domain = new FileTextDomain(
			textExtractor: $this->createMock(originalClassName: TextExtractionService::class),
			fileService: $this->createMock(originalClassName: FileServiceInterface::class),
			manualEntityService: $this->createMock(originalClassName: ManualEntityService::class)
		);

		$this->assertNull(actual: $domain->scopes->read);
		$this->assertNull(actual: $domain->scopes->change);
	}//end testADomainWithoutScopesHasNone()
}//end class
