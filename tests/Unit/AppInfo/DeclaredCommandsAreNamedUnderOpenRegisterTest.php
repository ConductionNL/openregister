<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every console command appinfo/info.xml declares is named under
 * `openregister:` and describes itself, so `occ list openregister` lists each
 * one with the description its configure() sets. A command named outside the
 * namespace is missing from that list; one without a description lists as a
 * bare name.
 *
 * @spec openspec/specs/occ-commands/spec.md#requirement-commands-are-registered-with-nextcloud-and-named-under-openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppInfo;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\Console\Command\Command;

class DeclaredCommandsAreNamedUnderOpenRegisterTest extends TestCase
{
    /**
     * The command classes info.xml declares, keyed by class name.
     *
     * @return array<string, array{0: class-string<Command>}>
     */
    public static function declaredCommands(): array
    {
        $xml      = simplexml_load_string((string) file_get_contents(__DIR__.'/../../../appinfo/info.xml'));
        $commands = [];
        foreach ($xml->xpath('//commands/command') as $command) {
            $class            = trim((string) $command);
            $commands[$class] = [$class];
        }

        return $commands;
    }//end declaredCommands()

    /**
     * Build the command the way the console does, without its injected services:
     * Symfony's own constructor runs configure(), which sets the name and description; a command
     * that passes its NAME constant to that constructor gets the same name here.
     *
     * @param class-string<Command> $class The command class.
     *
     * @return Command The configured command.
     */
    private static function configured(string $class): Command
    {
        $command = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        // A command that names itself in its own constructor keeps that name in a NAME constant.
        $name = defined($class.'::NAME') === true ? (string) constant($class.'::NAME') : null;
        (new ReflectionMethod(Command::class, '__construct'))->invoke($command, $name);

        return $command;
    }//end configured()

    public function testInfoXmlDeclaresCommands(): void
    {
        $this->assertNotSame([], self::declaredCommands());
    }//end testInfoXmlDeclaresCommands()

    #[DataProvider('declaredCommands')]
    public function testEachDeclaredCommandIsNamedUnderOpenRegisterAndDescribed(string $class): void
    {
        $command = self::configured($class);

        $this->assertStringStartsWith('openregister:', (string) $command->getName(), $class.' is listed by occ list openregister');
        $this->assertNotSame('', trim($command->getDescription()), $class.' describes itself in occ list');
    }//end testEachDeclaredCommandIsNamedUnderOpenRegisterAndDescribed()

    public function testNoTwoDeclaredCommandsShareAName(): void
    {
        $names = array_map(
            static fn (array $row): string => (string) self::configured($row[0])->getName(),
            array_values(self::declaredCommands())
        );

        $this->assertSame([], array_values(array_unique(array_diff_assoc($names, array_unique($names)))));
    }//end testNoTwoDeclaredCommandsShareAName()
}//end class
