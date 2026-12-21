<?php

namespace Wexample\SymfonyRemotePaymentStripe\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use ReflectionProperty;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;
use Wexample\PhpRemote\Class\RemoteCall;
use Wexample\PhpRemote\Class\RemoteReporter;
use Wexample\SymfonyRemotePayment\Class\PaymentRequest;
use Wexample\SymfonyRemotePayment\Exception\PaymentProviderException;
use Wexample\SymfonyRemotePaymentStripe\Class\StripePaymentProvider;
use Wexample\SymfonyRemotePaymentStripe\Class\StripeReportingHttpClient;
use Wexample\SymfonyRemotePaymentStripe\Tests\Fixtures\FakeStripeHttpClient;

/**
 * What is asked of Stripe goes through its SDK, which has one HTTP client for
 * the whole process: each request is told from there, under the remote of the
 * account that signs it.
 */
class StripeReportingHttpClientTest extends TestCase
{
    private const array INTENT = [
        'id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'requires_payment_method',
        'client_secret' => 'pi_1_secret', 'amount' => 2500, 'currency' => 'eur',
    ];

    private FakeStripeHttpClient $http;

    /** @var list<RemoteCall> */
    private array $calls = [];

    private StripeReportingHttpClient $reporting;

    protected function setUp(): void
    {
        $this->http = new FakeStripeHttpClient();
        $this->calls = [];
        $this->reporting = $this->reporting($this->http);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
    }

    private function reporting(ClientInterface $inner): StripeReportingHttpClient
    {
        $dispatcher = new class ($this->calls) implements EventDispatcherInterface {
            /**
             * @param list<RemoteCall> $calls
             */
            public function __construct(
                private array &$calls,
            ) {
            }

            public function dispatch(object $event): object
            {
                $this->calls[] = $event;

                return $event;
            }
        };

        return new StripeReportingHttpClient(new RemoteReporter($dispatcher), $inner);
    }

    private function provider(string $secretKey = 'sk_test_first', string $name = 'stripe'): StripePaymentProvider
    {
        return new StripePaymentProvider($secretKey, 'whsec_test', ['card'], $name, reportingClient: $this->reporting);
    }

    public function testARequestIsToldUnderTheRemoteOfItsAccountWithWhatItSentAndReceived(): void
    {
        $this->http->queue('POST', '/v1/payment_intents', self::INTENT);

        $this->provider()->initiate(new PaymentRequest('pay-1', 2500, 'EUR', 'card'));

        $this->assertCount(1, $this->calls);
        $call = $this->calls[0];
        $this->assertSame(['payment_stripe', 'POST', 'https://api.stripe.com/v1/payment_intents', 200], [$call->remoteKey, $call->method, $call->url, $call->statusCode]);
        $this->assertFalse($call->isFailure());
        $this->assertSame('api.stripe.com', $call->getHost());
        // What was sent is the form the SDK writes; what was received, the answer as it came.
        $this->assertGreaterThan(strlen('amount=2500&currency=eur'), $call->sentBytes);
        $this->assertSame(strlen((string) json_encode(self::INTENT)), $call->receivedBytes);
        $this->assertNull($call->excerpt);
    }

    public function testWhatIsReadTravelsInTheAddress(): void
    {
        $this->http->queue('GET', '/v1/payment_intents/pi_1', self::INTENT + ['payment_method_types' => ['card']]);

        $this->provider()->fetch('pi_1');

        $call = $this->calls[0];
        $this->assertSame('GET', $call->method);
        $this->assertStringStartsWith('https://api.stripe.com/v1/payment_intents/pi_1?expand', $call->url);
        $this->assertSame(0, $call->sentBytes);
    }

    public function testAnErrorIsToldWithWhatStripeAnsweredAndNoKeyInIt(): void
    {
        $this->http->queue('GET', '/v1/payment_intents/pi_1', ['error' => ['message' => 'Invalid API Key provided: sk_test_first']]);

        try {
            $this->provider()->fetch('pi_1');
            $this->fail('An error of Stripe is raised to whoever asked.');
        } catch (PaymentProviderException) {
        }

        $call = $this->calls[0];
        $this->assertSame(404, $call->statusCode);
        $this->assertTrue($call->isFailure());
        $this->assertStringContainsString('Invalid API Key provided: '.RemoteCall::REDACTED, (string) $call->excerpt);
        $this->assertStringNotContainsString('sk_test_first', $call->url.$call->excerpt.$call->error);
    }

    public function testWhatTheTransportFailsOnIsToldAndGoesOn(): void
    {
        $this->reporting = $this->reporting(new class () implements ClientInterface {
            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                throw new ApiConnectionException('Could not connect to Stripe.');
            }
        });

        try {
            $this->provider()->fetch('pi_1');
            $this->fail('What the transport failed on is raised to whoever asked.');
        } catch (PaymentProviderException $exception) {
            $this->assertStringContainsString('Could not connect to Stripe.', $exception->getMessage());
        }

        $call = $this->calls[0];
        $this->assertSame([0, 'Could not connect to Stripe.'], [$call->statusCode, $call->error]);
        $this->assertTrue($call->isFailure());
    }

    public function testTwoAccountsAreEachToldUnderTheirOwnRemoteThroughTheOneClient(): void
    {
        $this->http->queue('GET', '/v1/payment_intents/pi_1', self::INTENT);
        $this->http->queue('GET', '/v1/payment_intents/pi_1', self::INTENT);
        $first = $this->provider('sk_test_first', 'stripe');
        $second = $this->provider('sk_test_second', 'shop');

        // Both built before either asks: the SDK's client is the same for the two.
        $first->getClient();
        $second->getClient();
        $first->fetch('pi_1');
        $second->fetch('pi_1');

        $this->assertSame(['payment_stripe', 'payment_shop'], array_map(static fn (RemoteCall $call): ?string => $call->remoteKey, $this->calls));
    }

    public function testWhileCallsAreNotReportedTheSdkKeepsItsOwnClient(): void
    {
        ApiRequestor::setHttpClient($this->http);
        $this->http->queue('GET', '/v1/payment_intents/pi_1', self::INTENT);

        (new StripePaymentProvider('sk_test_first', reportingClient: new StripeReportingHttpClient()))->fetch('pi_1');

        $this->assertSame($this->http, (new ReflectionProperty(ApiRequestor::class, '_httpClient'))->getValue());
        $this->assertCount(1, $this->http->calls);
        $this->assertSame([], $this->calls);
    }
}
