<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The one list of executable extensions: well formed, the same list in both
 * places that refuse uploads, and every entry refused by the file validator
 * in any letter case.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Service\File\DangerousFileExtensions;
use OCA\OpenRegister\Service\File\FileValidationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyParts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class DangerousFileExtensionsTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function extensions(): array
    {
        $cases = [];
        foreach (DangerousFileExtensions::all() as $extension) {
            $cases[$extension] = [$extension];
        }

        return $cases;
    }

    public function testTheListIsLowercaseBareAndUnique(): void
    {
        foreach (DangerousFileExtensions::all() as $extension) {
            self::assertMatchesRegularExpression('/^[a-z0-9]+$/', $extension);
        }

        self::assertSame(DangerousFileExtensions::all(), array_values(array_unique(DangerousFileExtensions::all())));
    }

    public function testItNamesTheServerSideExecutables(): void
    {
        foreach (['php', 'phtml', 'phar', 'exe', 'sh', 'ps1', 'dll'] as $extension) {
            self::assertContains($extension, DangerousFileExtensions::all());
        }
    }

    public function testBothUploadGuardsUseThisList(): void
    {
        $screen = new \OCA\OpenRegister\Service\File\ExecutableContentDetector();
        foreach (DangerousFileExtensions::all() as $extension) {
            self::assertTrue($screen->isDangerousExtension($extension), $extension);
        }
        self::assertSame(
            DangerousFileExtensions::all(),
            $this->guardList()
        );
    }

    #[DataProvider('extensions')]
    public function testTheValidatorRefusesEachInAnyCase(string $extension): void
    {
        $handler = new FileValidationHandler($this->createMock(LoggerInterface::class), new \OCA\OpenRegister\Service\File\ExecutableContentDetector());

        foreach (['upload.'.$extension, 'UPLOAD.'.strtoupper($extension)] as $name) {
            try {
                $handler->blockExecutableFile($name, '');
                self::fail($name.' was accepted');
            } catch (Exception $refusal) {
                self::assertStringContainsString('is an executable file (.'.$extension.')', $refusal->getMessage());
            }
        }
    }

    public function testAnOrdinaryDocumentPasses(): void
    {
        $handler = new FileValidationHandler($this->createMock(LoggerInterface::class), new \OCA\OpenRegister\Service\File\ExecutableContentDetector());

        $handler->blockExecutableFile('besluit.pdf', 'plain text');

        $this->addToAssertionCount(1);
    }

    /**
     * The extension list the file property upload guard is built with.
     *
     * @return list<string>
     */
    private function guardList(): array {
        $parts = new FilePropertyParts(
            $this->createMock(\Psr\Log\LoggerInterface::class),
            $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface::class)
        );

        return (new \ReflectionProperty($parts->guard, 'dangerousExtensions'))->getValue($parts->guard);
    }
}
