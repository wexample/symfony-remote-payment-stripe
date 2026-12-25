# symfony-remote-payment-stripe

Version: 5.0.2

Stripe for symfony-remote-payment: payment intents, webhooks and balance reading

## Table of Contents

- [Introduction](#introduction)

`symfony-remote-payment-stripe` is Stripe for `symfony-remote-payment`: payments through PaymentIntents, signed webhooks, and the balance transactions accounting imports. It is also a remote of `symfony-remote`, so `remote:status` tells whether Stripe answers.

What it asks of Stripe is told request by request to whoever keeps the app's traffic (symfony-remote-traffic), though it goes through Stripe's SDK.
