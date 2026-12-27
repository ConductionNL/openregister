<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\PropertyDefaults;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

/**
 * An update may not clear a required property that has a default.
 *
 * @spec openspec/changes/required-empty-value/specs/required-empty-value/spec.md
 */
class PropertyDefaultsClearedRequiredTest extends TestCase
{
    private function defaults(): PropertyDefaults
    {
        return new PropertyDefaults(
            $this->createMock(MetadataHydrationHandler::class),
            $this->createMock(IURLGenerator::class)
        );
    }

    private function schema(): Schema
    {
        $schema = new Schema();
        $schema->setRequired(['status', 'name']);
        $schema->setProperties(
            [
                'name'   => ['type' => 'string'],
                'status' => ['type' => 'string', 'default' => 'pending'],
                'note' => ['type' => 'string', 'default' => 'none'],
            ]
        );
        return $schema;
    }

    public function testEmptyStringForRequiredWithDefaultIsRefusedByName(): void
    {
        $this->assertSame(['status'], $this->defaults()->clearedRequired($this->schema(), ['status' => '']));
    }

    public function testNullForRequiredWithDefaultIsRefused(): void
    {
        $this->assertSame(['status'], $this->defaults()->clearedRequired($this->schema(), ['status' => null]));
    }

    public function testLeavingThePropertyOutIsNotAClear(): void
    {
        $this->assertSame([], $this->defaults()->clearedRequired($this->schema(), ['name' => 'Jan']));
    }

    public function testRequiredWithoutDefaultAndOptionalWithDefaultAreNotThisRule(): void
    {
        $sent = ['name' => '', 'note' => ''];
        $this->assertSame([], $this->defaults()->clearedRequired($this->schema(), $sent));
    }

    public function testAValueIsNotAClear(): void
    {
        $this->assertSame([], $this->defaults()->clearedRequired($this->schema(), ['status' => 'approved']));
    }
}
