<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * PropertyDefaults::applying (a default fills an absent value, a falsy
 * default also an empty one, an always default every time; a {{property}}
 * reference copies the value, other templates render, a failed render
 * leaves the value out), SaveCallFrame::key and
 * MetadataConditionFindings::assertRegisterSavable (a condition on metadata
 * records do not carry is refused, a known one passes).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\AuthorizationBlockException;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\PropertyDefaults;
use OCA\OpenRegister\Service\Object\SaveObject\SaveCallFrame;
use OCA\OpenRegister\Service\Object\SaveObject\TemplateSource;
use OCA\OpenRegister\Service\Rbac\MetadataConditionFindings;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class PropertyDefaultsApplyingDirectTest extends TestCase
{
    private function defaults(): PropertyDefaults
    {
        $hydration = $this->createMock(MetadataHydrationHandler::class);
        $hydration->method('renderTemplate')->willReturnCallback(
            static function (string $template, TemplateSource $source): string {
                if ($template === '{{ kapot }}{{') {
                    throw new RuntimeException('syntax');
                }
                return 'Zaak van '.$source->data['naam'];
            }
        );
        return new PropertyDefaults($hydration, $this->createMock(IURLGenerator::class));
    }

    private function schema(): Schema
    {
        $schema = new Schema();
        $schema->setProperties(
            [
                'naam'      => ['type' => 'string'],
                'status'    => ['type' => 'string', 'default' => 'nieuw'],
                'labels'    => ['type' => 'array', 'default' => ['standaard'], 'defaultBehavior' => 'falsy'],
                'kopie'     => ['type' => 'string', 'default' => '{{ naam }}'],
                'titel'     => ['type' => 'string', 'default' => '{{ naam | upper }} {{ status }}'],
                'gewijzigd' => ['type' => 'string', 'default' => 'altijd', 'defaultBehavior' => 'always'],
                'kapot'     => ['type' => 'string', 'default' => '{{ kapot }}{{'],
            ]
        );
        return $schema;
    }

    public function testApplyingFillsWhatIsDue(): void
    {
        $filled = $this->defaults()->applying($this->schema(), ['naam' => 'Jan', 'labels' => [], 'gewijzigd' => 'oud']);

        $this->assertSame(
            [
                'naam'      => 'Jan',
                'labels'    => ['standaard'],
                'gewijzigd' => 'altijd',
                'status'    => 'nieuw',
                'kopie'     => 'Jan',
                'titel'     => 'Zaak van Jan',
            ],
            $filled
        );
    }

    public function testApplyingKeepsGivenValues(): void
    {
        $data   = ['naam' => 'Jan', 'status' => 'open', 'labels' => ['eigen'], 'kopie' => 'x', 'titel' => 't', 'kapot' => 'k'];
        $filled = $this->defaults()->applying($this->schema(), $data);

        $this->assertSame(array_merge($data, ['gewijzigd' => 'altijd']), $filled);
    }

    public function testAlwaysOnlyFillsTheAlwaysDefaults(): void
    {
        $this->assertSame(['naam' => 'Jan', 'gewijzigd' => 'altijd'], $this->defaults()->always($this->schema(), ['naam' => 'Jan']));
    }

    public function testSaveCallFrameKey(): void
    {
        $this->assertSame('zaak:obj-1', (new SaveCallFrame('zaak', 'obj-1', '3'))->key());
    }

    public function testRegisterWithAConditionOnUnknownMetadataIsRefused(): void
    {
        $findings = new MetadataConditionFindings();

        $known = new Register();
        $known->setAuthorization(['read' => [['group' => 'redactie', 'match' => ['_owner' => '$userId']]]]);
        $findings->assertRegisterSavable($known, 'register "zaken"');

        $unknown = new Register();
        $unknown->setAuthorization(['read' => [['group' => 'redactie', 'match' => ['_eigenaar' => '$userId', 'status' => 'open']]]]);

        $this->expectException(AuthorizationBlockException::class);
        $this->expectExceptionMessageMatches('/read rule for group "redactie" in register "zaken" has a condition on "_eigenaar"/');
        $findings->assertRegisterSavable($unknown, 'register "zaken"');
    }
}
