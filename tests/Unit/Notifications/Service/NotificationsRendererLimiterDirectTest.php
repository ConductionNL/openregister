<?php

/**
 * Direct calls of RuleMessageRenderer::declaredBody, RateLimiter::consume and ExampleSetTimelineEntries::noun.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries;
use OCA\OpenRegister\Notifications\Service\Notification\MessageTarget;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\RateLimiter;
use OCA\OpenRegister\Notifications\Service\Notification\RateLimitSubject;
use OCA\OpenRegister\Notifications\Service\Notification\RuleFiring;
use OCA\OpenRegister\Notifications\Service\Notification\LocalisedTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\RuleMessageRenderer;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Public methods of three Notifications classes that tests only reached through other methods.
 */
class NotificationsRendererLimiterDirectTest extends TestCase
{
    /**
     * The declared body fills placeholders from the object's data.
     *
     * @return void
     */
    public function testDeclaredBodyRendersTheMessageTemplate(): void
    {
        self::assertSame('Zaak Z-1 is open', $this->renderer()->declaredBody($this->target(['message' => 'Zaak {{ number }} is open'], 'nl')));
    }//end testDeclaredBodyRendersTheMessageTemplate()

    /**
     * A locale map picks the recipient's language first, then the declared default.
     *
     * @return void
     */
    public function testDeclaredBodyPicksTheRecipientsLanguage(): void
    {
        $spec = ['message' => ['defaultLocale' => 'nl', 'nl' => 'Zaak {{ number }}', 'en' => 'Case {{ number }}']];

        self::assertSame('Case Z-1', $this->renderer()->declaredBody($this->target($spec, 'en')));
        self::assertSame('Zaak Z-1', $this->renderer()->declaredBody($this->target($spec, 'de')));
    }//end testDeclaredBodyPicksTheRecipientsLanguage()

    /**
     * Without a template, or with an empty one, the declared body is empty.
     *
     * @return void
     */
    public function testDeclaredBodyWithoutTemplateIsEmpty(): void
    {
        self::assertSame('', $this->renderer()->declaredBody($this->target([], 'nl')));
        self::assertSame('', $this->renderer()->declaredBody($this->target(['message' => ''], 'nl')));
    }//end testDeclaredBodyWithoutTemplateIsEmpty()

    /**
     * consume() draws from the same per-rule bucket as tryConsume().
     *
     * @return void
     */
    public function testConsumeSharesTheRuleBucket(): void
    {
        $limiter  = $this->limiter($this->arrayCache());
        $override = ['bucketSize' => 2, 'refillSecondsPerToken' => 3600];
        $subject  = new RateLimitSubject(ruleId: 'rule-a', recipient: 'sanne');

        self::assertTrue($limiter->consume($subject, $override));
        self::assertTrue($limiter->tryConsume('rule-a', 'sanne', $override));
        self::assertFalse($limiter->consume($subject, $override));
        self::assertTrue($limiter->consume(new RateLimitSubject(ruleId: 'rule-b', recipient: 'sanne'), $override));
    }//end testConsumeSharesTheRuleBucket()

    /**
     * An empty rule id or recipient is never limited.
     *
     * @return void
     */
    public function testConsumeBypassesEmptySubjects(): void
    {
        $limiter  = $this->limiter($this->arrayCache());
        $override = ['bucketSize' => 1, 'refillSecondsPerToken' => 3600];

        for ($i = 0; $i < 3; $i++) {
            self::assertTrue($limiter->consume(new RateLimitSubject(ruleId: '', recipient: 'sanne'), $override));
            self::assertTrue($limiter->consume(new RateLimitSubject(ruleId: 'rule-a', recipient: ''), $override));
        }
    }//end testConsumeBypassesEmptySubjects()

    /**
     * Without a cache backend every message passes.
     *
     * @return void
     */
    public function testConsumeWithoutCacheFailsOpen(): void
    {
        $limiter  = $this->limiter(null);
        $override = ['bucketSize' => 1, 'refillSecondsPerToken' => 3600];
        $subject  = new RateLimitSubject(ruleId: 'rule-a', recipient: 'sanne');

        self::assertTrue($limiter->consume($subject, $override));
        self::assertTrue($limiter->consume($subject, $override));
    }//end testConsumeWithoutCacheFailsOpen()

    /**
     * The example-set part names its rows 'timeline entry'.
     *
     * @return void
     */
    public function testTimelineEntriesNoun(): void
    {
        $rows = new ExampleSetTimelineEntries($this->createMock(ContainerInterface::class));

        self::assertSame('timeline entry', $rows->noun());
        self::assertSame('timelineEntries', $rows->part());
    }//end testTimelineEntriesNoun()

    /**
     * A renderer with the real templating.
     *
     * @return RuleMessageRenderer
     */
    private function renderer(): RuleMessageRenderer
    {
        $logger = $this->createMock(LoggerInterface::class);

        return new RuleMessageRenderer(new LocalisedTemplating(new NotificationTemplating(logger: $logger), ['nl']), null, $logger);
    }//end renderer()

    /**
     * A message target for a rule spec over an object with number Z-1.
     *
     * @param array<string, mixed> $spec   The rule spec.
     * @param string               $locale The recipient locale.
     *
     * @return MessageTarget
     */
    private function target(array $spec, string $locale): MessageTarget
    {
        $object = new ObjectEntity();
        $object->setObject(['number' => 'Z-1']);

        return new MessageTarget(new RuleFiring(new \OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule('rule-1', $spec, new Schema(), 'object_created'), $object, []), $locale);
    }//end target()

    /**
     * A limiter with app-config defaults and a fixed clock.
     *
     * @param ICache|null $cache The cache, or null when the backend is down.
     *
     * @return RateLimiter
     */
    private function limiter(?ICache $cache): RateLimiter
    {
        $config = $this->createMock(IAppConfig::class);
        $config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default): string => $default);
        $config->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default): int => $default);
        $config->method('getValueBool')->willReturnCallback(static fn (string $app, string $key, bool $default = false): bool => $default);

        $factory = $this->createMock(ICacheFactory::class);
        if ($cache === null) {
            $factory->method('createDistributed')->willThrowException(new \RuntimeException('no cache'));
        } else {
            $factory->method('createDistributed')->willReturn($cache);
        }

        return new RateLimiter($factory, $config, $this->createMock(LoggerInterface::class), static fn (): int => 1000);
    }//end limiter()

    /**
     * An ICache backed by an array.
     *
     * @return ICache
     */
    private function arrayCache(): ICache
    {
        $store = [];
        $cache = $this->createMock(ICache::class);
        $cache->method('get')->willReturnCallback(static function (string $key) use (&$store) {
            return ($store[$key] ?? null);
        });
        $cache->method('set')->willReturnCallback(static function (string $key, $value) use (&$store): bool {
            $store[$key] = $value;
            return true;
        });
        $cache->method('hasKey')->willReturnCallback(static function (string $key) use (&$store): bool {
            return array_key_exists($key, $store);
        });

        return $cache;
    }//end arrayCache()
}//end class
