<?php

/**
 * Unit tests for OpenAnonymiserTransport.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\OpenAnonymiserTransport;
use OCA\OpenRegister\Service\Anonymisation\TextDisclosureSource;
use PHPUnit\Framework\TestCase;

/**
 * The transport builds the analyze call for its external endpoint.
 */
class OpenAnonymiserTransportTest extends TestCase
{


    /**
     * The call posts to the endpoint's analyze path with the transport's auth headers and the given source.
     *
     * @return void
     */
    public function testAnalyzeCallTargetsTheEndpointWithItsHeadersAndSource(): void
    {
        $transport = new OpenAnonymiserTransport(endpoint: 'https://anon.example', useExternal: true, authHeaders: ['X-Api-Key: k']);
        $source    = new TextDisclosureSource(sourceType: 'file', sourceId: 42);

        $call = $transport->analyzeCall(requestBody: ['text' => 'Jan'], source: $source);

        $this->assertSame(expected: 'https://anon.example/api/v1/analyze', actual: $call->url);
        $this->assertSame(expected: ['text' => 'Jan'], actual: $call->requestBody);
        $this->assertSame(expected: 'OpenAnonymiser', actual: $call->serviceName);
        $this->assertSame(expected: ['X-Api-Key: k'], actual: $call->extraHeaders);
        $this->assertSame(expected: $source, actual: $call->source);

    }//end testAnalyzeCallTargetsTheEndpointWithItsHeadersAndSource()


    /**
     * Without a known source document the call carries none.
     *
     * @return void
     */
    public function testAnalyzeCallWithoutSourceCarriesNone(): void
    {
        $transport = new OpenAnonymiserTransport(endpoint: 'http://local', useExternal: false);

        $call = $transport->analyzeCall(requestBody: [], source: null);

        $this->assertSame(expected: 'http://local/api/v1/analyze', actual: $call->url);
        $this->assertSame(expected: [], actual: $call->extraHeaders);
        $this->assertNull(actual: $call->source);

    }//end testAnalyzeCallWithoutSourceCarriesNone()


}//end class
