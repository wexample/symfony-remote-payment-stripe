<?php

namespace Wexample\SymfonyRemotePaymentStripe\Class;

use DateTimeImmutable;
use SensitiveParameter;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;
use Stripe\Util\Util;
use Throwable;
use Wexample\PhpRemote\Class\RemoteCall;
use Wexample\PhpRemote\Class\RemoteReporter;
use Wexample\SymfonyHelpers\Attribute\WorkerSafe;

/**
 * Stripe's SDK sends every request through one HTTP client, held for the whole
 * process. This one takes that place and tells each request as a RemoteCall —
 * where it went, what Stripe answered, how long it took — then hands back what
 * the client it wraps returned.
 *
 * One client whatever the number of accounts: each provider says which remote
 * its secret key is (claim()), and a request is told under the key found in
 * its `Authorization` header — under none when no provider signed it.
 *
 * Without a reporter it does nothing and takes no place: the SDK keeps its own
 * client. A request the SDK tries again by itself — it does not, unless asked —
 * is one call here; what it streams, a file downloaded, goes through another
 * client of its own, left alone.
 */
final class StripeReportingHttpClient implements ClientInterface
{
    /** @var array<string, string> the remote's key by the secret key signing its requests */
    #[WorkerSafe('The accounts of the application, as its configuration names them.')]
    private array $remotes = [];

    /**
     * @param RemoteReporter|null  $reporter whom the calls are told to; none while the application does not report them
     * @param ClientInterface|null $inner    what sends the requests; the SDK's own client unless said
     */
    public function __construct(
        private readonly ?RemoteReporter $reporter = null,
        private readonly ?ClientInterface $inner = null,
    ) {
    }

    /**
     * Has the requests signed with this key told under this remote, and takes
     * the place of the SDK's client.
     */
    public function claim(
        #[SensitiveParameter]
        string $secretKey,
        string $remoteKey
    ): void {
        if (null === $this->reporter) {
            return;
        }

        $this->remotes[$secretKey] = $remoteKey;
        ApiRequestor::setHttpClient($this);
    }

    /**
     * Stripe's own signature, each of its majors adding to it: every argument
     * is handed on as it came.
     */
    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $startedAt = new DateTimeImmutable();
        $start = hrtime(true);
        $secretKey = self::readSecretKey($headers);
        $sends = 'post' === strtolower((string) $method);
        // As the SDK's client writes them: in the address of what is read, in the body of what is sent.
        $written = ! is_array($params) || [] === $params || $hasFile
            ? ''
            : ('v2' === $apiMode && $sends ? (string) json_encode($params) : Util::encodeParameters($params));

        $tell = function (int $status, ?string $error, string $body) use ($method, $absUrl, $secretKey, $sends, $written, $startedAt, $start): void {
            $this->reporter?->call(new RemoteCall(
                $this->remotes[$secretKey] ?? null,
                (string) $method,
                $absUrl.($sends || '' === $written ? '' : '?'.$written),
                $status,
                (hrtime(true) - $start) / 1_000_000,
                $error,
                $status >= 400 ? $body : null,
                $sends ? strlen($written) : 0,
                strlen($body),
                $startedAt,
                [$secretKey],
            ));
        };

        try {
            $response = ($this->inner ?? CurlClient::instance())->request(...func_get_args());
        } catch (Throwable $exception) {
            $tell(0, $exception->getMessage(), '');

            throw $exception;
        }

        $tell((int) ($response[1] ?? 0), null, (string) ($response[0] ?? ''));

        return $response;
    }

    /**
     * The key a request is signed with, as its `Authorization` header carries it.
     *
     * @param mixed $headers the SDK's: lines, `Name: value`
     */
    private static function readSecretKey(mixed $headers): ?string
    {
        foreach (is_array($headers) ? $headers : [] as $header) {
            if (is_string($header) && 1 === preg_match('/^Authorization:\s*Bearer\s+(\S+)/i', $header, $match)) {
                return $match[1];
            }
        }

        return null;
    }
}
