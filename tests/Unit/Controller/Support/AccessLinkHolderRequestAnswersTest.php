<?php

/**
 * Unit tests for the access-link controller's request reads and fixed answers.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AccessLinkAnswers;
use OCA\OpenRegister\Controller\Support\AccessLinkHolderRequest;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Sharing\LinkFile;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The request reads trim and normalise what the holder sent; the answers are fixed shapes.
 */
#[CoversClass(AccessLinkHolderRequest::class)]
#[CoversClass(AccessLinkAnswers::class)]
class AccessLinkHolderRequestAnswersTest extends TestCase {

	/**
	 * A blank header falls back to the trimmed `password` parameter.
	 *
	 * @return void
	 */
	public function testABlankHeaderFallsBackToTheParameter(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn('  ');
		$request->method('getParam')->willReturnMap([['password', null, ' s3cret ']]);

		$this->assertSame('s3cret', (new AccessLinkHolderRequest(request: $request))->password());
	}//end testABlankHeaderFallsBackToTheParameter()

	/**
	 * Capabilities as text split on commas; a list keeps only its strings.
	 *
	 * @return void
	 */
	public function testCapabilitiesSplitTextAndKeepStrings(): void {
		$text = $this->createMock(IRequest::class);
		$text->method('getParam')->willReturn('read,comment');
		$this->assertSame(['read', 'comment'], (new AccessLinkHolderRequest(request: $text))->capabilitiesParam());

		$list = $this->createMock(IRequest::class);
		$list->method('getParam')->willReturn(['read', 7, 'upload']);
		$this->assertSame(['read', 'upload'], (new AccessLinkHolderRequest(request: $list))->capabilitiesParam());
	}//end testCapabilitiesSplitTextAndKeepStrings()

	/**
	 * The use carries the act, the object and the caller's address.
	 *
	 * @return void
	 */
	public function testTheUseCarriesTheCallersAddress(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn('192.0.2.7');
		$object = new ObjectEntity();

		$use = (new AccessLinkHolderRequest(request: $request))->useOf(act: 'read', object: $object);

		$this->assertSame('read', $use->act);
		$this->assertSame($object, $use->object);
		$this->assertSame('192.0.2.7', $use->ipAddress);
	}//end testTheUseCarriesTheCallersAddress()

	/**
	 * The fixed answers: 404, 400 with the message, 403 with the link's capabilities.
	 *
	 * @return void
	 */
	public function testTheAnswersHaveTheirStatusAndBody(): void {
		$answers = new AccessLinkAnswers();

		$this->assertSame(Http::STATUS_NOT_FOUND, $answers->notFound()->getStatus());
		$this->assertSame(['message' => 'Not Found'], $answers->notFound()->getData());

		$bad = $answers->badRequest(message: 'No.');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $bad->getStatus());
		$this->assertSame(['message' => 'No.'], $bad->getData());

		$link = $this->createMock(AccessLink::class);
		$link->method('declaredCapabilities')->willReturn(['read']);
		$refused = $answers->capabilityRefused(link: $link);
		$this->assertSame(Http::STATUS_FORBIDDEN, $refused->getStatus());
		$this->assertSame(['read'], $refused->getData()['capabilities']);
	}//end testTheAnswersHaveTheirStatusAndBody()

	/**
	 * An upload needs a name and content; base64 content is decoded strictly.
	 *
	 * @return void
	 */
	public function testAnUploadReadsNameAndContent(): void {
		$missing = $this->createMock(IRequest::class);
		$missing->method('getParam')->willReturnMap([['name', null, 'a.txt'], ['content', null, null]]);
		$this->assertSame('An upload needs a name and content.', (new AccessLinkHolderRequest(request: $missing))->upload());

		$bad = $this->createMock(IRequest::class);
		$bad->method('getParam')->willReturnMap([['name', null, 'a.txt'], ['content', null, '!!'], ['encoding', null, 'base64']]);
		$this->assertSame('The upload content is not valid base64.', (new AccessLinkHolderRequest(request: $bad))->upload());

		$good = $this->createMock(IRequest::class);
		$good->method('getParam')->willReturnMap([['name', null, ' a.txt '], ['content', null, 'aGk='], ['encoding', null, 'base64']]);
		$file = (new AccessLinkHolderRequest(request: $good))->upload();
		$this->assertInstanceOf(LinkFile::class, $file);
		$this->assertSame('a.txt', $file->fileName);
		$this->assertSame('hi', $file->content);
	}//end testAnUploadReadsNameAndContent()
}//end class
