<?php

namespace Wexample\SymfonyRemotePaymentStripe\DependencyInjection;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Wexample\SymfonyHelpers\DependencyInjection\AbstractWexampleSymfonyExtension;
use Wexample\SymfonyRemotePaymentStripe\Class\StripePaymentProvider;
use Wexample\SymfonyRemotePaymentStripe\Class\StripeReportingHttpClient;

class WexampleSymfonyRemotePaymentStripeExtension extends AbstractWexampleSymfonyExtension
{
    /**
     * symfony-remote's name for the reporter while calls are reported
     * (`CallReportingCompilerPass::SERVICE_CALL_REPORTER`), written out: a
     * version of it that does not name it yet leaves Stripe untold, not broken.
     */
    private const string SERVICE_CALL_REPORTER = 'wexample_symfony_remote.call_reporter';

    public function load(
        array $configs,
        ContainerBuilder $container
    ): void {
        $config = $this->processConfiguration(new Configuration(), $configs);

        // Handed the reporter only while symfony-remote's `report_calls` is on: without it, the SDK keeps its own client.
        $container->setDefinition(
            StripeReportingHttpClient::class,
            new Definition(StripeReportingHttpClient::class, [
                new Reference(self::SERVICE_CALL_REPORTER, ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
        );

        // Autoconfigured: tagged as a payment provider and as a remote.
        $container->setDefinition(
            StripePaymentProvider::class,
            (new Definition(StripePaymentProvider::class, [
                $config['secret_key'],
                $config['webhook_secret'],
                $config['methods'],
                $config['name'],
            ]))
                ->setArgument('$publicKey', $config['public_key'])
                ->setArgument('$reportingClient', new Reference(StripeReportingHttpClient::class))
                ->setAutoconfigured(true)
                ->setPublic(true)
        );
    }
}
