<?php

/**
 * Unit tests for the GitHub file location value.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and static call helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The repository path, the encoded path and the raw URL, and what the raw URL refuses.
 */
final class GitHubFileLocationTest extends TestCase {

	/**
	 * The repository reads as owner/repo.
	 *
	 * @return void
	 */
	public function testTheRepositoryReadsAsOwnerSlashRepo(): void {
		$this->assertSame('ConductionNL/openregister', (new GitHubFileLocation('ConductionNL', 'openregister', 'a.json', 'main'))->repoPath());
	}//end testTheRepositoryReadsAsOwnerSlashRepo()

	/**
	 * Each path segment is encoded and the slashes are kept.
	 *
	 * @return void
	 */
	public function testEncodedPathKeepsSlashesAndEncodesSegments(): void {
		$location = new GitHubFileLocation('o', 'r', 'dir one/sub/file #1.json', 'main');

		$this->assertSame('dir%20one/sub/file%20%231.json', $location->encodedPath());
	}//end testEncodedPathKeepsSlashesAndEncodesSegments()

	/**
	 * The raw URL encodes every component, including a branch with a slash.
	 *
	 * @return void
	 */
	public function testRawUrlEncodesEveryComponent(): void {
		$location = new GitHubFileLocation('o', 'r', 'dir one/file.json', 'feature/x y');

		$this->assertSame('https://raw.githubusercontent.com/o/r/feature/x%20y/dir%20one/file.json', $location->rawUrl());
	}//end testRawUrlEncodesEveryComponent()

	/**
	 * Empty segments are dropped, so a doubled slash cannot change the route.
	 *
	 * @return void
	 */
	public function testEmptySegmentsAreDropped(): void {
		$this->assertSame(
			'https://raw.githubusercontent.com/o/r/main/a/b.json',
			(new GitHubFileLocation('o', 'r', '/a//b.json', 'main'))->rawUrl()
		);
	}//end testEmptySegmentsAreDropped()

	/**
	 * A traversal segment or a control character in any component is refused.
	 *
	 * @param array{0: string, 1: string, 2: string, 3: string} $parts Owner, repo, path and branch.
	 *
	 * @return void
	 */
	#[DataProvider('unsafe')]
	public function testUnsafeSegmentsAreRefused(array $parts): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid path segment.');

		(new GitHubFileLocation($parts[0], $parts[1], $parts[2], $parts[3]))->rawUrl();
	}//end testUnsafeSegmentsAreRefused()

	/**
	 * Locations the raw URL must refuse.
	 *
	 * @return array<string, array{0: array{0: string, 1: string, 2: string, 3: string}}>
	 */
	public static function unsafe(): array {
		return [
			'a traversal in the path'   => [['o', 'r', '../../etc/passwd', 'main']],
			'a traversal in the branch' => [['o', 'r', 'a.json', 'main/../x']],
			'a traversal in the owner'  => [['..', 'r', 'a.json', 'main']],
			'a newline in the path'     => [['o', 'r', "a\nb.json", 'main']],
			'a null byte in the repo'   => [['o', "r\0", 'a.json', 'main']],
		];
	}//end unsafe()
}//end class
