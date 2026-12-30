<?php

/**
 * Characterisation tests for the capacity rule RelationDecisionService applies to a decision body.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Decision
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Decision;

use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicyReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Service\Decision\DecisionOwnership;
use OCA\OpenRegister\Service\Decision\DecisionService;
use OCA\OpenRegister\Service\Decision\RelationDecisionGuards;
use OCA\OpenRegister\Service\Decision\RelationDecisionService;
use OCA\OpenRegister\Service\Decision\RelationDecisionStores;
use OCA\OpenRegister\Service\Decision\ReviewPolicyResolver;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Decision\RelationDecisionService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\RelationDecisionStores::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CapacityPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\RelationDecisionGuards::class)]
class RelationDecisionCapacityRuleTest extends TestCase
{
    private function service(?CapacityPolicyReaderInterface $settings = null): RelationDecisionService
    {
        return new RelationDecisionService(
            new RelationDecisionStores(
                $this->createMock(EntityMentionDecisionsInterface::class),
                $this->createMock(DecisionService::class),
                $this->createMock(IDBConnection::class)
            ),
            $this->createMock(DecisionOwnership::class),
            $this->createMock(ReviewPolicyResolver::class),
            new RelationDecisionGuards(fileSettings: $settings)
        );
    }//end service()

    private function apply(RelationDecisionService $service, array $body): array
    {
        $method = new ReflectionMethod(RelationDecisionService::class, 'withCapacityRule');
        $method->setAccessible(true);
        return $method->invoke($service, $body);
    }//end apply()

    public function testABodyWithoutACapacityIsLeftAlone(): void
    {
        $this->assertSame(['bases' => ['x']], $this->apply($this->service(), ['bases' => ['x']]));
    }//end testABodyWithoutACapacityIsLeftAlone()

    public function testAnUnknownCapacityValueIsLeftForTheMapper(): void
    {
        $this->assertSame(['capacity' => 'nope'], $this->apply($this->service(), ['capacity' => 'nope']));
    }//end testAnUnknownCapacityValueIsLeftForTheMapper()

    public function testTheDefaultPolicyReleasesAPublicOffice(): void
    {
        $body = $this->apply($this->service(), ['capacity' => CapacityPolicy::PUBLIC_OFFICE]);

        $this->assertTrue($body['skipAnonymization']);
        $this->assertArrayNotHasKey('bases', $body);
    }//end testTheDefaultPolicyReleasesAPublicOffice()

    public function testTheDefaultPolicyWithholdsAPrivatePersonUnderItsGround(): void
    {
        $body = $this->apply($this->service(), ['capacity' => CapacityPolicy::PRIVATE]);

        $this->assertFalse($body['skipAnonymization']);
        $this->assertSame(['5.1.2e'], $body['bases']);
    }//end testTheDefaultPolicyWithholdsAPrivatePersonUnderItsGround()

    public function testTheReviewersOwnDecisionAndGroundsWinOverThePolicy(): void
    {
        $body = $this->apply(
            $this->service(),
            ['capacity' => CapacityPolicy::PRIVATE, 'skipAnonymization' => true, 'bases' => ['art6']]
        );

        $this->assertTrue($body['skipAnonymization']);
        $this->assertSame(['art6'], $body['bases']);
    }//end testTheReviewersOwnDecisionAndGroundsWinOverThePolicy()

    public function testTheOrganisationsPolicyReplacesTheDefault(): void
    {
        $settings = $this->createMock(CapacityPolicyReaderInterface::class);
        $settings->method('capacityPolicy')->willReturn(
            CapacityPolicy::fromStored(stored: [CapacityPolicy::PRIVATE => ['decision' => 'release']])
        );

        $body = $this->apply($this->service($settings), ['capacity' => CapacityPolicy::PRIVATE]);

        $this->assertTrue($body['skipAnonymization']);
        $this->assertArrayNotHasKey('bases', $body);
    }//end testTheOrganisationsPolicyReplacesTheDefault()

    public function testAWithholdRuleWithoutAGroundAddsNoBases(): void
    {
        $settings = $this->createMock(CapacityPolicyReaderInterface::class);
        $settings->method('capacityPolicy')->willReturn(
            CapacityPolicy::fromStored(stored: [CapacityPolicy::PUBLIC_OFFICE => ['decision' => 'withhold']])
        );

        $body = $this->apply($this->service($settings), ['capacity' => CapacityPolicy::PUBLIC_OFFICE]);

        $this->assertFalse($body['skipAnonymization']);
        $this->assertArrayNotHasKey('bases', $body);
    }//end testAWithholdRuleWithoutAGroundAddsNoBases()
}//end class
