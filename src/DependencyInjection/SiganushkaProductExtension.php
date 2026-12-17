<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\DependencyInjection;

use Doctrine\ORM\Events;
use Siganushka\ProductBundle\Doctrine\ProductPriceUpdateListener;
use Siganushka\ProductBundle\Doctrine\ProductVariantUpdateListener;
use Siganushka\ProductBundle\Form\Field\ProductVariantAutocompleteField;
use Spatie\ImageOptimizer\OptimizerChainFactory;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\UX\Autocomplete\Form\BaseEntityAutocompleteType;

class SiganushkaProductExtension extends Extension implements PrependExtensionInterface
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new PhpFileLoader($container, new FileLocator(__DIR__.'/../../config'));
        $loader->load('services.php');

        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        foreach (Configuration::RESOURCE_MAPPING as $configName => [, $repositoryClass]) {
            $repositoryClass = $container->findDefinition($repositoryClass);
            $repositoryClass->setArgument('$entityClass', $config[$configName]);
        }

        // Keep this listener before the price listener so the price range is
        // recalculated from the variants that were just created or removed.
        $container->findDefinition(ProductVariantUpdateListener::class)
            ->addTag('doctrine.event_listener', ['event' => Events::onFlush, 'priority' => 10])
        ;

        $container->findDefinition(ProductPriceUpdateListener::class)
            ->addTag('doctrine.event_listener', ['event' => Events::onFlush])
        ;

        if (!class_exists(BaseEntityAutocompleteType::class)) {
            $container->removeDefinition(ProductVariantAutocompleteField::class);
        }
    }

    public function prepend(ContainerBuilder $container): void
    {
        /** @var array<array<string, mixed>> $configs */
        $configs = array_filter($container->getExtensionConfig($this->getAlias()), \is_array(...));
        $config = array_merge(...$configs);

        $resolveTargetEntities = [];
        foreach (Configuration::RESOURCE_MAPPING as $configName => [$interface]) {
            $resolveTargetEntities[$interface] = $config[$configName] ?? null;
        }

        if (\count($rte = array_filter($resolveTargetEntities))) {
            $container->prependExtensionConfig('doctrine', [
                'orm' => ['resolve_target_entities' => $rte],
            ]);
        }

        $container->prependExtensionConfig('siganushka_media', [
            'rules' => [
                'product_img' => [
                    'constraint' => Image::class,
                    'constraint_options' => [
                        'mimeTypes' => ['image/*'],
                        'maxSize' => '2M',
                        'minWidth' => 300,
                        'minRatio' => 1,
                        'maxRatio' => 1,
                    ],
                    'resize' => class_exists(\Imagick::class) ? 1000 : false,
                    'optimize' => class_exists(OptimizerChainFactory::class) ? 90 : false,
                ],
            ],
        ]);
    }
}
