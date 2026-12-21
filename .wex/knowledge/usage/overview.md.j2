## Configuration

```yaml
# config/packages/wexample_symfony_remote_payment_stripe.yaml
wexample_symfony_remote_payment_stripe:
  secret_key: '%env(default::STRIPE_SECRET_KEY)%'
  webhook_secret: '%env(default::STRIPE_WEBHOOK_SECRET)%'   # of the endpoint /_payment/webhook/stripe
  methods: [card, sepa_debit, bancontact]
```

Point a Stripe webhook endpoint at `/_payment/webhook/stripe` with the `payment_intent.*` events. Without a secret key the provider reads Unconfigured and refuses calls with `PaymentProviderNotConfiguredException`, which php-remote's `RemoteGuard` passes over without reporting anything.

Among the app's remotes, the provider is `payment_<name>` — `payment_stripe` unless `name` says otherwise —: the family's prefix, as an app may hold several accounts.

Balance transactions are read oldest first, with their payment (PaymentIntent) when the source is a charge, so accounting matches them with the invoices paid online.

## The requests themselves

Stripe is asked through its SDK, which goes by neither of the app's HTTP clients. While symfony-remote's `report_calls` is on — symfony-remote-traffic turns it on —, each request it makes is told all the same, as php-remote's `RemoteCall`: the method, the address — what is read carries its parameters there —, what Stripe answered, the time, the bytes, the beginning of an error's body, under the key of the remote, `payment_<name>`. The check of the remote is a request like another.

The SDK holds one HTTP client for the whole process, whatever the number of accounts: `StripeReportingHttpClient` takes that place the first time a provider asks, and tells each request under the remote of the account whose secret key signs it. So:

- a provider of the app's own, for a second account, is handed it like the bundle's (`$reportingClient`, autowired) and is told under its own key;
- a client the app gave the SDK itself (`ApiRequestor::setHttpClient()`) is replaced; one set after is not wrapped;
- a request the SDK tries again by itself (`max_network_retries`, none by default) is one call; what it streams — a file downloaded — goes through another client of its own and is not told.

While `report_calls` is off, the SDK keeps its own client and nothing is told. No key is kept: the one signing the request is masked wherever an answer quotes it.
