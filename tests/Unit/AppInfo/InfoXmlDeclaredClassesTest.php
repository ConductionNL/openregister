<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every class appinfo/info.xml hands to Nextcloud (background jobs, console
 * commands, repair steps, admin settings) exists, can be built and is the kind
 * Nextcloud expects, and no list names one class twice. A wrong entry fails
 * only on upgrade, in cron or in occ; a repeated one runs twice per upgrade
 * (the timers register seed and its invariant check did until this test).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppInfo;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCP\BackgroundJob\IJob;
use OCP\Migration\IRepairStep;
use OCP\Settings\IIconSection;
use OCP\Settings\ISettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SimpleXMLElement;
use Symfony\Component\Console\Command\Command;

class InfoXmlDeclaredClassesTest extends TestCase
{
    /**
     * The parsed appinfo/info.xml.
     *
     * @return SimpleXMLElement The document.
     */
    private static function info(): SimpleXMLElement
    {
        $info = simplexml_load_string((string) file_get_contents(dirname(__DIR__, 3).'/appinfo/info.xml'));
        self::assertInstanceOf(SimpleXMLElement::class, $info);

        return $info;
    }

    /**
     * @return array<string, array{0: string, 1: class-string}>
     */
    public static function lists(): array
    {
        return [
            'background jobs'          => ['//background-jobs/job', IJob::class],
            'commands'                 => ['//commands/command', Command::class],
            'pre-migration steps'      => ['//repair-steps/pre-migration/step', IRepairStep::class],
            'post-migration steps'     => ['//repair-steps/post-migration/step', IRepairStep::class],
            'install steps'            => ['//repair-steps/install/step', IRepairStep::class],
            'admin settings'           => ['//settings/admin', ISettings::class],
            'admin settings sections'  => ['//settings/admin-section', IIconSection::class],
        ];
    }

    /**
     * @param string       $path The list's XPath.
     * @param class-string $kind What each entry must be.
     *
     * @return void
     */
    #[DataProvider('lists')]
    public function testEveryEntryIsABuildableClassOfTheRightKind(string $path, string $kind): void
    {
        $names = array_map(static fn (SimpleXMLElement $node): string => trim((string) $node), self::info()->xpath($path));

        self::assertNotSame([], $names, $path);
        foreach ($names as $name) {
            self::assertTrue(class_exists($name), $name.' does not exist');
            self::assertTrue((new ReflectionClass($name))->isInstantiable(), $name.' cannot be built');
            self::assertTrue(is_a($name, $kind, true), $name.' is not a '.$kind);
        }
    }

    /**
     * @param string $path The list's XPath.
     *
     * @return void
     */
    #[DataProvider('lists')]
    public function testNoListNamesAClassTwice(string $path, string $kind): void
    {
        $names = array_map(static fn (SimpleXMLElement $node): string => trim((string) $node), self::info()->xpath($path));

        self::assertSame([], array_values(array_diff_assoc($names, array_unique($names))), $path);
    }
}
