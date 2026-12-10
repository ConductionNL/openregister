<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * DeclaredProviderLoader::all (every installed app's declaration file read
 * once, OpenRegister's own catalogue and apps without a readable file
 * skipped, only keys in the app's own namespace kept, one invalid entry
 * makes the whole file admit nothing) and ::get, and
 * TaskProcessingTranslationProvider::prompt (glossary terms to use and to
 * keep, the style line, the text last).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Credential\DeclarationValidator;
use OCA\OpenRegister\Service\Credential\DeclaredProviderLoader;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\Translation\LanguagePair;
use OCA\OpenRegister\Service\Translation\TaskProcessingTranslationProvider;
use OCP\App\AppPathNotFoundException;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class DeclaredProviderLoaderAndPromptDirectTest extends TestCase
{
    /** @var string Scratch folder holding one folder per fake app. */
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/or-declared-'.bin2hex(random_bytes(4));
        $files      = [
            'dossiq'   => ['providers' => ['dossiq:kvk' => ['lane' => 'a'], 'dossiq:brp' => ['lane' => 'b'], 'anders:x' => ['lane' => 'c']]],
            'pipelinq' => ['providers' => ['pipelinq:mail' => ['lane' => 'a'], 'pipelinq:fout' => ['lane' => 'kapot']]],
            'kapotapp' => 'geen json',
        ];
        foreach ($files as $app => $content) {
            mkdir($this->root.'/'.$app.'/lib/Settings', 0777, true);
            if (is_array($content) === true) {
                $content = json_encode($content);
            }
            file_put_contents($this->root.'/'.$app.'/lib/Settings/credential-providers.json', $content);
        }
        mkdir($this->root.'/zonderbestand');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->root));
    }

    private function loader(int $expectedListings = 1): DeclaredProviderLoader
    {
        $apps = $this->createMock(IAppManager::class);
        $apps->expects($this->exactly($expectedListings))->method('getInstalledApps')
            ->willReturn(['openregister', 'dossiq', 'pipelinq', 'kapotapp', 'zonderbestand', 'weg']);
        $apps->method('getAppPath')->willReturnCallback(
            function (string $app): string {
                if ($app === 'weg') {
                    throw new AppPathNotFoundException('weg');
                }
                if ($app === 'openregister') {
                    $this->fail('the catalogue app itself is never read');
                }
                return $this->root.'/'.$app;
            }
        );

        $catalogue = $this->createMock(ProviderCatalogue::class);
        $catalogue->method('all')->willReturn([]);
        $validator = $this->createMock(DeclarationValidator::class);
        $validator->method('validate')->willReturnCallback(
            static function (string $appId, string $key, mixed $entry): array {
                if (($entry['lane'] ?? null) === 'kapot') {
                    return ['valid' => false, 'reason' => 'unknown lane', 'lane' => ''];
                }
                return ['valid' => true, 'reason' => '', 'lane' => (string) $entry['lane']];
            }
        );

        return new DeclaredProviderLoader($apps, $catalogue, $validator, new NullLogger());
    }

    public function testAllReadsEachAppsOwnDeclarationsOnce(): void
    {
        $loader = $this->loader();
        $all    = $loader->all();

        $this->assertSame(['dossiq:kvk', 'dossiq:brp', 'pipelinq:mail', 'pipelinq:fout'], array_keys($all));
        $this->assertSame(['app' => 'dossiq', 'entry' => ['lane' => 'a'], 'valid' => true, 'reason' => '', 'lane' => 'a'], $all['dossiq:kvk']);
        $this->assertSame($all, $loader->all());
        $this->assertSame($all['dossiq:brp'], $loader->get('dossiq:brp'));
        $this->assertNull($loader->get('anders:x'));
    }

    public function testAnAppManagerThatCannotListAppsDeclaresNothingAndIsWarnedAbout(): void
    {
        $apps = $this->createMock(IAppManager::class);
        $apps->method('getInstalledApps')->willThrowException(new \RuntimeException('app store down'));
        $apps->expects($this->never())->method('getAppPath');
        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with('[DeclaredProviderLoader] installed apps could not be listed');

        $loader = new DeclaredProviderLoader($apps, $this->createMock(ProviderCatalogue::class), $this->createMock(DeclarationValidator::class), $logger);

        $this->assertSame([], $loader->all());
        $this->assertNull($loader->get('dossiq:kvk'));
    }

    public function testOneInvalidEntryMakesTheFileAdmitNothing(): void
    {
        $all = $this->loader()->all();

        $this->assertSame(
            [false, '', 'another entry of the same file is invalid'],
            [$all['pipelinq:mail']['valid'], $all['pipelinq:mail']['lane'], $all['pipelinq:mail']['reason']]
        );
        $this->assertSame([false, 'unknown lane'], [$all['pipelinq:fout']['valid'], $all['pipelinq:fout']['reason']]);
    }

    public function testPromptCarriesGlossaryStyleAndText(): void
    {
        $prompt = TaskProcessingTranslationProvider::prompt(
            'De zaak is open.',
            new LanguagePair('Dutch', 'English'),
            [
                ['term' => 'zaak', 'translation' => 'case', 'doNotTranslate' => false],
                ['term' => 'Woo', 'translation' => '', 'doNotTranslate' => true],
            ],
            ['formality' => 'informal', 'instructions' => '']
        );

        $this->assertSame(
            implode(
                "\n",
                [
                    'Translate the text between <text> tags from Dutch to English.',
                    'Use exactly these translations for these terms: "zaak" -> "case".',
                    'Leave these terms untranslated: "Woo".',
                    'Style: informal.',
                    'Return only the translation, without the tags and without comments.',
                    '<text>De zaak is open.</text>',
                ]
            ),
            $prompt
        );

        $bare = TaskProcessingTranslationProvider::prompt('Hoi', new LanguagePair('Dutch', 'German'), [], null);
        $this->assertSame(3, substr_count($bare, "\n") + 1);
    }
}
