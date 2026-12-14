<?php

/**
 * Direct tests for small Mcp, Formats and Lifecycle methods no test called.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp;

use OCA\OpenRegister\Formats\EmailFormat;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Mcp\Attribute\McpTool;
use OCA\OpenRegister\Mcp\Attribute\McpToolTitle;
use OCA\OpenRegister\Mcp\IMcpToolProvider;
use OCA\OpenRegister\Mcp\McpDiscoveryRun;
use OCA\OpenRegister\Mcp\MethodScanRun;
use OCA\OpenRegister\Mcp\Service\Chat\FireworksBaseUrl;
use OCA\OpenRegister\Mcp\ToolDescriptorExtras;
use OCA\OpenRegister\Mcp\ToolScanSubject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * McpDiscoveryRun::add, ToolScanSubject/MethodScanRun::warn, ToolDescriptorExtras::of, FireworksBaseUrl::of,
 * EmailFormat::isValid and GuardResult.
 */
class McpFormatsLifecycleSmallDirectTest extends TestCase
{
    /**
     * Added providers are kept in order, after earlier ones.
     *
     * @return void
     */
    public function testDiscoveryRunAddKeepsOrder(): void
    {
        $run = new McpDiscoveryRun($this->createMock(ContainerInterface::class), $this->createMock(LoggerInterface::class));
        $a   = $this->createMock(IMcpToolProvider::class);
        $b   = $this->createMock(IMcpToolProvider::class);

        $run->add($a);
        $run->add($b);

        self::assertSame([$a, $b], $run->providers());
    }//end testDiscoveryRunAddKeepsOrder()

    /**
     * A scan warning names the app, the class and, for a method, the method; extra context is kept.
     *
     * @return void
     */
    public function testScanWarningsCarryTheirSubject(): void
    {
        $logged = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(static function (string $message, array $context) use (&$logged): void {
            $logged[] = [$message, $context];
        });

        $subject = new ToolScanSubject(appId: 'dossiq', className: 'Fixture\\Tools', logger: $logger);
        $subject->warn('class problem', ['x' => 1]);
        (new MethodScanRun(subject: $subject, method: new ReflectionMethod(self::class, 'titledTool')))->warn('method problem', ['y' => 2]);

        self::assertSame(
            [
                ['class problem', ['appId' => 'dossiq', 'class' => 'Fixture\\Tools', 'x' => 1]],
                ['method problem', ['appId' => 'dossiq', 'class' => 'Fixture\\Tools', 'method' => 'titledTool', 'y' => 2]],
            ],
            $logged
        );
    }//end testScanWarningsCarryTheirSubject()

    /**
     * Descriptor extras carry only what the attribute declares, plus the method's title.
     *
     * @return void
     */
    public function testToolDescriptorExtrasOf(): void
    {
        $full = new McpTool(
            readOnlyHint: true,
            destructiveHint: false,
            scope: 'object',
            subject: 'case',
            action: ' ',
            reach: 'instance',
            annotations: ['audience' => 'staff']
        );

        self::assertSame(
            [
                'readOnlyHint' => true,
                'destructiveHint' => false,
                'scope' => 'object',
                'subject' => 'case',
                'reach' => 'instance',
                'annotations' => ['audience' => 'staff'],
                'title' => 'Open a case',
            ],
            ToolDescriptorExtras::of($full, new ReflectionMethod(self::class, 'titledTool'))
        );
        self::assertSame(
            ['idempotentHint' => true, 'action' => 'read'],
            ToolDescriptorExtras::of(new McpTool(idempotentHint: true, action: 'read'), new ReflectionMethod(self::class, 'untitledTool'))
        );
    }//end testToolDescriptorExtrasOf()

    /**
     * The Fireworks base URL defaults, drops a trailing slash and always ends in /v1.
     *
     * @return void
     */
    public function testFireworksBaseUrl(): void
    {
        self::assertSame('https://api.fireworks.ai/inference/v1', FireworksBaseUrl::of([]));
        self::assertSame('https://fw.test/inference/v1', FireworksBaseUrl::of(['baseUrl' => 'https://fw.test/inference/']));
        self::assertSame('https://fw.test/v1', FireworksBaseUrl::of(['baseUrl' => 'https://fw.test/v1/']));
    }//end testFireworksBaseUrl()

    /**
     * An address must pass PHP's check and look like a client-side address with a dotted domain.
     *
     * @return void
     */
    public function testEmailIsValid(): void
    {
        self::assertTrue(EmailFormat::isValid('sanne@example.test'));
        self::assertTrue(EmailFormat::isValid('s.de-vries+zaak@mail.example.nl'));
        self::assertFalse(EmailFormat::isValid('sanne@localhost'));
        self::assertFalse(EmailFormat::isValid('"sanne jansen"@example.test'));
        self::assertFalse(EmailFormat::isValid('sanne@example'));
        self::assertFalse(EmailFormat::isValid('sanne.example.test'));
        self::assertFalse(EmailFormat::isValid('sanne@example.t'));
        self::assertFalse(EmailFormat::isValid('sanne..jansen@example.test'));
    }//end testEmailIsValid()

    /**
     * An allowing guard has no message; a denying one carries its reason.
     *
     * @return void
     */
    public function testGuardResult(): void
    {
        self::assertTrue(GuardResult::allow()->isAllowed());
        self::assertNull(GuardResult::allow()->getMessage());
        self::assertFalse(GuardResult::deny('Zaak is gesloten')->isAllowed());
        self::assertSame('Zaak is gesloten', GuardResult::deny('Zaak is gesloten')->getMessage());
    }//end testGuardResult()

    /**
     * Fixture method with a title.
     *
     * @return void
     */
    #[McpToolTitle(title: ' Open a case ')]
    public function titledTool(): void
    {
    }//end titledTool()

    /**
     * Fixture method without a title.
     *
     * @return void
     */
    public function untitledTool(): void
    {
    }//end untitledTool()
}//end class
