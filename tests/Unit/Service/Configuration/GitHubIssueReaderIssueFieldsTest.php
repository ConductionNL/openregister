<?php

/**
 * Unit tests for the issue projection of GitHubIssueReader.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Service\Configuration\GitHubIssueReader;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * An issue from the GitHub API is reduced to the fields the roadmap menu shows.
 *
 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-10
 */
class GitHubIssueReaderIssueFieldsTest extends TestCase
{
	/**
	 * Strip one raw issue through the private projection.
	 *
	 * @param array<string, mixed> $issue The raw issue.
	 *
	 * @return array<string, mixed>
	 */
	private function strip(array $issue): array {
		$class   = new ReflectionClass(GitHubIssueReader::class);
		$reader  = $class->newInstanceWithoutConstructor();
		$method  = $class->getMethod('stripIssueFields');

		return $method->invoke($reader, $issue);
	}//end strip()

	/**
	 * A full issue keeps its fields, in order, typed, and drops everything else.
	 *
	 * @return void
	 */
	public function testFullIssueKeepsItsFieldsInOrder(): void {
		$stripped = $this->strip(issue: [
			'number' => '42',
			'title' => 'Add a map',
			'body' => 'Please',
			'html_url' => 'https://github.com/o/r/issues/42',
			'user' => ['login' => 'ana', 'avatar_url' => 'https://a/x.png', 'id' => 7],
			'reactions' => ['total_count' => '5', '+1' => 3, 'heart' => 2],
			'created_at' => '2026-12-01T00:00:00Z',
			'updated_at' => '2026-12-02T00:00:00Z',
			'labels' => [['name' => 'feature', 'color' => 'ff0000', 'id' => 1], 'not a label'],
			'state' => 'open',
		]);

		$this->assertSame([
			'number' => 42,
			'title' => 'Add a map',
			'body' => 'Please',
			'html_url' => 'https://github.com/o/r/issues/42',
			'user' => ['login' => 'ana', 'avatar_url' => 'https://a/x.png'],
			'reactions' => ['total_count' => 5, '+1' => 3],
			'created_at' => '2026-12-01T00:00:00Z',
			'updated_at' => '2026-12-02T00:00:00Z',
			'labels' => [['name' => 'feature', 'color' => 'ff0000']],
		], $stripped);
	}//end testFullIssueKeepsItsFieldsInOrder()

	/**
	 * Missing fields, and a user or reactions block that is not an array, read as empty values.
	 *
	 * @return void
	 */
	public function testMissingFieldsReadAsEmpty(): void {
		$stripped = $this->strip(issue: ['user' => null, 'reactions' => 'none']);

		$this->assertSame([
			'number' => 0,
			'title' => '',
			'body' => '',
			'html_url' => '',
			'user' => ['login' => '', 'avatar_url' => ''],
			'reactions' => ['total_count' => 0, '+1' => 0],
			'created_at' => '',
			'updated_at' => '',
			'labels' => [],
		], $stripped);
	}//end testMissingFieldsReadAsEmpty()
}//end class
