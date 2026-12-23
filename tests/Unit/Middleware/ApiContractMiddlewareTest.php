<?php

/**
 * Unit tests for the API contract middleware.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Middleware
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Middleware;

use OCA\Decidiq\Middleware\ApiContractMiddleware;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

/**
 * Pins the `API-Version` header, the deprecation of unversioned paths and the
 * problem details shape of API errors.
 */
#[CoversClass(\OCA\Decidiq\Middleware\ApiContractMiddleware::class)]
#[UsesClass(\OCA\Decidiq\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\Decidiq\Middleware\Support\StandardProtocolPaths::class)]
class ApiContractMiddlewareTest extends TestCase {

	/**
	 * Run the middleware for a request on the given path.
	 *
	 * @param string|false $path     The request path info.
	 * @param Response     $response   The controller response.
	 * @param string|null  $requestUri The request URI; by default the path under /index.php.
	 *
	 * @return Response The decorated response.
	 */
	private function decorate(string|false $path, Response $response, ?string $requestUri = null): Response {
		$request = $this->createMock(type: IRequest::class);
		$request->method('getPathInfo')->willReturn($path);
		$request->method('getRequestUri')->willReturn($requestUri ?? '/index.php'.(string) $path.'?q=1');
		$appManager = $this->createMock(type: IAppManager::class);
		$appManager->method('getAppVersion')->willReturn('1.2.3');

		return (new ApiContractMiddleware(request: $request, appManager: $appManager))
			->afterController(controller: null, methodName: 'any', response: $response);
	}//end decorate()

	/**
	 * A successful API response carries the installed version and keeps its body.
	 *
	 * @return void
	 */
	public function testApiResponseCarriesTheVersionHeader(): void {
		$response = $this->decorate(path: '/apps/decidiq/api/things', response: new JSONResponse(data: ['id' => 1]));

		$this->assertSame(expected: '1.2.3', actual: $this->headersOf(response: $response)['API-Version']);
		$this->assertSame(expected: ['id' => 1], actual: $response->getData());
		$this->assertSame(expected: 'application/json; charset=utf-8', actual: $this->headersOf(response: $response)['Content-Type']);
	}//end testApiResponseCarriesTheVersionHeader()

	/**
	 * A page response outside the API is left alone.
	 *
	 * @return void
	 */
	public function testNonApiResponseIsUntouched(): void {
		$response = $this->decorate(path: '/apps/decidiq/', response: new JSONResponse(data: ['error' => 'x'], statusCode: 404));

		$this->assertArrayNotHasKey(key: 'API-Version', array: $this->headersOf(response: $response));
		$this->assertSame(expected: ['error' => 'x'], actual: $response->getData());

		$missing = $this->decorate(path: false, response: new JSONResponse(data: []));
		$this->assertArrayNotHasKey(key: 'API-Version', array: $this->headersOf(response: $missing));
	}//end testNonApiResponseIsUntouched()

	/**
	 * A JSON error becomes problem details and keeps the members it had.
	 *
	 * @return void
	 */
	public function testJsonErrorBecomesProblemDetails(): void {
		$response = $this->decorate(
			path: '/apps/decidiq/api/v1/things/7',
			response: new JSONResponse(data: ['error' => 'Thing not found'], statusCode: 404)
		);

		$expected = [
			'type'   => 'about:blank',
			'title'  => 'Not Found',
			'status' => 404,
			'detail' => 'Thing not found',
			'error'  => 'Thing not found',
		];
		$this->assertSame(expected: $expected, actual: $response->getData());
		$this->assertSame(expected: ApiContractMiddleware::PROBLEM_CONTENT_TYPE, actual: $this->headersOf(response: $response)['Content-Type']);
		$this->assertSame(expected: '1.2.3', actual: $this->headersOf(response: $response)['API-Version']);
	}//end testJsonErrorBecomesProblemDetails()

	/**
	 * `message` is used as detail when there is no `detail`, and an unknown status still gets a title.
	 *
	 * @return void
	 */
	public function testMessageIsUsedAsDetailAndUnknownStatusHasATitle(): void {
		$response = $this->decorate(
			path: '/apps/decidiq/api/v1/things',
			response: new JSONResponse(data: ['message' => 'Teapot', 'error' => 'ignored'], statusCode: 418)
		);

		$data = $response->getData();
		$this->assertSame(expected: 'Error', actual: $data['title']);
		$this->assertSame(expected: 'Teapot', actual: $data['detail']);
		$this->assertSame(expected: 418, actual: $data['status']);
	}//end testMessageIsUsedAsDetailAndUnknownStatusHasATitle()

	/**
	 * A body that uses a problem member for something else, or is a list, keeps its shape.
	 *
	 * @return void
	 */
	public function testConflictingOrListBodiesAreLeftAlone(): void {
		$conflict = $this->decorate(
			path: '/apps/decidiq/api/v1/things',
			response: new JSONResponse(data: ['status' => 'error', 'message' => 'No'], statusCode: 400)
		);
		$this->assertSame(expected: ['status' => 'error', 'message' => 'No'], actual: $conflict->getData());
		$this->assertSame(expected: 'application/json; charset=utf-8', actual: $this->headersOf(response: $conflict)['Content-Type']);

		$list = $this->decorate(path: '/apps/decidiq/api/v1/things', response: new JSONResponse(data: ['a', 'b'], statusCode: 400));
		$this->assertSame(expected: ['a', 'b'], actual: $list->getData());
	}//end testConflictingOrListBodiesAreLeftAlone()

	/**
	 * A body that already is problem details is kept, and an empty body gets the members.
	 *
	 * @return void
	 */
	public function testExistingProblemAndEmptyBodies(): void {
		$problem = ['type' => 'about:blank', 'title' => 'Forbidden', 'status' => 403, 'detail' => 'No access'];
		$kept    = $this->decorate(path: '/apps/decidiq/api/v1/things', response: new JSONResponse(data: $problem, statusCode: 403));
		$this->assertSame(expected: $problem, actual: $kept->getData());

		$empty = $this->decorate(path: '/apps/decidiq/api/v1/things', response: new JSONResponse(data: [], statusCode: 500));
		$this->assertSame(expected: ['type' => 'about:blank', 'title' => 'Internal Server Error', 'status' => 500], actual: $empty->getData());
	}//end testExistingProblemAndEmptyBodies()

	/**
	 * A non-JSON error response gets the header but no body rewrite.
	 *
	 * @return void
	 */
	public function testNonJsonErrorOnlyGetsTheHeader(): void {
		$response = $this->decorate(path: '/apps/decidiq/api/files', response: new DataDisplayResponse(data: 'gone', statusCode: 410));

		$this->assertSame(expected: '1.2.3', actual: $this->headersOf(response: $response)['API-Version']);
		$this->assertSame(expected: 'gone', actual: $response->getData());
	}//end testNonJsonErrorOnlyGetsTheHeader()

	/**
	 * An unversioned API path keeps its error body and content type; it only gains headers.
	 *
	 * @return void
	 */
	public function testUnversionedErrorKeepsItsBodyAndContentType(): void {
		$response = $this->decorate(
			path: '/apps/decidiq/api/things/7/parts',
			response: new JSONResponse(data: ['error' => 'Thing not found'], statusCode: 404)
		);

		$headers = $this->headersOf(response: $response);
		$this->assertSame(expected: ['error' => 'Thing not found'], actual: $response->getData());
		$this->assertSame(expected: 'application/json; charset=utf-8', actual: $headers['Content-Type']);
		$this->assertSame(expected: '1.2.3', actual: $headers['API-Version']);
		$this->assertArrayHasKey(key: 'Deprecation', array: $headers);
	}//end testUnversionedErrorKeepsItsBodyAndContentType()

	/**
	 * An unversioned API path keeps answering and names its `/api/v1/` successor.
	 *
	 * @return void
	 */
	public function testUnversionedPathAnnouncesItsSuccessor(): void {
		$response = $this->decorate(path: '/apps/decidiq/api/things/7/parts', response: new JSONResponse(data: ['id' => 7]));
		$headers  = $this->headersOf(response: $response);

		$this->assertSame(expected: ['id' => 7], actual: $response->getData());
		$this->assertSame(expected: '@1794441600', actual: $headers['Deprecation']);
		$this->assertSame(expected: '</index.php/apps/decidiq/api/v1/things/7/parts>; rel="successor-version"', actual: $headers['Link']);
	}//end testUnversionedPathAnnouncesItsSuccessor()

	/**
	 * A versioned API path is not deprecated, and still carries the version.
	 *
	 * @return void
	 */
	public function testVersionedPathIsNotDeprecated(): void {
		$headers = $this->headersOf(response: $this->decorate(path: '/apps/decidiq/api/v1/things/7', response: new JSONResponse(data: [])));

		$this->assertSame(expected: '1.2.3', actual: $headers['API-Version']);
		$this->assertArrayNotHasKey(key: 'Deprecation', array: $headers);
		$this->assertArrayNotHasKey(key: 'Link', array: $headers);
	}//end testVersionedPathIsNotDeprecated()

	/**
	 * A path that speaks a protocol defined elsewhere keeps that protocol's formats.
	 *
	 * @return void
	 */
	public function testStandardProtocolPathIsUntouched(): void {
		$response = $this->decorate(path: '/apps/decidiq/api/health', response: new JSONResponse(data: ['error' => 'x'], statusCode: 400));
		$headers  = $this->headersOf(response: $response);

		$this->assertSame(expected: ['error' => 'x'], actual: $response->getData());
		$this->assertArrayNotHasKey(key: 'API-Version', array: $headers);
		$this->assertArrayNotHasKey(key: 'Deprecation', array: $headers);
	}//end testStandardProtocolPathIsUntouched()

	/**
	 * When the request URI does not contain the path info, the successor link carries no script prefix.
	 *
	 * @return void
	 */
	public function testSuccessorLinkHasNoPrefixWhenTheUriDoesNotContainThePath(): void {
		$response = $this->decorate(
			path: '/apps/decidiq/api/things/7/parts',
			response: new JSONResponse(data: ['id' => 7]),
			requestUri: '/rewritten/elsewhere'
		);

		$this->assertSame(
			expected: '</apps/decidiq/api/v1/things/7/parts>; rel="successor-version"',
			actual: $this->headersOf(response: $response)['Link']
		);
	}//end testSuccessorLinkHasNoPrefixWhenTheUriDoesNotContainThePath()

	/**
	 * An empty or non-string detail candidate is skipped for the next one.
	 *
	 * @return void
	 */
	public function testEmptyAndNonStringDetailCandidatesAreSkipped(): void {
		$response = $this->decorate(
			path: '/apps/decidiq/api/v1/things',
			response: new JSONResponse(data: ['message' => ['not', 'text'], 'error' => 'Real reason'], statusCode: 400)
		);

		$data = $response->getData();
		$this->assertSame(expected: 'Real reason', actual: $data['detail']);
		$this->assertSame(expected: 'Bad Request', actual: $data['title']);
		$this->assertSame(expected: ['not', 'text'], actual: $data['message']);

		$empty = $this->decorate(
			path: '/apps/decidiq/api/v1/things',
			response: new JSONResponse(data: ['message' => '', 'error' => 'Second reason'], statusCode: 400)
		);
		$this->assertSame(expected: 'Second reason', actual: $empty->getData()['detail']);
	}//end testEmptyAndNonStringDetailCandidatesAreSkipped()

	/**
	 * A body with no usable detail candidate gets the problem members and no detail.
	 *
	 * @return void
	 */
	public function testABodyWithoutADetailCandidateGetsNoDetail(): void {
		$response = $this->decorate(
			path: '/apps/decidiq/api/v1/things',
			response: new JSONResponse(data: ['code' => 7], statusCode: 422)
		);

		$this->assertSame(
			expected: ['type' => 'about:blank', 'title' => 'Unprocessable Content', 'status' => 422, 'code' => 7],
			actual: $response->getData()
		);
		$this->assertSame(expected: ApiContractMiddleware::PROBLEM_CONTENT_TYPE, actual: $this->headersOf(response: $response)['Content-Type']);
	}//end testABodyWithoutADetailCandidateGetsNoDetail()

	/**
	 * A JSON error whose body is not an object keeps its body and content type.
	 *
	 * @return void
	 */
	public function testAScalarJsonErrorBodyIsLeftAlone(): void {
		$response = $this->decorate(path: '/apps/decidiq/api/v1/things', response: new JSONResponse(data: 'oops', statusCode: 500));

		$this->assertSame(expected: 'oops', actual: $response->getData());
		$this->assertSame(expected: 'application/json; charset=utf-8', actual: $this->headersOf(response: $response)['Content-Type']);
	}//end testAScalarJsonErrorBodyIsLeftAlone()

	/**
	 * A body that already carries a problem member with the same value is not a conflict.
	 *
	 * @return void
	 */
	public function testAMatchingProblemMemberIsNotAConflict(): void {
		$response = $this->decorate(
			path: '/apps/decidiq/api/v1/things/7',
			response: new JSONResponse(data: ['status' => 409, 'error' => 'Already exists'], statusCode: 409)
		);

		$this->assertSame(
			expected: ['type' => 'about:blank', 'title' => 'Conflict', 'status' => 409, 'detail' => 'Already exists', 'error' => 'Already exists'],
			actual: $response->getData()
		);
	}//end testAMatchingProblemMemberIsNotAConflict()

	/**
	 * A successful response on a versioned path keeps its body and content type.
	 *
	 * @return void
	 */
	public function testAVersionedSuccessIsNotRewritten(): void {
		$response = $this->decorate(path: '/apps/decidiq/api/v1/things/7', response: new JSONResponse(data: ['error' => 'not an error'], statusCode: 201));

		$this->assertSame(expected: ['error' => 'not an error'], actual: $response->getData());
		$this->assertSame(expected: 'application/json; charset=utf-8', actual: $this->headersOf(response: $response)['Content-Type']);
	}//end testAVersionedSuccessIsNotRewritten()

	/**
	 * Build the middleware for a request on the given path.
	 *
	 * @param string $path The request path info.
	 *
	 * @return ApiContractMiddleware The middleware.
	 */
	private function middlewareFor(string $path): ApiContractMiddleware {
		$request = $this->createMock(type: IRequest::class);
		$request->method('getPathInfo')->willReturn($path);
		$request->method('getRequestUri')->willReturn('/index.php'.$path);
		$appManager = $this->createMock(type: IAppManager::class);
		$appManager->method('getAppVersion')->willReturn('1.2.3');

		return new ApiContractMiddleware(request: $request, appManager: $appManager);
	}//end middlewareFor()

	/**
	 * An unknown object on a versioned API path answers a 404 problem, not a server error.
	 *
	 * @return void
	 */
	public function testAnUnknownObjectOnTheApiAnswers404Problem(): void {
		$response = $this->middlewareFor(path: '/apps/decidiq/api/v1/meetings/x')
			->afterException(controller: null, methodName: 'show', exception: new DoesNotExistException('Object not found'));

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: 404, actual: $response->getStatus());
		$this->assertSame(expected: 404, actual: $response->getData()['status']);
		$this->assertSame(expected: 'The requested object does not exist.', actual: $response->getData()['detail']);
		$this->assertSame(expected: '1.2.3', actual: $this->headersOf(response: $response)['API-Version']);
	}//end testAnUnknownObjectOnTheApiAnswers404Problem()

	/**
	 * An unknown object on an unversioned API path keeps the plain message body.
	 *
	 * @return void
	 */
	public function testAnUnknownObjectOnAnUnversionedPathAnswers404Message(): void {
		$response = $this->middlewareFor(path: '/apps/decidiq/api/meetings/x')
			->afterException(controller: null, methodName: 'show', exception: new DoesNotExistException('Object not found'));

		$this->assertSame(expected: 404, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'The requested object does not exist.'], actual: $response->getData());
	}//end testAnUnknownObjectOnAnUnversionedPathAnswers404Message()

	/**
	 * Another exception on the API is rethrown unchanged.
	 *
	 * @return void
	 */
	public function testAnotherExceptionIsRethrown(): void {
		$exception = new RuntimeException('boom');
		$this->expectExceptionObject(exception: $exception);

		$this->middlewareFor(path: '/apps/decidiq/api/meetings/x')
			->afterException(controller: null, methodName: 'show', exception: $exception);
	}//end testAnotherExceptionIsRethrown()

	/**
	 * An unknown object outside the API is rethrown, so page routes keep Nextcloud's handling.
	 *
	 * @return void
	 */
	public function testAnUnknownObjectOutsideTheApiIsRethrown(): void {
		$exception = new DoesNotExistException('Object not found');
		$this->expectExceptionObject(exception: $exception);

		$this->middlewareFor(path: '/apps/decidiq/meetings/x')
			->afterException(controller: null, methodName: 'page', exception: $exception);
	}//end testAnUnknownObjectOutsideTheApiIsRethrown()

	/**
	 * The headers a response set, read without the server container that
	 * Response::getHeaders() needs.
	 *
	 * @param Response $response The response.
	 *
	 * @return array<string,string> The headers by name.
	 */
	private function headersOf(Response $response): array {
		$property = new ReflectionProperty(Response::class, 'headers');

		return $property->getValue($response);
	}//end headersOf()
}//end class
