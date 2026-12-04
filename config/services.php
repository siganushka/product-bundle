<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Siganushka\ProductBundle\Controller\ProductController;
use Siganushka\ProductBundle\Controller\ProductOptionController;
use Siganushka\ProductBundle\SiganushkaProductBundle;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
    ;

    $ref = new \ReflectionClass(SiganushkaProductBundle::class);
    $services->load($ref->getNamespaceName().'\\', '../src/')
        ->exclude([
            '../src/Controller/',
            '../src/DependencyInjection/',
            '../src/Dto/',
            '../src/Entity/',
            '../src/Event/',
            '../src/Model/',
            '../src/SiganushkaProductBundle.php',
        ]);

    // Controllers are registered without autoconfiguration so their #[Route]
    // attributes do not add the "routing.controller" tag. This keeps them out
    // of the "routing.controllers" loader: routes remain opt-in via routes.php.
    // The two tags below replace what autoconfiguration would add for a
    // controller (action arguments + the AbstractController service subscriber).
    foreach ([ProductController::class, ProductOptionController::class] as $controller) {
        $services->set($controller)
            ->autowire()
            ->autoconfigure(false)
            ->tag('controller.service_arguments')
            ->tag('container.service_subscriber')
        ;
    }
};
