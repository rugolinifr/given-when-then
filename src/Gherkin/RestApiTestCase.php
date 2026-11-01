<?php

declare(strict_types=1);

namespace Rugolinifr\GivenWhenThen\Gherkin;

use RuntimeException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Response as KernelResponse;

/**
 * About HTTP headers:
 *
 *  The given HTTP header names must follow the PHP syntax:
 *  - uppercased,
 *  - hyphens replaced by underscores,
 *  - prefixed by `HTTP_`.
 *
 *  For example, `x-my-header: my_value` becomes `["HTTP_X_MY_HEADER" => "my_value"]`.
 *
 */
class RestApiTestCase extends WebTestCase
{
    public const IGNORED = '###-_-IGNORED-_-###';

    private ?KernelBrowser $httpClient = null;
    private ?KernelResponse $httpResponse = null;

    protected function setUp(): void
    {
        $this->httpClient = static::createClient();
    }

    /**
     * Convenient method to indicate that the HTTP request to send won't have any authentication header
     * (`authorization` or `cookie`).
     */
    protected function givenIAmAnonymous(): void
    {

    }

    /**
     * Sends a `GET` HTTP request then stores its response internally.
     *
     * Unless specified, the `accept` HTTP header will be automatically set to `application/json`.
     *
     * @param array<string, mixed> $query the HTTP request query string.
     * @param array<string, string> $headers the HTTP request headers. They must follow the PHP syntax.
     */
    protected function whenISendAGetRequest(
        string $uri,
        array $query = [],
        array $headers = [],
    ): void {
        $this->sendGetOrDeleteRequest('GET', $uri, $query, $headers);
    }

    /**
     * Sends a `DELETE` HTTP request then stores its response internally.
     *
     * Unless specified, the `accept` HTTP header will be automatically set to `application/json`.
     * However, note that a `DELETE` HTTP request is supposed to return an empty response body.
     *
     * @param array<string, string> $headers the HTTP request headers. They must follow the PHP syntax.
     */
    protected function whenISendADeleteRequest(
        string $uri,
        array $headers = [],
    ): void {
        $this->sendGetOrDeleteRequest('DELETE', $uri, query: [], headers: $headers);
    }

    private function sendGetOrDeleteRequest(
        string $method,
        string $uri,
        array $query = [],
        array $headers = [],
    ): void {
        if (!key_exists('HTTP_ACCEPT', $headers)) {
            $this->httpClient->setServerParameter('HTTP_ACCEPT', 'application/json');
        }
        $this->httpClient->request($method, $uri, $query, server: $headers);
        $this->httpResponse = $this->httpClient->getInternalResponse();

    }

    /**
     * Sends a `POST` HTTP request then stores its response internally.
     * Unless specified, the `accept` HTTP header will be automatically set to `application/json`,
     * so will the `content-type` HTTP header.
     *
     * @param array<int|string, mixed> $body the HTTP request body, either a JSON object or a JSON array.
     * @param array<string, string> $headers the HTTP request headers. They must follow the PHP syntax.
     */
    protected function whenISendAPostRequest(
        string $uri,
        array $body,
        array $headers = [],
    ): void {
        $this->sendPostOrPutRequest('POST', $uri, $body,  $headers);
    }

    /**
     * Sends a `PUT` HTTP request then stores its response internally.
     * Unless specified, the `accept` HTTP header will be automatically set to `application/json`,
     * so will the `content-type` HTTP header.
     *
     * @param array<int|string, mixed> $body the HTTP request body, either a JSON object or a JSON array.
     * @param array<string, string> $headers the HTTP request headers. They must follow the PHP syntax.
     */
    protected function whenISendAPutRequest(
        string $uri,
        array $body,
        array $headers = [],
    ): void {
        $this->sendPostOrPutRequest('PUT', $uri, $body,  $headers);
    }

    private function sendPostOrPutRequest(
        string $method,
        string $uri,
        array $body,
        array $headers = [],
    ): void {
        if (!key_exists('HTTP_ACCEPT', $headers)) {
            $this->httpClient->setServerParameter('HTTP_ACCEPT', 'application/json');
        }
        if (!key_exists('HTTP_CONTENT_TYPE', $headers)) {
            // removal of the `HTTP_` prefix is not a bug, see ->jsonRequest() definition
            $this->httpClient->setServerParameter('CONTENT_TYPE', 'application/json');
        }
        $stringBody = json_encode($body);
        $this->httpClient->request($method, $uri, server: $headers, content: $stringBody);
        $this->httpResponse = $this->httpClient->getInternalResponse();
    }

    protected function thenIGetHttpStatusCode(int $expectedStatus): void
    {
        $response = $this->getHttpResponse();
        $status = $response->getStatusCode();
        $this->assertSame(
            $expectedStatus,
            $status,
            "Failed to assert that the response status code is the expected one ($expectedStatus).",
        );
    }

    /**
     * @param string[] $expectedHeaderValues
     */
    protected function thenIGetHttpResponseHeaderWithValue(
        string $headerName,
        array $expectedHeaderValues,
    ): void {
        $response = $this->getHttpResponse();
        $headerValues = $response->getHeader($headerName, first: false);
        $implodedHeaderValues = implode(',', $expectedHeaderValues);
        $this->assertSame($expectedHeaderValues,
            $headerValues,
            "Failed to assert that the response header value is the expected one ($implodedHeaderValues).",
        );
    }

    protected function thenIGetHttpResponseHeader(string $expectedHeaderName): void
    {
        $response = $this->getHttpResponse();
        $headerValues = $response->getHeader($expectedHeaderName, first: false);
        $this->assertNotNull(
            $headerValues,
            "Failed to assert that the response header \"$expectedHeaderName\" exists.",
        );
    }

    protected function thenIGetEmptyHttpResponseBody(): void
    {
        $response = $this->getHttpResponse();
        $stringResponseBody = $response->getContent();
        $this->assertEmpty($stringResponseBody, 'Failed to assert that the HTTP response body is empty.');
    }

    /**
     * Checks whether the HTTP response body is **exactly** the same as the expected one.
     *
     * While the response body is expected to be a JSON array or a JSON object,
     * this method is best suited for JSON array,
     * especially when the array is a sequence.
     *
     * @param array<int|string, mixed> $expectedResponseBody
     */
    protected function thenIGetHttpResponseBody(array $expectedResponseBody): void
    {
        $responseBody = $this->getHttpResponseBody();
        $this->assertSame(
            $expectedResponseBody,
            $responseBody,
            "Failed to assert that the current HTTP response body is the same as the expected one.",
        );
    }

    /**
     * Checks recursively whether the HTTP response body is a set of properties containing the given subset of property.
     *
     * The response body is expected to be a JSON object or a JSON array.
     *
     * Every property value will be checked for sameness, unless those being another JSON object or JSON array.
     * To check whether a property exists regardless of its value,
     * pass the {@link self::IGNORED} constant as expected property value.
     *
     * @param array<int|string, mixed> $expectedResponseBodySubset
     */
    protected function thenIGetHttpResponseBodySubset(array $expectedResponseBodySubset): void
    {
        $responseBody = $this->getHttpResponseBody();
        $this->assertResponseBodySubsetRecursively($expectedResponseBodySubset, $responseBody, '');
    }

    /**
     * @param array<int|string, mixed> $expectedResponseBodySubset
     * @param array<int|string, mixed> $responseBody
     */
    private function assertResponseBodySubsetRecursively(
        array $expectedResponseBodySubset,
        array $responseBody,
        string $previousKey,
    ): void {
        foreach ($expectedResponseBodySubset as $expectedKey => $expectedValue) {
            $this->assertArrayHasKey(
                $expectedKey,
                $responseBody,
                "Failed to assert that the HTTP response body has the \"$expectedKey\" property.",
            );
            $nextKey = "$previousKey.$expectedKey";
            $subResponseBody = $responseBody[$expectedKey];
            if (is_array($expectedValue) && is_array($subResponseBody)) {
                $this->assertResponseBodySubsetRecursively($expectedValue, $subResponseBody, $nextKey);
            } else {
                $this->assertSame(
                    $expectedValue,
                    $subResponseBody,
                    "Failed to assert that the HTTP response body has expected value for key \"$nextKey\"."
                );
            }
        }
    }

    /**
     * Checks whether the HTTP response body contains exactly the given properties (no more, no less).
     *
     * The HTTP response body is expected to be a JSON object or a JSON array.
     *
     * @param string[] $expectedProperties
     */
    protected function thenIGetHttpResponseBodyProperties(array $expectedProperties): void
    {
        $httpResponseBody = $this->getHttpResponseBody();
        $responseBodyProperties = array_keys($httpResponseBody);
        $missingProperties = array_values(array_diff($expectedProperties, $responseBodyProperties));
        $this->assertEmpty($missingProperties, "Failed To assert that the HTTP response body contains every needed property.");
        $unexpectedProperties = array_values(array_diff($responseBodyProperties));
        $this->assertEmpty($unexpectedProperties, "The HTTP response body returned an unexpected property.");
    }


    /**
     * @return array<int|string, mixed>
     */
    protected function getHttpResponseBody(): array
    {
        $response = $this->getHttpResponse();
        $stringResponseBody = $response->getContent();
        $responseBody = json_decode($stringResponseBody, associative: true);
        if (!is_array($responseBody)) {
            throw new RuntimeException('The HTTP response body is neither a JSON object nor a JSON array.');
        }
        return $responseBody;
    }

    /**
     * Convenient method to retrieve the HTTP response.
     */
    protected function getHttpResponse(): KernelResponse
    {
        if ($this->httpResponse === null) {
            throw new RuntimeException("The HTTP response is not set. You' ve probably forgot to send the HTTP request.");
        }
        return $this->httpResponse;
    }
}
