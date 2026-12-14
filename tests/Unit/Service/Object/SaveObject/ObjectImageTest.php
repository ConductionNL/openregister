<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Setting an object's image from the schema's image field, directly: a URL
 * string, the first file's download or access URL, nothing for a file id or
 * an empty value.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectImage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ObjectImageTest extends TestCase
{
    /**
     * @return array<string, array{mixed, string|null}>
     */
    public static function values(): array
    {
        return [
            'a URL, trimmed'           => ['  https://nc/img/logo.png ', 'https://nc/img/logo.png'],
            'the first file download'  => [
                [['downloadUrl' => 'https://nc/d/1', 'accessUrl' => 'https://nc/a/1'], ['downloadUrl' => 'https://nc/d/2']],
                'https://nc/d/1',
            ],
            'the first file access'    => [[['accessUrl' => 'https://nc/a/1']], 'https://nc/a/1'],
            'a file without URLs'      => [[['title' => 'logo']], null],
            'an empty file list'       => [[], null],
            'a list of non-files'      => [['https://nc/img/logo.png'], null],
            'an empty string'          => ['   ', null],
            'null'                     => [null, null],
            'a boolean'                => [true, null],
        ];
    }

    /**
     * Each value sets the image it should, or none.
     *
     * @param mixed       $value    The field value.
     * @param string|null $expected The image afterwards.
     *
     * @return void
     */
    #[DataProvider('values')]
    public function testItSetsTheImageFromTheFieldValue(mixed $value, ?string $expected): void
    {
        $object = new ObjectEntity();

        (new ObjectImage($this->createMock(LoggerInterface::class)))->apply($object, $value);

        self::assertSame($expected, $object->getImage());
    }

    public function testAFileIdIsLoggedAndLeavesTheImage(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug')
            ->with(self::stringContains('File ID detected'), ['app' => 'openregister', 'fileId' => '42']);
        $object = new ObjectEntity();
        $object->setImage('https://nc/old.png');

        (new ObjectImage($logger))->apply($object, '42');

        self::assertSame('https://nc/old.png', $object->getImage());
    }
}
