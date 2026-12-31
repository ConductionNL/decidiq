<?php

/**
 * Tests for AnnotationInput.
 *
 * @category  Test
 * @package   OCA\Decidiq\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/decidiq
 *
 * @spec openspec/changes/archive/2026-11-29-document-annotations/specs/document-annotations/spec.md#requirement-req-ann-001-annotation-is-an-openregister-object-anchored-to-a-document-version
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\AnnotationRefusedException;
use OCA\Decidiq\Service\AnnotationInput;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The anchor, content and context checks of an annotation body.
 */
#[CoversClass(\OCA\Decidiq\Service\AnnotationInput::class)]
#[UsesClass(\OCA\Decidiq\Exception\AnnotationRefusedException::class)]
class AnnotationInputTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The input under test.
	 *
	 * @var AnnotationInput
	 */
	private AnnotationInput $input;

	/**
	 * Build the input over a mocked object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->input   = new AnnotationInput(objectService: $this->objects);
	}//end setUp()

	/**
	 * Assert that a call is refused with a given message.
	 *
	 * @param callable $call    The call
	 * @param string   $message The expected message
	 *
	 * @return AnnotationRefusedException
	 */
	private function refused(callable $call, string $message): AnnotationRefusedException {
		try {
			$call();
		} catch (AnnotationRefusedException $e) {
			$this->assertSame($message, $e->getMessage());
			return $e;
		}

		$this->fail('Expected refusal: ' . $message);
	}//end refused()

	/**
	 * An entity returning an object.
	 *
	 * @param array<string, mixed> $object The object
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(array $object): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($object);
		return $entity;
	}//end entity()

	/**
	 * A highlight with areas and a quote is shaped.
	 *
	 * @return void
	 */
	public function testHighlightAnchorWithQuote(): void {
		$result = $this->input->anchor(data: [
			'annotationType' => 'highlight',
			'page' => '3',
			'quads' => [[0, 0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 1]],
			'quote' => 'Quoted text',
		]);

		$this->assertSame(
			[
				'annotationType' => 'highlight',
				'page' => 3,
				'quads' => [[0.0, 0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 1.0]],
				'quote' => 'Quoted text',
			],
			$result
		);
	}//end testHighlightAnchorWithQuote()

	/**
	 * A blank or non-string quote is left out.
	 *
	 * @return void
	 */
	public function testHighlightBlankQuoteIsDropped(): void {
		$result = $this->input->anchor(data: ['annotationType' => 'highlight', 'page' => 1, 'quads' => [[0, 0, 0, 0, 0, 0, 0, 0]], 'quote' => '   ']);
		$this->assertArrayNotHasKey('quote', $result);

		$result = $this->input->anchor(data: ['annotationType' => 'highlight', 'page' => 1, 'quads' => [[0, 0, 0, 0, 0, 0, 0, 0]], 'quote' => 12]);
		$this->assertArrayNotHasKey('quote', $result);
	}//end testHighlightBlankQuoteIsDropped()

	/**
	 * A quote longer than the maximum is refused with the maximum as parameter.
	 *
	 * @return void
	 */
	public function testHighlightQuoteTooLong(): void {
		$e = $this->refused(
			fn () => $this->input->anchor(data: ['annotationType' => 'highlight', 'page' => 1, 'quads' => [[0, 0, 0, 0, 0, 0, 0, 0]], 'quote' => str_repeat('é', 2001)]),
			'The quote can be at most 2000 characters.'
		);
		$this->assertSame('The quote can be at most %s characters.', $e->getSource());
		$this->assertSame(['2000'], $e->getParams());

		$ok = $this->input->anchor(data: ['annotationType' => 'highlight', 'page' => 1, 'quads' => [[0, 0, 0, 0, 0, 0, 0, 0]], 'quote' => str_repeat('é', 2000)]);
		$this->assertSame(2000, mb_strlen($ok['quote']));
	}//end testHighlightQuoteTooLong()

	/**
	 * An unknown type is refused.
	 *
	 * @return void
	 */
	public function testUnknownTypeRefused(): void {
		$this->refused(fn () => $this->input->anchor(data: ['annotationType' => 'circle', 'page' => 1]), 'Choose a highlight, a sticky note or a drawing.');
		$this->refused(fn () => $this->input->anchor(data: []), 'Choose a highlight, a sticky note or a drawing.');
	}//end testUnknownTypeRefused()

	/**
	 * Pages that are missing, non-numeric, below one or fractional are refused.
	 *
	 * @return void
	 */
	public function testBadPagesRefused(): void {
		foreach ([null, 'abc', 0, -1, '0', 1.5, '2.5'] as $page) {
			$this->refused(
				fn () => $this->input->anchor(data: ['annotationType' => 'sticky-note', 'page' => $page, 'point' => ['x' => 0.5, 'y' => 0.5]]),
				'The page number must be 1 or higher.'
			);
		}

		$result = $this->input->anchor(data: ['annotationType' => 'sticky-note', 'page' => 2.0, 'point' => ['x' => 0.5, 'y' => 0.5]]);
		$this->assertSame(2, $result['page']);
	}//end testBadPagesRefused()

	/**
	 * A sticky note gets its point as floats.
	 *
	 * @return void
	 */
	public function testStickyNoteAnchor(): void {
		$result = $this->input->anchor(data: ['annotationType' => 'sticky-note', 'page' => 1, 'point' => ['x' => 1, 'y' => 0]]);
		$this->assertSame(['annotationType' => 'sticky-note', 'page' => 1, 'point' => ['x' => 1.0, 'y' => 0.0]], $result);
	}//end testStickyNoteAnchor()

	/**
	 * A sticky note without a valid point is refused.
	 *
	 * @return void
	 */
	public function testStickyNoteBadPointRefused(): void {
		$points = [
			null,
			'0.5,0.5',
			['y' => 0.5],
			['x' => 0.5],
			['x' => 1.1, 'y' => 0.5],
			['x' => 0.5, 'y' => -0.1],
			['x' => '0.5', 'y' => 0.5],
		];
		foreach ($points as $point) {
			$this->refused(
				fn () => $this->input->anchor(data: ['annotationType' => 'sticky-note', 'page' => 1, 'point' => $point]),
				'Place the sticky note on the page.'
			);
		}
	}//end testStickyNoteBadPointRefused()

	/**
	 * A drawing of two or more points is shaped.
	 *
	 * @return void
	 */
	public function testDrawingAnchor(): void {
		$result = $this->input->anchor(data: ['annotationType' => 'drawing', 'page' => 4, 'path' => [[0, 0], [0.5, 1]]]);
		$this->assertSame(['annotationType' => 'drawing', 'page' => 4, 'path' => [[0.0, 0.0], [0.5, 1.0]]], $result);
	}//end testDrawingAnchor()

	/**
	 * A drawing of one point is refused.
	 *
	 * @return void
	 */
	public function testDrawingOnePointRefused(): void {
		$this->refused(
			fn () => $this->input->anchor(data: ['annotationType' => 'drawing', 'page' => 1, 'path' => [[0.1, 0.1]]]),
			'A drawing needs at least two points.'
		);
	}//end testDrawingOnePointRefused()

	/**
	 * Malformed point lists are refused with the field name.
	 *
	 * @return void
	 */
	public function testMalformedPointsRefused(): void {
		$this->refused(fn () => $this->input->anchor(data: ['annotationType' => 'drawing', 'page' => 1]), 'Path must hold between 1 and 5000 entries.');
		$this->refused(fn () => $this->input->anchor(data: ['annotationType' => 'drawing', 'page' => 1, 'path' => []]), 'Path must hold between 1 and 5000 entries.');
		$this->refused(
			fn () => $this->input->anchor(data: ['annotationType' => 'drawing', 'page' => 1, 'path' => array_fill(0, 5001, [0, 0])]),
			'Path must hold between 1 and 5000 entries.'
		);
		$this->refused(
			fn () => $this->input->anchor(data: ['annotationType' => 'highlight', 'page' => 1, 'quads' => array_fill(0, 201, [0, 0, 0, 0, 0, 0, 0, 0])]),
			'Quads must hold between 1 and 200 entries.'
		);
		$this->refused(fn () => $this->input->anchor(data: ['annotationType' => 'drawing', 'page' => 1, 'path' => ['x']]), 'Each entry of path must hold 2 numbers.');
		$this->refused(fn () => $this->input->anchor(data: ['annotationType' => 'drawing', 'page' => 1, 'path' => [[0, 0, 0]]]), 'Each entry of path must hold 2 numbers.');
		$this->refused(fn () => $this->input->anchor(data: ['annotationType' => 'drawing', 'page' => 1, 'path' => [[0, 2]]]), 'Positions in path must lie between 0 and 1.');
		$this->refused(fn () => $this->input->anchor(data: ['annotationType' => 'highlight', 'page' => 1, 'quads' => [[0, 0, 0, 0, 0, 0, 0, '0']]]), 'Positions in quads must lie between 0 and 1.');

		$max = $this->input->anchor(data: ['annotationType' => 'highlight', 'page' => 1, 'quads' => array_fill(0, 200, [0, 0, 0, 0, 0, 0, 0, 0])]);
		$this->assertCount(200, $max['quads']);
	}//end testMalformedPointsRefused()

	/**
	 * Content takes the note text and the given colour.
	 *
	 * @return void
	 */
	public function testContentWithBodyAndColour(): void {
		$this->assertSame(['bodyText' => 'Note', 'color' => 'red'], $this->input->content(data: ['bodyText' => 'Note', 'color' => 'red'], stored: ['color' => 'blue']));
	}//end testContentWithBodyAndColour()

	/**
	 * Without a colour the stored one is kept, then yellow; no body key without bodyText.
	 *
	 * @return void
	 */
	public function testContentColourFallbacks(): void {
		$this->assertSame(['color' => 'blue'], $this->input->content(data: [], stored: ['color' => 'blue']));
		$this->assertSame(['color' => 'yellow'], $this->input->content(data: [], stored: []));
		$this->assertSame(['bodyText' => '', 'color' => 'yellow'], $this->input->content(data: ['bodyText' => null], stored: []));
	}//end testContentColourFallbacks()

	/**
	 * An unknown colour and a too-long note are refused.
	 *
	 * @return void
	 */
	public function testContentRefusals(): void {
		$this->refused(fn () => $this->input->content(data: ['color' => 'purple'], stored: []), 'Choose yellow, blue, red or green.');
		$this->refused(fn () => $this->input->content(data: [], stored: ['color' => 'pink']), 'Choose yellow, blue, red or green.');
		$e = $this->refused(fn () => $this->input->content(data: ['bodyText' => str_repeat('a', 4001)], stored: []), 'The note can be at most 4000 characters.');
		$this->assertSame(['4000'], $e->getParams());
		$this->assertSame(4000, strlen($this->input->content(data: ['bodyText' => str_repeat('a', 4000)], stored: [])['bodyText']));
	}//end testContentRefusals()

	/**
	 * Context without references is empty and reads nothing.
	 *
	 * @return void
	 */
	public function testContextEmpty(): void {
		$this->objects->expects($this->never())->method('find');
		$this->assertSame([], $this->input->context(data: ['document' => '  ', 'agendaItem' => '']));
		$this->assertSame(['document' => 'doc-1'], $this->input->context(data: ['document' => ' doc-1 ']));
	}//end testContextEmpty()

	/**
	 * The meeting is taken from the agenda item and checked.
	 *
	 * @return void
	 */
	public function testContextMeetingFromAgendaItem(): void {
		$calls = [];
		$this->objects->expects($this->exactly(2))->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options=null) use (&$calls) {
				$calls[] = [$id, $options->schema, $options->register];
				return $id === 'item-1' ? $this->entity(['meeting' => ' meet-1 ']) : $this->entity(['id' => 'meet-1']);
			}
		);

		$result = $this->input->context(data: ['agendaItem' => 'item-1', 'document' => 'doc-1']);

		$this->assertSame(['document' => 'doc-1', 'agendaItem' => 'item-1', 'meeting' => 'meet-1'], $result);
		$this->assertSame([['item-1', 'agenda-item', 'decidiq'], ['meet-1', 'meeting', 'decidiq']], $calls);
	}//end testContextMeetingFromAgendaItem()

	/**
	 * A given meeting wins over the agenda item's.
	 *
	 * @return void
	 */
	public function testContextGivenMeetingKept(): void {
		$this->objects->method('find')->willReturnCallback(
			fn (int|string $id) => $this->entity(['meeting' => 'other'])
		);

		$result = $this->input->context(data: ['agendaItem' => 'item-1', 'meeting' => 'meet-9']);
		$this->assertSame('meet-9', $result['meeting']);
	}//end testContextGivenMeetingKept()

	/**
	 * An agenda item without a meeting leaves the meeting out.
	 *
	 * @return void
	 */
	public function testContextAgendaItemWithoutMeeting(): void {
		$this->objects->expects($this->once())->method('find')->willReturn($this->entity(['title' => 'x']));
		$this->assertSame(['agendaItem' => 'item-1'], $this->input->context(data: ['agendaItem' => 'item-1']));
	}//end testContextAgendaItemWithoutMeeting()

	/**
	 * An agenda item that does not resolve is refused, whether thrown or null.
	 *
	 * @return void
	 */
	public function testContextAgendaItemNotFound(): void {
		$this->objects->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->refused(fn () => $this->input->context(data: ['agendaItem' => 'item-1']), 'The agenda item was not found.');

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn(null);
		$input = new AnnotationInput(objectService: $objects);
		$this->refused(fn () => $input->context(data: ['agendaItem' => 'item-1']), 'The agenda item was not found.');
	}//end testContextAgendaItemNotFound()

	/**
	 * A meeting that does not resolve is refused.
	 *
	 * @return void
	 */
	public function testContextMeetingNotFound(): void {
		$this->objects->expects($this->once())->method('find')->willReturn(null);
		$this->refused(fn () => $this->input->context(data: ['meeting' => 'meet-1']), 'The meeting was not found.');
	}//end testContextMeetingNotFound()
}//end class
