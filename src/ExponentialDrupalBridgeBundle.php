<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Drupal;

use Exponential\MultiKernel\DependencyInjection\ExponentialMultiKernelExtension;
use Exponential\MultiKernel\Drupal\Add\DrupalAddSteps;
use Exponential\MultiKernel\Drupal\Kernel\DrupalKernelFactory;
use Exponential\MultiKernel\System\ComposerRunnerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/** Drupal for the Multi-Kernel Bridge. Installed only by `exponential:kernel:add drupal`. */
final class ExponentialDrupalBridgeBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        $container->register(DrupalKernelFactory::class)
            ->addTag(ExponentialMultiKernelExtension::FACTORY_TAG, ['priority' => 10]);
        $container->register(DrupalAddSteps::class)
            ->setArguments([new Reference(ComposerRunnerInterface::class)])
            ->addTag(ExponentialMultiKernelExtension::ADD_STEP_TAG);
        $container->register(\Exponential\MultiKernel\Drupal\Run\DrupalRunProvider::class)
            ->addTag(ExponentialMultiKernelExtension::RUN_TAG);
        $container->register(\Exponential\MultiKernel\Drupal\Remove\DrupalRemoveSteps::class)->addTag(ExponentialMultiKernelExtension::REMOVE_STEP_TAG);
    }

    public function getPath(): string
    {
        return __DIR__;
    }
}
