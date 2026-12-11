<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An optional constructor dependency that an explicit factory never passes is
 * null forever: autowiring would have supplied it, the hand-written `new X(...)`
 * in a registrar does not, and nothing fails. openregister#5146 found six of
 * them (CacheHandler's multitenancy switches among them). This reads every
 * `new` in the registrar, wiring and bindings files and requires each optional
 * object-typed parameter of an OpenRegister class to be passed, or to be listed
 * below with the reason it is left out on purpose.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionUnionType;
use Throwable;

/**
 * Structural: explicit factories against the constructors they call.
 *
 * @coversNothing
 */
class ExplicitFactoriesPassOptionalDependenciesTest extends TestCase
{
    private const NS = 'OCA\\OpenRegister\\';

    /**
     * Optional parameters an explicit factory leaves out on purpose, with why.
     *
     * @var array<string, string>
     */
    private const LEFT_OUT = [
        // Per-run state, picked up from the run context at dispatch time (FlowWiring).
        'OCA\\OpenRegister\\Service\\Flow\\RegistryStepDispatcher::$guard' => 'per-run state',
        // Built by the constructor from the same comments manager and accounts.
        'OCA\\OpenRegister\\Files\\Service\\NoteService::$lock'              => 'built by the constructor',
    ];

    public function testEveryOptionalDependencyIsPassedOrLeftOutOnPurpose(): void
    {
        $omitted = [];
        foreach ($this->factoryFiles() as $file) {
            foreach ($this->omissionsIn(file: $file) as $omission) {
                if (isset(self::LEFT_OUT[$omission]) === false) {
                    $omitted[] = $omission . ' (' . basename($file) . ')';
                }
            }
        }

        $this->assertSame(
            [],
            $omitted,
            'Pass these optional dependencies in the factory, or list them in LEFT_OUT with the reason.'
        );
    }

    public function testEveryLeftOutEntryStillNamesAnOptionalParameter(): void
    {
        foreach (array_keys(self::LEFT_OUT) as $entry) {
            [$class, $param] = explode('::$', $entry);
            $names = array_map(
                static fn (ReflectionParameter $p): string => $p->getName(),
                (new ReflectionClass($class))->getConstructor()->getParameters()
            );
            $this->assertContains($param, $names, $entry . ' no longer exists: drop it from LEFT_OUT.');
        }
    }

    /**
     * The registrar, wiring and bindings files under lib/.
     *
     * @return list<string>
     */
    private function factoryFiles(): array
    {
        $files = [];
        $lib = dirname(__DIR__, 3) . '/lib';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib)) as $file) {
            $name = $file->getFilename();
            if (preg_match('/(Registrar|Wiring|Bindings)\.php$/', $name) === 1) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);
        $this->assertNotSame([], $files, 'No registrar files found: the scan would pass vacuously.');

        return $files;
    }

    /**
     * Every optional object-typed parameter a `new` in this file leaves out, as "Class::$param".
     *
     * @param string $file The PHP file.
     *
     * @return list<string>
     */
    private function omissionsIn(string $file): array
    {
        $ast = (new ParserFactory())->createForNewestSupportedVersion()->parse((string) file_get_contents($file));
        $finder = new NodeFinder();
        $names = new \PhpParser\NodeTraverser(new \PhpParser\NodeVisitor\NameResolver());
        $ast = $names->traverse($ast);

        $omissions = [];
        foreach ($finder->findInstanceOf($ast, Node\Expr\New_::class) as $new) {
            if (($new->class instanceof Node\Name) === false) {
                continue;
            }

            $class = $new->class->toString();
            if (str_starts_with($class, self::NS) === false || class_exists($class) === false) {
                continue;
            }

            $reflection = new ReflectionClass($class);
            $ctor = $reflection->getConstructor();
            if ($ctor === null || $reflection->isSubclassOf(Throwable::class) === true) {
                continue;
            }

            $passed = $this->passedNames(args: $new->args, parameters: $ctor->getParameters());
            foreach ($ctor->getParameters() as $parameter) {
                if ($parameter->isOptional() === true
                    && in_array($parameter->getName(), $passed, true) === false
                    && $this->isObjectTyped(parameter: $parameter) === true
                ) {
                    $omissions[] = $class . '::$' . $parameter->getName();
                }
            }
        }

        return $omissions;
    }

    /**
     * The parameter names a call passes, named or by position.
     *
     * @param array<int, Node\Arg|Node\VariadicPlaceholder> $args       The call's arguments.
     * @param list<ReflectionParameter>                      $parameters The constructor's parameters.
     *
     * @return list<string>
     */
    private function passedNames(array $args, array $parameters): array
    {
        $passed = [];
        foreach (array_values($args) as $position => $arg) {
            if (($arg instanceof Node\Arg) === false) {
                continue;
            }

            if ($arg->name !== null) {
                $passed[] = $arg->name->toString();
                continue;
            }

            if (isset($parameters[$position]) === true) {
                $passed[] = $parameters[$position]->getName();
            }
        }

        return $passed;
    }

    private function isObjectTyped(ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();
        $types = [$type];
        if ($type instanceof ReflectionUnionType) {
            $types = $type->getTypes();
        }

        foreach ($types as $member) {
            if ($member instanceof ReflectionNamedType && $member->isBuiltin() === false) {
                return true;
            }
        }

        return false;
    }
}
