<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * RefuseInProcessUpdate stops an update that runs on another release's
 * registrations, and passes in a fresh process and on install (#11363).
 *
 * @spec openspec/specs/upgrade-performance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppInfo;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppInfo\RegisteredRelease;
use OCA\OpenRegister\AppInfo\InProcessUpdateRefused;
use OCA\OpenRegister\AppInfo\RefuseInProcessUpdate;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

class RefuseInProcessUpdateTest extends TestCase
{
    protected function tearDown(): void
    {
        RegisteredRelease::reset();
    }

    private function step(string $onDisk, bool $loaded = true): RefuseInProcessUpdate
    {
        $apps = $this->createMock(IAppManager::class);
        $apps->method('getAppVersion')->with('openregister', false)->willReturn($onDisk);

        return new class ($apps, $loaded) extends RefuseInProcessUpdate {
            public function __construct(IAppManager $apps, private readonly bool $loaded)
            {
                parent::__construct($apps);
            }

            protected function applicationIsLoaded(): bool
            {
                return $this->loaded;
            }
        };
    }

    private function recordVersion(string $version): void
    {
        $file = tempnam(sys_get_temp_dir(), 'info');
        file_put_contents($file, "<info>\n\t<id>openregister</id>\n\t<version>".$version."</version>\n</info>\n");
        RegisteredRelease::record($file);
        unlink($file);
    }

    public function testTheSameReleaseOnDiskPasses(): void
    {
        $this->recordVersion('2.2.0-dev.74');
        $output = $this->createMock(IOutput::class);
        $output->expects(self::never())->method('warning');

        $this->step('2.2.0-dev.74')->run($output);
        self::assertSame('2.2.0-dev.74', RegisteredRelease::version());
        self::assertSame('2.2.0-dev.74', (new RegisteredRelease())->recorded());
    }

    public function testAnotherRecordedReleaseStopsTheUpdate(): void
    {
        $this->recordVersion('2.2.0');
        $output = $this->createMock(IOutput::class);
        $output->expects(self::once())->method('warning')->with(self::stringContains('occ upgrade'));

        $this->expectException(InProcessUpdateRefused::class);
        $this->expectExceptionMessage('OpenRegister 2.3.0 cannot finish its update in this process: it still runs the registrations of 2.2.0.');
        $this->step('2.3.0')->run($output);
    }

    public function testAReleaseThatRecordedNothingStopsTheUpdate(): void
    {
        $this->expectException(InProcessUpdateRefused::class);
        $this->expectExceptionMessage('it still runs the registrations of the previous release');
        $this->step('2.2.0')->run($this->createMock(IOutput::class));
    }

    public function testNothingRegisteredPasses(): void
    {
        $this->step('2.2.0', loaded: false)->run($this->createMock(IOutput::class));
        self::assertNull(RegisteredRelease::version());
        self::assertNull((new RegisteredRelease())->recorded());
    }

    public function testTheRefusalIsNotAnExceptionTheRepairRunnerWouldSwallow(): void
    {
        self::assertFalse(is_a(InProcessUpdateRefused::class, \Exception::class, true));
    }

    public function testAnUnreadableInfoXmlRecordsAnEmptyVersion(): void
    {
        RegisteredRelease::record(sys_get_temp_dir().'/no-such-info-'.uniqid().'.xml');
        self::assertSame('', RegisteredRelease::version());
    }

    public function testTheVersionIsReadFromTheRealInfoXml(): void
    {
        $info = dirname(__DIR__, 3).'/appinfo/info.xml';
        RegisteredRelease::record($info);
        self::assertMatchesRegularExpression('#^\d+\.\d+\.\d+#', (string) RegisteredRelease::version());
        self::assertStringContainsString('<version>'.RegisteredRelease::version().'</version>', (string) file_get_contents($info));
    }

    public function testTheStepIsNamedForTheUpgradeOutput(): void
    {
        self::assertSame(
            'Check that OpenRegister updates in a process that registered this release',
            (new RefuseInProcessUpdate($this->createMock(IAppManager::class)))->getName()
        );
    }

    public function testTheApplicationCountsAsLoadedOnlyOnceItsClassIs(): void
    {
        $method = new \ReflectionMethod(RefuseInProcessUpdate::class, 'applicationIsLoaded');

        self::assertSame(
            class_exists(\OCA\OpenRegister\AppInfo\Application::class, false),
            $method->invoke(new RefuseInProcessUpdate($this->createMock(IAppManager::class)))
        );
    }
}
