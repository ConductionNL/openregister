<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The step that guards an in-process update (#11363) runs first and can be built
 * by Nextcloud's autowiring alone, without any registration from Application::register().
 *
 * Nextcloud's own updater (`occ app:update`, the Update button on the Apps page)
 * runs the new release's repair steps inside the PHP process that already ran
 * the PREVIOUS release's register(). A step that needs something only the new
 * register() provides (a registerService factory, a registerServiceAlias for an
 * interface, a registerParameter) fails with "Could not resolve ..." and leaves
 * the app half updated. Measured from 2.1.47-beta.2 (163 registrations) to main
 * (over 1,600): most steps depend on new ones, so RefuseInProcessUpdate stops
 * such an update before anything changes. That step may only depend, at any depth, on core
 * services (OCP, OC, PSR and other non-OCA types), on concrete OpenRegister
 * classes whose constructors obey the same rule, or on parameters with a
 * default (the container falls back to the default when it cannot resolve one).
 * The same rule holds for the pre-migration steps that run after it in a fresh process.
 *
 * @spec openspec/specs/upgrade-performance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppInfo;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppInfo\RefuseInProcessUpdate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use SimpleXMLElement;

class InProcessUpdateGuardResolvesTest extends TestCase
{
    /**
     * The pre-migration steps in declared order.
     *
     * @return list<string> Class names.
     */
    private static function preMigrationSteps(): array
    {
        $info = simplexml_load_string((string) file_get_contents(dirname(__DIR__, 3).'/appinfo/info.xml'));
        self::assertInstanceOf(SimpleXMLElement::class, $info);

        return array_map(static fn (SimpleXMLElement $node): string => trim((string) $node), $info->xpath('//repair-steps/pre-migration/step'));
    }

    public function testTheGuardIsTheFirstPreMigrationStep(): void
    {
        self::assertSame(RefuseInProcessUpdate::class, self::preMigrationSteps()[0] ?? null);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function preMigration(): array
    {
        $steps = [];
        foreach (self::preMigrationSteps() as $step) {
            $steps[$step] = [$step];
        }

        return $steps;
    }

    /**
     * @param string $step A declared pre-migration step.
     *
     * @return void
     */
    #[DataProvider('preMigration')]
    public function testThePreMigrationStepNeedsNoRegistrationOfItsOwnRelease(string $step): void
    {
        $seen = [];
        self::assertSame([], self::unresolvable(class: $step, path: $step, seen: $seen), $step.' needs what only Application::register() provides');
    }

    /**
     * The path to every constructor parameter autowiring cannot fill without an app registration.
     *
     * @param string              $class The class to build.
     * @param string              $path  How the step reached it.
     * @param array<string, true> $seen  Classes already walked.
     *
     * @return list<string> One line per unresolvable parameter.
     */
    private static function unresolvable(string $class, string $path, array &$seen): array
    {
        if (isset($seen[$class]) === true) {
            return [];
        }

        $seen[$class] = true;
        $reflection   = new ReflectionClass($class);
        if ($reflection->isInstantiable() === false) {
            return [$path.' is an interface or abstract class: only a registration binds it'];
        }

        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            return [];
        }

        $found = [];
        foreach ($constructor->getParameters() as $parameter) {
            if ($parameter->isDefaultValueAvailable() === true) {
                continue;
            }

            $where = $path.' $'.$parameter->getName();
            $type  = $parameter->getType();
            if ($type instanceof ReflectionNamedType === false) {
                $found[] = $where.' has no single type';
                continue;
            }

            if ($type->isBuiltin() === true) {
                $found[] = $where.' is a '.$type->getName().' only registerParameter/registerService supplies';
                continue;
            }

            $name = $type->getName();
            if (str_starts_with($name, 'OCA\\') === false) {
                continue;
            }

            if (str_starts_with($name, 'OCA\\OpenRegister\\') === false) {
                $found[] = $where.' is '.$name.', another app';
                continue;
            }

            array_push($found, ...self::unresolvable(class: $name, path: $where.' > '.$name, seen: $seen));
        }

        return $found;
    }
}
