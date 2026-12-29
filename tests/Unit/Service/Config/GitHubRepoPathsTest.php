<?php

/**
 * Covers GitHubRepoPaths: which paths a read wants, and which leave the repository.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Service\Config\GitHubRepoPaths;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * GitHubRepoPaths matches exact paths and `/` prefixes, and refuses paths that leave the repository.
 */
#[CoversClass(GitHubRepoPaths::class)]
final class GitHubRepoPathsTest extends TestCase
{
    /**
     * A clean path splits into its segments, a leading slash dropped.
     *
     * @return void
     */
    public function testACleanPathGivesItsSegments(): void
    {
        $paths = new GitHubRepoPaths();

        $this->assertSame(['lib', 'Settings', 'register.json'], $paths->segments(path: 'lib/Settings/register.json'));
        $this->assertSame(['README.md'], $paths->segments(path: '/README.md'));
    }//end testACleanPathGivesItsSegments()

    /**
     * An empty path, a NUL byte, a backslash, or an empty, `.` or `..` segment gives null.
     *
     * @return void
     */
    public function testAPathThatLeavesTheRepositoryGivesNull(): void
    {
        $paths = new GitHubRepoPaths();

        foreach (['', "a\0b", 'a\\b', '../etc/passwd', 'a/./b', 'a//b', 'a/', 'lib/..'] as $path) {
            $this->assertNull($paths->segments(path: $path), 'path: '.json_encode($path));
        }
    }//end testAPathThatLeavesTheRepositoryGivesNull()

    /**
     * The matcher takes exact paths and prefixes ending in `/`, trimmed of spaces and a leading slash.
     *
     * @return void
     */
    public function testTheMatcherTakesExactPathsAndPrefixes(): void
    {
        $wanted = (new GitHubRepoPaths())->matcher(paths: [' /manifest.json ', 'lib/Settings/', '']);

        $this->assertTrue($wanted('manifest.json'));
        $this->assertTrue($wanted('lib/Settings/register.json'));
        $this->assertTrue($wanted('lib/Settings/sub/a.json'));
        $this->assertFalse($wanted('lib/SettingsOther/a.json'));
        $this->assertFalse($wanted('manifest.json.bak'));
        $this->assertFalse($wanted('lib/Settings/../secret'));
    }//end testTheMatcherTakesExactPathsAndPrefixes()

    /**
     * An empty list wants every clean path, but still no path that leaves the repository.
     *
     * @return void
     */
    public function testAnEmptyListWantsEveryCleanPath(): void
    {
        $wanted = (new GitHubRepoPaths())->matcher(paths: []);

        $this->assertTrue($wanted('anything/at/all.txt'));
        $this->assertFalse($wanted('../outside'));
        $this->assertFalse($wanted(''));
    }//end testAnEmptyListWantsEveryCleanPath()
}//end class
