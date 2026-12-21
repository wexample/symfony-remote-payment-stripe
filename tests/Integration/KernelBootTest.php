<?php

namespace Wexample\SymfonyRemotePaymentStripe\Tests\Integration;

use Stripe\ApiRequestor;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Wexample\PhpRemote\Class\RemoteCall;
use Wexample\PhpRemote\Enum\RemoteState;
use Wexample\SymfonyRemotePaymentStripe\Class\StripePaymentProvider;
use Wexample\SymfonyRemotePaymentStripe\Tests\Fixtures\FakeStripeHttpClient;

class KernelBootTest extends KernelTestCase
{
    protected function tearDown(): void
    {
        // The SDK holds its client for the whole process: the next test starts from its own.
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    public function testStripeIsAProviderAndARemote(): void
    {
        self::bootKernel();
        $registry = static::getContainer()->get('test.registry');

        $this->assertInstanceOf(StripePaymentProvider::class, $registry->getGateway('stripe'));
        $this->assertSame('stripe', $registry->findGatewayForMethod('bancontact')->getName());
        $this->assertArrayHasKey('stripe', $registry->getBalanceReaders());
        // Among the remotes, under the family's prefix.
        $this->assertSame('Stripe', static::getContainer()->get('test.remotes')->get('payment_stripe')->getLabel());
    }

    public function testWhileTheAppReportsItsCallsWhatIsAskedOfStripeIsToldOnItsDispatcher(): void
    {
        self::bootKernel();
        $told = [];
        static::getContainer()->get('event_dispatcher')->addListener(RemoteCall::class, static function (RemoteCall $call) use (&$told): void {
            $told[] = $call;
        });
        static::getContainer()->get(FakeStripeHttpClient::class)->queue('GET', '/v1/balance', ['object' => 'balance', 'available' => [], 'pending' => []]);

        // The check of the remote asks Stripe for its balance: a request like another.
        $status = static::getContainer()->get('test.remotes')->get('payment_stripe')->checkStatus();

        $this->assertSame(RemoteState::Up, $status->state);
        $this->assertCount(1, $told);
        $this->assertSame(['payment_stripe', 'GET', 'https://api.stripe.com/v1/balance', 200], [$told[0]->remoteKey, $told[0]->method, $told[0]->url, $told[0]->statusCode]);
    }
}
